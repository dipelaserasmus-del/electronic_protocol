// Z34: a reader's (Αναγνώστης) typical day, end to end in the running app: sign in, the list (pages, filters,
// «Μετάβαση σε»), a protocol read-only, a file's preview and download, the top-bar search and Σύνθετη αναζήτηση, the
// protocol book, the notepad, a protocol assigned to them for διεκπεραίωση marked done, and the pages and actions a
// reader must not reach (docs/USERS-AND-ACCESS.md), then sign out. Other agents use the same database at the same
// time: the protocols here are registered by an administrator in a separate context with «Z34-reader-<stamp>» in their
// subject and found by it; no global setting is changed; the reader's own note is put back as it was.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol, notice, search } = require('./helpers');

const s = `${Date.now()}${Math.floor(Math.random() * 1000)}`;
const data = {};   // what the administrator registered for the reader's day

// every test: no 500 from the app, no uncaught script error on its pages
let problems;
test.beforeEach(async ({ page }) => {
  problems = { server: [], scripts: [], console: [] };
  page.on('response', (r) => { if (r.status() >= 500 && r.url().includes('localhost')) problems.server.push(`${r.status()} ${r.request().method()} ${r.url()}`); });
  page.on('pageerror', (e) => problems.scripts.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') problems.console.push(m.text()); });
});
test.afterEach(async ({}, info) => {
  if (problems.console.length) info.annotations.push({ type: 'console errors', description: problems.console.join('\n') });
  expect(problems.server, 'responses with 5xx').toEqual([]);
  expect(problems.scripts, 'uncaught script errors').toEqual([]);
});

/** POSTs one Livewire request (a component's snapshot and a call) from the page, as a script in the browser could. */
async function livewireCall(page, snapshot, method, params = []) {
  return page.evaluate(async ({ snapshot, method, params }) => {
    const script = document.querySelector('script[data-update-uri]');
    const res = await fetch(script.dataset.updateUri, {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Livewire': '1', Accept: 'application/json' },
      body: JSON.stringify({ _token: script.dataset.csrf, components: [{ snapshot, updates: {}, calls: [{ path: '', method, params }] }] }),
    });
    return { status: res.status, body: await res.text() };
  }, { snapshot, method, params });
}

/** The reader's protocol-form component on the page: call one of its actions through Livewire's own client. */
async function callForm(page, method, ...params) {
  const answered = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
  await page.evaluate(async ({ method, params }) => {
    const form = window.Livewire.all().find((c) => c.name === 'protocol-form');
    try { await form.$wire.call(method, ...params); } catch (e) { /* a refused request rejects: the status is read below */ }
  }, { method, params });
  return answered;
}

test.describe.serial('Z34 reader: typical day', () => {
  test.beforeAll(async ({ browser }) => {
    // the administrator registers what the reader reads today (a separate browser context: its own session)
    const context = await browser.newContext();
    const admin = await context.newPage();
    await login(admin, 'admin');
    data.inform = { subject: `Z34-reader-${s} ενημέρωση`, txt: `z34-reader-${s}.txt`, pdf: `z34-reader-${s}.pdf` };
    await admin.goto('/home');
    await fillProtocol(admin, { thema: data.inform.subject, fakelos: 'first', in_num: `Z34/${s}`, in_date: '01/12/2026',
      in_topos_ekdosis: 'Αθήνα', in_arxi_ekdosis: 'Διεύθυνση Δοκιμών Z34' });
    await admin.locator('#f-inform').selectOption({ label: 'Αναγνώστης Δοκιμών' });
    await admin.setInputFiles('#f-uploads', [
      { name: data.inform.txt, mimeType: 'text/plain', buffer: Buffer.from(`Σημείωμα Z34 ${s}\nδεύτερη γραμμή\n`) },
      { name: data.inform.pdf, mimeType: 'application/pdf', buffer: Buffer.from(`%PDF-1.4 Z34 ${s}\n%%EOF\n`) },
    ]);
    await expect(admin.locator('#attachments .upload-row')).toHaveCount(2);
    await saveProtocol(admin);
    [, data.inform.num, data.inform.year] = (await notice(admin)).match(/Καταχωρίστηκε με αριθμό (\d+)\/(\d{4})/);
    data.inform.id = admin.url().match(/\/home\/(\d+)$/)[1];

    data.handle = { subject: `Z34-reader-${s} διεκπεραίωση` };
    await admin.goto('/home');
    await fillProtocol(admin, { thema: data.handle.subject, fakelos: 'first' });
    await admin.locator('#f-handle').selectOption({ label: 'Αναγνώστης Δοκιμών' });
    await saveProtocol(admin);
    data.handle.id = admin.url().match(/\/home\/(\d+)$/)[1];

    // the administrator's pages' Livewire state, for the attempt to replay it as the reader (step 9)
    data.snapshots = {};
    for (const url of ['/users', '/settings', '/history']) {
      await admin.goto(url);
      data.snapshots[url] = await admin.locator('[wire\\:snapshot]').first().getAttribute('wire:snapshot');
    }
    // control: the same replay as the administrator is answered (so a refusal below is the role's, not the request's)
    data.adminReplay = (await livewireCall(admin, data.snapshots['/users'], '$refresh')).status;
    await context.close();
  });

  test('1. signs in and lands on their list; the menu has no «Νέο»', async ({ page }) => {
    await login(page, 'reader');
    await expect(page).toHaveURL(/\/home\/list/);
    await expect(page.locator('#nav-user')).toContainText('Αναγνώστης');
    const bar = page.locator('nav.app-topbar');
    await expect(bar.locator('.nav-link', { hasText: 'Νέο' })).toHaveCount(0);
    await expect(bar.locator('.nav-link', { hasText: 'Εισερχόμενα' })).toHaveCount(0);
    await expect(page.locator('.protocol-row', { hasText: data.handle.subject })).toBeVisible();   // assigned for διεκπεραίωση
    await expect(page.locator('#list-who')).toHaveCount(0);   // no other users' lists
    await evidence(page, 'z34-reader-landing');
  });

  test('2. browses the list: filters, pages, «Μετάβαση σε»', async ({ page }) => {
    await login(page, 'reader');
    await page.goto('/home/list');
    const rows = page.locator('.protocol-row');
    await expect(rows.first()).toBeVisible();

    // filters: «προς Ενημέρωση» has the protocol given for information, not the one for διεκπεραίωση
    const filter = async (key) => {
      const done = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
      await page.locator(`[data-filter="${key}"]`).click();
      await done;
      await expect(page.locator(`[data-filter="${key}"]`)).toHaveAttribute('aria-pressed', 'true');
    };
    await filter('e');
    await expect(page.locator('.protocol-row', { hasText: data.inform.subject })).toBeVisible();
    await expect(page.locator('.protocol-row', { hasText: data.handle.subject })).toHaveCount(0);
    await evidence(page, 'z34-reader-filter-e');
    await filter('d');
    await expect(page.locator('.protocol-row', { hasText: data.handle.subject })).toBeVisible();
    await expect(page.locator('.protocol-row', { hasText: data.inform.subject })).toHaveCount(0);
    await filter('m');   // Δικά μου: registered by them or assigned to them
    await expect(page.locator('.protocol-row', { hasText: data.handle.subject })).toBeVisible();
    await expect(page.locator('.protocol-row', { hasText: data.inform.subject })).toBeVisible();
    await filter('all');

    // pages: the next page has other rows
    const firstOnOne = await rows.first().getAttribute('data-id');
    const paged = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
    await page.locator('#pager-top [data-pager="next"]').click();
    await paged;
    await expect(page.locator('#pager-top .page-item.active')).toHaveText('2');
    await expect(rows.first()).not.toHaveAttribute('data-id', firstOnOne);
    const onTwo = rows.nth(3);
    const id = await onTwo.getAttribute('data-id');
    const num = (await onTwo.locator('a.stretched-link-row').innerText()).split('/')[0].trim();

    // «Μετάβαση σε» a number on page 2, from page 1
    await page.goto('/home/list');
    await page.evaluate(() => localStorage.removeItem('protocolList.gotoMode'));
    await page.reload();
    const box = page.locator('#pager-top .list-goto');
    await box.locator('#list-goto-number').fill(num);
    await box.locator('#list-goto-number').press('Enter');
    await expect(page.locator('#pager-top .page-item.active')).toHaveText('2');
    const row = page.locator(`.protocol-row[data-id="${id}"]`);
    await expect(row).toHaveClass(/goto-flash/);
    await expect(row).toBeInViewport();
    await evidence(page, 'z34-reader-goto');
  });

  test('3. opens a protocol: everything read-only, no Αποθήκευση / Διαγραφή', async ({ page }) => {
    await login(page, 'reader');
    await page.goto('/home/list/e');
    await Promise.all([page.waitForURL(new RegExp(`/home/${data.inform.id}$`)),
      page.locator('.protocol-row', { hasText: data.inform.subject }).locator('a.stretched-link-row').click()]);
    await expect(page.locator('#f-thema')).toHaveValue(data.inform.subject);
    for (const field of ['thema', 'in_num', 'in_arxi_ekdosis', 'paratiriseis', 'out_to']) await expect(page.locator(`#f-${field}`)).toBeDisabled();
    await expect(page.locator('#protocol-form button[type=submit]')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Διαγραφή' })).toHaveCount(0);
    await expect(page.locator('#f-uploads')).toHaveCount(0);                      // no files can be added
    await expect(page.locator('#attachments [data-action="rename"]')).toHaveCount(0);   // nor renamed
    await expect(page.locator('#attachments')).not.toContainText('αφαίρεση');
    await expect(page.getByRole('button', { name: 'Διεκπεραιώθηκε' })).toHaveCount(0);   // only for information
    await evidence(page, 'z34-reader-read-only', { fullPage: true });
  });

  // Z34 bug: the protocol page offers readers the «Απόδειξη» pill (protocol-form.blade.php shows it to everyone), but
  // /receipt/{id} is for writers and up (USERS-AND-ACCESS: Receipt R «no»; PrintController `writer:home/list`): the
  // reader's click opens a new tab with the list instead of a receipt. The pill should not be there for them.
  test('3b. no «Απόδειξη» pill for a reader, whom the receipt refuses', async ({ page }) => {
    await login(page, 'reader');
    await page.goto(`/home/${data.inform.id}`);
    await expect(page.locator('[data-action="receipt"]')).toHaveCount(0);
  });

  test('4. previews and downloads a file of the protocol', async ({ page }) => {
    await login(page, 'reader');
    await page.goto(`/home/${data.inform.id}`);
    const rows = page.locator('.attachment-row');
    await expect(rows).toHaveCount(2);
    const modal = page.locator('#preview-modal');
    await rows.filter({ hasText: data.inform.txt }).locator('.preview-button').click();
    await expect(modal).toBeVisible();
    await expect(modal).toHaveCSS('opacity', '1');
    await expect(page.locator('#preview-title')).toHaveText(data.inform.txt);
    await expect(page.frameLocator('#preview-body iframe').locator('pre')).toContainText(`Σημείωμα Z34 ${s}`);
    await expect(page.locator('#preview-download')).toHaveAttribute('href', /\/download\/\d+/);
    await evidence(page, 'z34-reader-preview');
    await modal.locator('.btn-close').click();
    await expect(modal).toBeHidden();

    // download: the stored file, as it was registered
    const href = await rows.filter({ hasText: data.inform.txt }).locator('a[href*="/download/"]').getAttribute('href');
    const file = await page.request.get(href);
    expect(file.status()).toBe(200);
    expect((await file.body()).toString('utf8')).toBe(`Σημείωμα Z34 ${s}\nδεύτερη γραμμή\n`);
    const pdfHref = await rows.filter({ hasText: data.inform.pdf }).locator('a[href*="/download/"]').getAttribute('href');
    const pdf = await page.request.get(pdfHref);
    expect(pdf.status()).toBe(200);
    expect((await pdf.body()).subarray(0, 8).toString()).toBe('%PDF-1.4');
    data.attachmentId = Number(href.match(/\/download\/(\d+)/)[1]);
  });

  test('5. searches: the top-bar box, its results, Σύνθετη αναζήτηση', async ({ page }) => {
    await login(page, 'reader');
    await page.goto('/home/list');
    const box = page.locator('#app-search-q');
    await box.click();
    await box.pressSequentially(`Z34-reader-${s}`);
    const suggestions = page.locator('#app-search-list .search-suggestion');
    await expect(suggestions.filter({ hasText: data.inform.subject })).toBeVisible();
    await evidence(page, 'z34-reader-suggestions', { clip: { x: 0, y: 0, width: 1440, height: 450 } });
    await Promise.all([page.waitForURL(/\/search\?q=/), box.press('Enter')]);
    const results = page.locator('#search-results');
    await expect(results).toContainText(data.inform.subject);
    await expect(results).toContainText(data.handle.subject);
    await evidence(page, 'z34-reader-search-results', { clip: { x: 0, y: 0, width: 1440, height: 700 } });

    // Σύνθετη: from the box's own button, with the same words
    await page.locator('#app-search-advanced').click();
    await page.waitForURL(/\/find\?/);
    await expect(page.locator('#s-words')).toHaveValue(`Z34-reader-${s}`);
    const area = await search(page, { words: `Z34-reader-${s}` }, { open: false });
    await expect(area.locator('#search-results')).toContainText(data.inform.subject);
    await expect(page.locator('.search-page').getByRole('link', { name: 'Νέο', exact: true })).toHaveCount(0);
    await evidence(page, 'z34-reader-advanced-search', { clip: { x: 0, y: 0, width: 1440, height: 800 } });
  });

  test('6. prints the protocol book page and downloads Excel; no printing of attachments', async ({ page, context }) => {
    await login(page, 'reader');
    await page.goto('/print');
    await expect(page.locator('#print-summary')).toContainText('πρωτόκολλ');
    await expect(page.locator('#mode-attachments')).toHaveCount(0);   // print attachments: not for readers
    await page.locator('#p-from').fill(data.inform.num);
    await page.locator('#p-to').fill(data.inform.num);
    await expect(page.locator('#print-summary')).toContainText('1 πρωτόκολλο');
    await evidence(page, 'z34-reader-print-page');
    const [book] = await Promise.all([context.waitForEvent('page'), page.locator('#print-open').click()]);
    await book.waitForLoadState();
    await expect(book.locator('#protocol-book .book-row')).toHaveCount(1);
    await expect(book.locator('#protocol-book')).toContainText(data.inform.subject);
    await evidence(book, 'z34-reader-protocol-book');
    await book.close();
    // the Excel file (its name read from the answer: the sandbox's Chromium names every download «download»)
    const [, xls] = await Promise.all([page.waitForEvent('download'),
      page.waitForResponse((r) => r.url().includes('/printed') && r.url().includes('target=xls')), page.locator('#print-xls').click()]);
    expect(xls.status()).toBe(200);
    expect(xls.headers()['content-disposition']).toMatch(/attachment; filename=.*\.xlsx/);

    // the attachments printout and the receipt are refused: back to the list, never a 500
    for (const url of ['/printAttachments', `/printedAttachments?etos=${data.inform.year}`, `/receipt/${data.inform.id}`]) {
      const res = await page.goto(url);
      expect(res.status(), url).toBeLessThan(400);
      await expect(page, url).toHaveURL(/\/home\/list/);
    }
  });

  test('7. the notepad: writes a note, finds it after a reload', async ({ page }) => {
    await login(page, 'reader');
    await page.goto('/home/list');
    const read = () => page.evaluate(async () => (await (await fetch('/notes', { headers: { Accept: 'application/json' } })).json()));
    const write = (body) => page.evaluate(async (text) => {
      const token = document.querySelector('meta[name="csrf-token"]').content;
      const headers = { 'X-CSRF-TOKEN': token, 'Content-Type': 'application/json', Accept: 'application/json' };
      return (await fetch('/notes', { method: 'POST', headers, body: JSON.stringify({ body: text, version: 0, force: true }) })).status;
    }, body);
    const before = (await read()).body;
    try {
      await page.evaluate(() => localStorage.removeItem('notes.open'));
      await page.reload();
      await page.locator('#notepad-tab').click();
      const editor = page.locator('#notepad-editor');
      await expect(editor).toHaveAttribute('contenteditable', 'true');
      await editor.click();
      await page.keyboard.press('Control+End');
      await page.keyboard.press('Enter');
      await page.keyboard.type(`Z34-reader-${s} να διαβάσω το ${data.inform.num}`);
      await expect(page.locator('#notepad-status')).toContainText('Αποθηκεύτηκε', { timeout: 10000 });
      await evidence(page, 'z34-reader-notepad');
      expect((await read()).body).toContain(`Z34-reader-${s} να διαβάσω το ${data.inform.num}`);
      await page.reload();
      await expect(page.locator('#notepad-editor')).toContainText(`Z34-reader-${s}`);
    } finally {
      expect(await write(before)).toBe(200);   // the reader's note as it was
      await page.evaluate(() => localStorage.removeItem('notes.open'));
    }
  });

  test('8. marks done the protocol assigned to them for διεκπεραίωση; still cannot save it', async ({ page }) => {
    await login(page, 'reader');
    await page.goto(`/home/${data.handle.id}`);
    await expect(page.locator('#f-thema')).toBeDisabled();
    await expect(page.locator('#protocol-form button[type=submit]')).toHaveCount(0);
    const done = page.getByRole('button', { name: 'Διεκπεραιώθηκε' });   // USERS-AND-ACCESS: R marks done when assigned (d)
    await expect(done).toBeVisible();
    await done.click();
    await expect(page.locator('main > .alert')).toContainText('Καταχωρίστηκε η ημερομηνία διεκπεραίωσης.');   // after the reload
    await expect(page).toHaveURL(new RegExp(`/home/${data.handle.id}$`));
    await expect(page.locator('#f-diekp_date')).not.toHaveValue('');
    await expect(page.getByRole('button', { name: 'Διεκπεραιώθηκε' })).toHaveCount(0);
    await evidence(page, 'z34-reader-marked-done');
    await page.goto('/home/list/f');
    await expect(page.locator('.protocol-row', { hasText: data.handle.subject })).toBeVisible();
  });

  // Z34 bug: after marking it done, the reader's page says «Μπορείτε να αλλάξετε το πρωτόκολλο για ακόμη N λεπτά» and
  // leaves «Διεκπεραιώθηκε την» editable (ProtocolAccess::for(), the READER branch sets doneDate and secondsLeft once
  // diekp_date is set), but nothing on the page can save a change: no Αποθήκευση for readers, and the «Διεκπεραιώθηκε»
  // pill is gone once the date is set (protocol-form.blade.php: `$canComplete && ! $protocol->diekp_date`). A changed date
  // is silently lost. Either the countdown and the open field go, or the reader gets a way to save the date.
  test('8b. after marking done, the reader is not offered a change they cannot save', async ({ page }) => {
    await login(page, 'reader');
    await page.goto(`/home/${data.handle.id}`);
    await expect(page.locator('#f-diekp_date')).not.toHaveValue('');
    const countdown = page.locator('.alert, [role=alert], .notice', { hasText: 'Μπορείτε να αλλάξετε το πρωτόκολλο' });
    const ways = await page.locator('#protocol-form button[type=submit]').count() + await page.getByRole('button', { name: 'Διεκπεραιώθηκε' }).count();
    if (ways === 0) {
      await expect(countdown).toHaveCount(0);
      await expect(page.locator('#f-diekp_date')).not.toBeEditable();
    }
  });

  test('9. what a reader must not reach is refused, without a 500', async ({ page }) => {
    await login(page, 'reader');

    // administration pages: back to /home (the administrators' middleware), or 403 (pages that check in boot)
    for (const url of ['/settings', '/users', '/backups', '/logs', '/arxeio', '/expired']) {
      const res = await page.goto(url);
      expect(res.status(), url).toBeLessThan(400);
      expect(new URL(page.url()).pathname, url).toBe('/home');
    }
    for (const url of ['/history', '/trash', '/checks', '/old-years']) {
      expect((await page.goto(url)).status(), url).toBe(403);
    }
    // the inbox: back to the list
    for (const url of ['/inbox', '/viewEmails']) {
      await page.goto(url);
      await expect(page, url).toHaveURL(/\/home\/list/);
    }
    await evidence(page, 'z34-reader-refused-inbox');

    // /home (a new protocol): read-only, nothing to save
    await page.goto('/home');
    await expect(page.locator('#f-thema')).toBeDisabled();
    await expect(page.locator('#protocol-form button[type=submit]')).toHaveCount(0);
    await expect(page.locator('#f-uploads')).toHaveCount(0);
    // ... and the form's actions called from the browser are refused
    await page.evaluate((subject) => { window.Livewire.all().find((c) => c.name === 'protocol-form').$wire.form.thema = subject; }, `Z34-reader-${s} δεν επιτρέπεται`);
    const create = await callForm(page, 'save');
    expect(create.status()).toBeLessThan(500);
    await expect(page.locator('#app-toasts .toast').last()).toContainText('Δεν επιτρέπεται η καταχώριση πρωτοκόλλου.');
    await evidence(page, 'z34-reader-save-refused');
    const upload = await callForm(page, '_startUpload', 'uploads', [{ name: 'x.txt', size: 3, type: 'text/plain' }], true);
    expect(upload.status()).toBe(403);

    // an existing protocol: save, delete, remove / rename a file, assign: refused, nothing changed
    await page.goto(`/home/${data.inform.id}`);
    await page.evaluate(() => { window.Livewire.all().find((c) => c.name === 'protocol-form').$wire.form.thema = 'Z34 αλλαγή από αναγνώστη'; });
    expect((await callForm(page, 'save')).status()).toBeLessThan(500);
    await expect(page.locator('#app-toasts .toast').last()).toContainText('Δεν επιτρέπεται');
    expect((await callForm(page, 'deleteProtocol')).status()).toBe(403);
    await page.goto(`/home/${data.inform.id}`);
    expect((await callForm(page, 'removeAttachment', data.attachmentId)).status()).toBeLessThan(500);
    await expect(page.locator('#app-toasts .toast').last()).toContainText('Δεν επιτρέπεται');
    await page.goto(`/home/${data.inform.id}`);
    expect((await callForm(page, 'renameAttachment', data.attachmentId, 'μετονομασία')).status()).toBeLessThan(500);
    await expect(page.locator('#app-toasts .toast').last()).toContainText('Δεν επιτρέπεται');
    await page.goto(`/home/${data.inform.id}`);
    expect((await callForm(page, 'assignOnly')).status()).toBeLessThan(500);
    await page.goto(`/home/${data.inform.id}`);
    await expect(page.locator('#f-thema')).toHaveValue(data.inform.subject);
    await expect(page.locator('.attachment-row')).toHaveCount(2);
    await expect(page.locator('.attachment-row', { hasText: data.inform.txt })).toBeVisible();

    // no protocol was registered by the attempt on /home
    const found = await search(page, { words: `Z34-reader-${s} δεν επιτρέπεται` });
    await expect(found.locator('#search-results')).toHaveCount(0);

    // the administrators' Livewire pages, replayed with their state: refused for the reader (answered for the admin)
    expect(data.adminReplay).toBe(200);
    await page.goto('/home/list');
    for (const [url, snapshot] of Object.entries(data.snapshots)) {
      expect((await livewireCall(page, snapshot, '$refresh')).status, url).toBe(403);
    }
  });

  test('10. signs out from the user menu', async ({ page }) => {
    await login(page, 'reader');
    await page.goto('/home/list');
    const bar = page.locator('nav.app-topbar');
    await bar.locator('#nav-user').click();
    await expect(bar.getByRole('link', { name: 'Ρυθμίσεις' })).toHaveCount(0);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/home')), bar.getByRole('button', { name: 'Έξοδος' }).click()]);
    await page.goto('/home/list');
    await expect(page).toHaveURL(/\/login/);
    await evidence(page, 'z34-reader-signed-out');
  });
});

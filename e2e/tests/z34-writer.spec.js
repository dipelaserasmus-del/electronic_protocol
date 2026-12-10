// Z34: a writer's (Συγγραφέας) typical day, end to end in the running app: sign in, the list, a new incoming protocol
// with a file, an e-mail from Εισερχόμενα, copy as new, a change within the edit time limit, the top-bar search and
// Σύνθετη αναζήτηση, a file's preview, the receipt, the notepad, a file to the trash and back, the pages a writer may
// not open, sign out. Other agents use the same database at the same time: every protocol here carries
// «Z34-writer-<stamp>» in its subject and is found by it; no global setting is changed.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol, notice, search, openInbox, inboxReady } = require('./helpers');

const stamp = () => `${Date.now()}${Math.floor(Math.random() * 1000)}`;
const numberIn = (text) => text.match(/Καταχωρίστηκε με αριθμό (\d+)\/(\d{4})/).slice(1);

// every test: no 500 from the app, no uncaught script error on its pages (also on pages it opens, as the receipt)
let problems;
test.beforeEach(async ({ page, context, baseURL }) => {
  problems = { server: [], scripts: [], console: [] };
  const app = new URL(baseURL).origin;
  context.on('response', (r) => {
    if (r.status() >= 500 && r.url().startsWith(app)) problems.server.push(`${r.status()} ${r.request().method()} ${r.url()}`);
  });
  const watch = (p) => {
    p.on('pageerror', (e) => problems.scripts.push(String(e)));
    p.on('console', (m) => { if (m.type() === 'error') problems.console.push(m.text()); });
  };
  watch(page);
  context.on('page', watch);
});
test.afterEach(async ({}, info) => {
  if (problems.console.length) {
    info.annotations.push({ type: 'console errors', description: problems.console.join('\n') });
    console.log(`[${info.title}] console errors:\n${problems.console.join('\n')}`);
  }
  expect(problems.server, 'responses with 5xx').toEqual([]);
  expect(problems.scripts, 'uncaught script errors').toEqual([]);
});

/** A new incoming protocol of the writer, with a PDF and a text file; returns what the day needs of it. */
async function newIncoming(page, label) {
  const s = stamp();
  const subject = `Z34-writer-${s} ${label}`;
  const pdf = `z34-writer-${s}.pdf`;
  const txt = `z34-writer-${s}.txt`;
  await page.goto('/home');
  await expect(page.locator('main')).toContainText('Νέο πρωτόκολλο');
  await fillProtocol(page, {
    thema: subject, fakelos: 'first',
    in_num: `Φ.12/${s}/Δ1`, in_date: '01/12/2026', in_topos_ekdosis: 'Αθήνα',
    in_arxi_ekdosis: 'Διεύθυνση Δοκιμών Z34', in_paraliptis: 'Συγγραφέας Δοκιμών',
  });
  await page.setInputFiles('#f-uploads', [
    { name: pdf, mimeType: 'application/pdf', buffer: Buffer.from(`%PDF-1.4 Z34 ${s}\n%%EOF\n`) },
    { name: txt, mimeType: 'text/plain', buffer: Buffer.from(`Σημείωμα Z34 ${s}\nδεύτερη γραμμή\n`) },
  ]);
  await expect(page.locator('#attachments .upload-row')).toHaveCount(2);
  await saveProtocol(page);
  const [num, year] = numberIn(await notice(page));
  return { subject, s, pdf, txt, num, year, url: page.url(), id: page.url().match(/\/home\/(\d+)$/)[1] };
}

test.describe('Z34 writer: typical day', () => {
  test('signs in, sees the list, registers an incoming protocol with files', async ({ page }) => {
    await login(page, 'writer');
    await expect(page).toHaveURL(/\/home\/list/);
    await expect(page.locator('#nav-user')).toContainText('Συγγραφέας');
    await expect(page.locator('.protocol-row').first()).toBeVisible();
    await evidence(page, 'z34-writer-list');

    const p = await newIncoming(page, 'εισερχόμενο');
    expect(await notice(page)).toContain(`Καταχωρίστηκε με αριθμό ${p.num}/${p.year}`);
    await expect(page.locator('#f-thema')).toHaveValue(p.subject);
    await expect(page.locator('#f-in_arxi_ekdosis')).toHaveValue('Διεύθυνση Δοκιμών Z34');
    await expect(page.locator('#f-in_date')).toHaveValue('01/12/2026');
    await expect(page.locator('#f-fakelos')).not.toHaveValue('');
    for (const name of [p.pdf, p.txt]) {
      await expect(page.locator('#attachments a[href*="/download/"]', { hasText: name })).toBeVisible();
    }
    const pdfLink = page.locator('#attachments a[href*="/download/"]', { hasText: p.pdf });
    expect((await (await page.request.get(await pdfLink.getAttribute('href'))).body()).toString()).toContain(`Z34 ${p.s}`);
    // the edit time limit (10 minutes in the demo settings): the time left is said
    await expect(page.locator('.alert', { hasText: 'Μπορείτε να αλλάξετε το πρωτόκολλο για ακόμη' })).toBeVisible();
    await evidence(page, 'z34-writer-new-incoming', { fullPage: true });

    // in the list, with its number
    await page.goto('/home/list');
    const row = page.locator('.protocol-row', { hasText: p.subject });
    await expect(row).toHaveCount(1);
    await expect(row.locator('a.fw-bold')).toHaveText(`${p.num}/${p.year}`);
    await expect(row.locator('a.fw-bold')).toHaveAttribute('href', new RegExp(`/home/${p.id}$`));
  });

  test('registers an e-mail from Εισερχόμενα with its attachments', async ({ page }) => {
    test.setTimeout(180_000);
    // mock e-mails with attachments; other agents may register some of them, so the first one still waiting is taken
    const candidates = [
      'Διαβιβαστικό αίτησης άδειας εκπαιδευτικού', 'Βεβαίωση παρακολούθησης σεμιναρίου',
      'Πρόσκληση σε επιμορφωτική ημερίδα εκπαιδευτικών', 'Πρόσκληση σε σεμινάριο ψηφιακών δεξιοτήτων',
      'Πρόσκληση σε σεμινάριο ασφάλειας στο διαδίκτυο', 'Αποστολή στοιχείων — πίνακες και σαρωμένο έγγραφο',
      'Διαβιβαστικό εγγράφων μαθητή',
    ];
    await login(page, 'writer');
    await expect(page.locator('nav.app-topbar').getByRole('link', { name: /Εισερχόμενα/ })).toBeVisible();

    let message; let chosen;
    for (const p of [1, 2, 3, 4, 5]) {
      await openInbox(page, `/inbox?page=${p}`);
      await expect(page.locator('[data-inbox-state="ready"]')).toBeVisible();
      for (const subject of candidates) {
        const m = page.locator('article.inbox-message:not(.is-done)', { has: page.locator('.inbox-subject', { hasText: subject }) }).first();
        if (await m.count()) { message = m; chosen = subject; break; }
      }
      if (message || (await page.locator('article.inbox-message').count()) === 0) break;
    }
    expect(message, 'a mock e-mail with attachments still waits in the inbox').toBeTruthy();
    const before = Number(await page.locator('#inbox-count').getAttribute('data-total'));
    const uid = await message.getAttribute('data-uid');
    message = page.locator(`article.inbox-message[data-uid="${uid}"]`);   // by its uid: done, it no longer matches :not(.is-done)
    await message.scrollIntoViewIfNeeded();

    // the form is filled in from the e-mail; the files are ticked
    await expect(message.locator(`#f-${uid}-thema`)).toHaveValue(new RegExp(chosen));
    const files = (await message.locator('.inbox-attachment a.text-break').allInnerTexts()).map((t) => t.trim());
    expect(files.length).toBeGreaterThan(0);
    for (const box of await message.locator('.inbox-attachment input[type=checkbox]').all()) await expect(box).toBeChecked();
    // a folder is required; then «Καταχώριση» (and «Ναι, καταχώριση» when earlier runs left one like it)
    await message.locator(`#f-${uid}-fakelos`).click();
    await message.locator(`#folder-list-${uid} li[role=option]`).first().click();
    await evidence(page, 'z34-writer-inbox-form', { clip: await message.locator('form.inbox-form').boundingBox() });
    await message.locator('[data-action="register"]').click();
    const done = message.locator('.inbox-done');
    const anyway = message.locator('[data-action="register-anyway"]');
    await expect(done.or(anyway)).toBeVisible({ timeout: 30_000 });
    if (await anyway.isVisible()) await anyway.click();
    await expect(done).toContainText('Καταχωρίστηκε με αριθμό', { timeout: 30_000 });

    // the e-mail is marked: green, its number in the list on the left
    await expect(message).toHaveClass(/is-done/);
    const [num, year] = numberIn((await done.innerText()).replace(/\s+/g, ' '));
    await expect(page.locator('#inbox-sidebar .inbox-sidebar-item.is-done', { hasText: `${num}/${year}` })).toHaveCount(1);
    await expect(message.locator('.inbox-saved-files .inbox-saved-file')).toHaveCount(files.length + 1);   // + the .eml
    await message.scrollIntoViewIfNeeded();
    await evidence(page, 'z34-writer-inbox-registered', { clip: await message.boundingBox() });

    // the protocol has the e-mail's files and the e-mail itself; the registrant is the writer
    const id = (await done.locator('a', { hasText: 'Άνοιγμα πρωτοκόλλου' }).getAttribute('href')).match(/\/home\/(\d+)$/)[1];
    await page.goto(`/home/${id}`);
    await expect(page.locator('#f-thema')).toHaveValue(new RegExp(chosen));
    // stored names lose characters unsafe in file names, «(1)» → «-1-» (App\Support\FileNames::clean, as before)
    const stored = (name) => name.replace(/[<>:"/\\|?*#[\]@!$&'()+,;={}^~`]/g, '-');
    await expect(page.locator('#attachments .attachment-row')).toHaveCount(files.length + 1);
    for (const name of files) {
      await expect(page.locator('#attachments a[href*="/download/"]', { hasText: stored(name) })).toHaveCount(1);
    }
    await expect(page.locator('#attachments a[href*="/download/"]', { hasText: /\.eml$/ })).toHaveCount(1);
    await evidence(page, 'z34-writer-inbox-protocol', { fullPage: true });

    // it left the inbox (other agents may move other e-mails meanwhile: at most the count before, minus this one)
    await openInbox(page, '/inbox');
    expect(Number(await page.locator('#inbox-count').getAttribute('data-total'))).toBeLessThanOrEqual(before - 1);
    await expect(page.locator(`article.inbox-message[data-uid="${uid}"]:not(.is-done)`)).toHaveCount(0);
  });

  test('changes their own protocol within the time limit and copies it as new', async ({ page }) => {
    await login(page, 'writer');
    const p = await newIncoming(page, 'αλλαγή');
    await expect(page.locator('main')).toContainText('Επεξεργασία πρωτοκόλλου');

    // a change within the limit
    await page.locator('#f-paratiriseis').fill(`Τηλεφώνησε ο κ. Δοκιμής ${p.s}`);
    await page.locator('#f-paratiriseis').press('Tab');
    await page.locator('#form-save').click();
    await expect(page.locator('main > .alert', { hasText: 'Οι αλλαγές αποθηκεύτηκαν' })).toBeVisible();
    await page.goto(p.url);
    await expect(page.locator('#f-paratiriseis')).toHaveValue(`Τηλεφώνησε ο κ. Δοκιμής ${p.s}`);
    await expect(page.locator('#f-thema')).toBeEditable();
    await evidence(page, 'z34-writer-edited', { clip: { x: 0, y: 0, width: 1440, height: 700 } });

    // copy as new: the form with the old content, a new number on save, the old number offered as related
    await Promise.all([page.waitForURL(new RegExp(`/home/${p.id}/1$`)), page.locator('[data-form-actions] [data-action=copy]').click()]);
    await expect(page.locator('main')).toContainText('Αντιγραφή ως νέο πρωτόκολλο');
    await expect(page.locator('#f-thema')).toHaveValue(p.subject);
    await expect(page.locator('#f-in_arxi_ekdosis')).toHaveValue('Διεύθυνση Δοκιμών Z34');
    const offer = page.locator('#related-suggestions');
    await expect(offer).toContainText(`+ ${p.num}/${p.year}`);
    await offer.locator(`[data-suggest="${p.num}/${p.year}"]`).click();
    await expect(page.locator(`#related-box .related-pill[data-tag="${p.num}/${p.year}"]`)).toBeVisible();
    const copySubject = `${p.subject} αντίγραφο`;
    await page.locator('#f-thema').fill(copySubject);
    await page.locator('#f-thema').press('Tab');
    await evidence(page, 'z34-writer-copy-form', { clip: { x: 0, y: 0, width: 1440, height: 700 } });
    await saveProtocol(page);
    const [num, year] = numberIn(await notice(page));
    expect(`${num}/${year}`).not.toBe(`${p.num}/${p.year}`);
    expect(page.url()).not.toBe(p.url);
    await expect(page.locator('#f-thema')).toHaveValue(copySubject);
    await expect(page.locator('#related-box .related-pill', { hasText: `${p.num}/${p.year}` })).toHaveCount(1);
    // the original is unchanged
    await page.goto(p.url);
    await expect(page.locator('#f-thema')).toHaveValue(p.subject);
  });

  test('finds the protocol with the top-bar box and with Σύνθετη αναζήτηση', async ({ page }) => {
    await login(page, 'writer');
    const p = await newIncoming(page, 'αναζήτηση');

    // top bar: suggestions while typing, ↓ Enter opens it
    await page.goto('/home/list');
    const box = page.locator('#app-search-q');
    await box.click();
    await box.pressSequentially(`z34-writer-${p.s}`);
    const suggestion = page.locator('#app-search-list .search-suggestion', { hasText: p.subject });
    await expect(suggestion).toHaveCount(1);
    await evidence(page, 'z34-writer-search-box', { clip: { x: 0, y: 0, width: 1440, height: 450 } });
    // Enter with nothing chosen: the results page
    await Promise.all([page.waitForURL(/\/search\?q=/), box.press('Enter')]);
    await expect(page.locator('#search-results')).toContainText(p.subject);
    await expect(page.locator('#search-results')).toContainText(`${p.num}/${p.year}`);
    await evidence(page, 'z34-writer-search-results');

    // Σύνθετη αναζήτηση: by subject (lower case, no accents) and by the incoming number
    const results = await search(page, { thema: `z34-writer-${p.s} αναζητηση` });
    await expect(results.locator('#search-count')).toContainText('Βρέθηκαν 1 πρωτόκολλο');
    await expect(results.locator('#search-results')).toContainText(p.subject);
    await evidence(page, 'z34-writer-advanced-search', { fullPage: true });
    await Promise.all([page.waitForURL(/\/find$/), page.locator('#search-clear').click()]);
    await search(page, { in_num: `${p.s}/Δ1` }, { open: false });
    await expect(page.locator('#search-results')).toContainText(p.subject);
    await Promise.all([page.waitForURL(new RegExp(`/home/${p.id}`)), page.locator('#search-results a', { hasText: `${p.num}/${p.year}` }).first().click()]);
  });

  test('previews an attachment and prints the receipt', async ({ page, context }) => {
    await login(page, 'writer');
    const p = await newIncoming(page, 'προβολή');

    const modal = page.locator('#preview-modal');
    await page.locator('#attachments .attachment-row', { hasText: p.txt }).locator('.preview-button').click();
    await expect(modal).toBeVisible();
    await expect(modal).toHaveCSS('opacity', '1');
    await expect(page.locator('#preview-title')).toHaveText(p.txt);
    await expect(page.frameLocator('#preview-body iframe').locator('pre')).toContainText(`Σημείωμα Z34 ${p.s}`);
    await evidence(page, 'z34-writer-preview');
    await modal.locator('.btn-close').click();
    await expect(modal).toBeHidden();

    const [receipt] = await Promise.all([context.waitForEvent('page'), page.locator('[data-form-actions] [data-action=receipt]').click()]);
    await receipt.waitForLoadState();
    await expect(receipt.locator('#receipt')).toContainText(p.subject);
    await expect(receipt.locator('#receipt-number')).toHaveText(`${p.num}/${p.year}`);
    await expect(receipt.locator('#receipt-date')).toHaveText(/^\d\d\/\d\d\/\d{4}$/);
    await evidence(receipt, 'z34-writer-receipt');
    await receipt.emulateMedia({ media: 'print' });
    await expect(receipt.locator('.toolbar')).toBeHidden();
    await receipt.close();
  });

  test('writes in the notepad', async ({ page }) => {
    await login(page, 'writer');
    await page.goto('/home/list');
    const stored = () => page.evaluate(async () => (await (await fetch('/notes', { headers: { Accept: 'application/json' } })).json()).body);
    const previous = await stored();
    const line = `Z34-writer ${stamp()}: να σταλεί απάντηση στη Διεύθυνση`;
    try {
      if (await page.locator('#notepad-panel').isHidden()) await page.locator('#notepad-tab').click();
      const editor = page.locator('#notepad-editor');
      await expect(editor).toHaveAttribute('contenteditable', 'true');
      await editor.click();
      await page.keyboard.press('Control+End');
      await page.keyboard.press('Enter');
      await page.keyboard.type(line);
      await expect(page.locator('#notepad-status')).toContainText('Αποθηκεύτηκε', { timeout: 10_000 });
      expect(await stored()).toContain(line);
      await evidence(page, 'z34-writer-notepad');
      // kept for the next page
      await page.goto('/find');
      if (await page.locator('#notepad-panel').isHidden()) await page.locator('#notepad-tab').click();
      await expect(page.locator('#notepad-editor')).toContainText(line);
    } finally {
      // the writer's note as it was before
      await page.evaluate(async (text) => {
        const token = document.querySelector('meta[name="csrf-token"]').content;
        const headers = { 'X-CSRF-TOKEN': token, 'Content-Type': 'application/json', Accept: 'application/json' };
        await fetch('/notes', { method: 'POST', headers, body: JSON.stringify({ body: text ?? '', version: 0, force: true }) });
      }, previous);
    }
  });

  test('removes an attachment of their protocol and restores it from the trash', async ({ page }) => {
    await login(page, 'writer');
    const p = await newIncoming(page, 'κάδος');

    const row = page.locator('#attachments .attachment-row', { hasText: p.pdf });
    await row.locator('button[title="Στον κάδο"]').click();
    await expect(page.locator('#app-confirm')).toContainText(p.pdf);
    await page.locator('#app-confirm [data-confirm-yes]').click();
    await expect(row).toHaveCount(0);
    await expect(page.locator('#attachments .attachment-row', { hasText: p.txt })).toHaveCount(1);
    const open = page.locator('#app-toasts .toast a', { hasText: 'Άνοιγμα κάδου' });
    await expect(open).toBeVisible();
    await open.click();

    await expect(page).toHaveURL(/\/trash\?tab=files/);
    const trashed = page.locator('.trash-row', { hasText: p.pdf });
    await expect(trashed).toBeVisible();
    await expect(trashed).toContainText(`${p.num}/${p.year}`);
    await expect(page.locator('[data-action="purge-file"]')).toHaveCount(0);   // never for good
    await evidence(page, 'z34-writer-trash');
    await trashed.locator('[data-action="restore-file"]').click();
    await expect(trashed).toHaveCount(0);
    await page.locator('#app-toasts .toast a', { hasText: 'Άνοιγμα πρωτοκόλλου' }).click();
    await expect(page).toHaveURL(p.url);
    const link = page.locator('#attachments a[href*="/download/"]', { hasText: p.pdf });
    await expect(link).toBeVisible();
    expect((await (await page.request.get(await link.getAttribute('href'))).body()).toString()).toContain(`Z34 ${p.s}`);
    await evidence(page, 'z34-writer-restored', { fullPage: true });
  });

  test('cannot open Ρυθμίσεις, Χρήστες, Ιστορικό ενεργειών', async ({ page }) => {
    await login(page, 'writer');
    await page.goto('/home/list');
    await page.locator('#nav-user').click();
    const menu = page.locator('.user-menu');
    await expect(menu).toBeVisible();
    for (const label of ['Ρυθμίσεις', 'Χρήστες', 'Ιστορικό ενεργειών', 'Αρχεία καταγραφής', 'Αντίγραφα ασφαλείας']) {
      await expect(menu.getByRole('link', { name: label, exact: true })).toHaveCount(0);
    }
    await evidence(page, 'z34-writer-menu');

    const settings = await page.goto('/settings');
    expect(settings.status()).toBeLessThan(500);
    await expect(page).not.toHaveURL(/\/settings/);
    const users = await page.goto('/users');
    expect(users.status()).toBeLessThan(500);
    await expect(page).not.toHaveURL(/\/users/);
    const history = await page.goto('/history');
    expect(history.status()).toBe(403);
    for (const url of ['/logs', '/backups']) {
      const r = await page.goto(url);
      expect(r.status() === 403 || !page.url().includes(url), `${url} refused`).toBe(true);
    }
  });

  test('signs out', async ({ page }) => {
    await login(page, 'writer');
    await page.locator('#nav-user').click();
    await Promise.all([page.waitForURL((u) => !/\/home/.test(u.pathname)), page.locator('.user-menu button', { hasText: 'Έξοδος' }).click()]);
    await expect(page.locator('input[name=username]')).toBeVisible();
    await evidence(page, 'z34-writer-signed-out');
    await page.goto('/home/list');
    await expect(page).toHaveURL(/\/login$|\/$/);
  });
});

// Z34: an assigner's (Αναθέτων) typical day, end to end in the running app, with the writer in a second browser:
// the assigner registers an incoming protocol and assigns it to the writer for διεκπεραίωση (and to the reader for
// ενημέρωση) with a deadline; sees it in the lists of all users and of the writer; uses «Έλεγχοι πρωτοκόλλου» (no
// «Κενά στην αρίθμηση» for this role, S08); the writer finds it under «προς Διεκπεραίωση», fills in the outgoing part
// and the done date and saves; the assigner sees it done, with who changed it last; the history is the
// administrator's (X02): the assigner has no «Ιστορικό», the administrator's shows who did what. The assigner cannot
// open Ρυθμίσεις, Χρήστες, Ιστορικό ενεργειών.
// Other agents use the same database at the same time: the protocol carries «Z34-assigner-<stamp>» in its subject and
// is found by it; no global setting is changed.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol, notice } = require('./helpers');

const stamp = `${Date.now()}${Math.floor(Math.random() * 1000)}`;
const subject = `Z34-assigner-${stamp} αίτημα για απάντηση`;
const numberIn = (text) => text.match(/Καταχωρίστηκε με αριθμό (\d+)\/(\d{4})/).slice(1);
const pad = (n) => String(n).padStart(2, '0');
const ddmmyyyy = (d) => `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
const inDays = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return ddmmyyyy(d); };

// what the day shares between its steps (serial: one worker, in order)
const p = { subject };

// every test: no 500 from the app, no uncaught script error, on every page of every browser context it opens
let problems;
const app = (baseURL) => new URL(baseURL).origin;
function watch(context, origin) {
  context.on('response', (r) => {
    if (r.status() >= 500 && r.url().startsWith(origin)) problems.server.push(`${r.status()} ${r.request().method()} ${r.url()}`);
  });
  const onPage = (pg) => {
    pg.on('pageerror', (e) => problems.scripts.push(String(e)));
    pg.on('console', (m) => { if (m.type() === 'error') problems.console.push(m.text()); });
  };
  context.pages().forEach(onPage);
  context.on('page', onPage);
}
test.beforeEach(async ({ context, baseURL }) => {
  problems = { server: [], scripts: [], console: [] };
  watch(context, app(baseURL));
});
test.afterEach(async ({}, info) => {
  if (problems.console.length) {
    info.annotations.push({ type: 'console errors', description: problems.console.join('\n') });
    console.log(`[${info.title}] console errors:\n${problems.console.join('\n')}`);
  }
  expect(problems.server, 'responses with 5xx').toEqual([]);
  expect(problems.scripts, 'uncaught script errors').toEqual([]);
});

/** A second signed-in browser (its own cookies), watched like the first. */
async function signedIn(browser, baseURL, username) {
  const context = await browser.newContext();
  watch(context, app(baseURL));
  const page = await context.newPage();
  await login(page, username);
  return { context, page };
}

/** A section of the protocol page may be collapsed (each user's own layout, R1i): open it. */
async function openSection(page, id) {
  const toggle = page.locator(`[data-section-toggle="${id}"]`);
  if ((await toggle.getAttribute('aria-expanded')) !== 'true') {
    const done = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
    await toggle.click();
    await done;
  }
  await expect(page.locator(`[data-section-toggle="${id}"]`)).toHaveAttribute('aria-expanded', 'true');
}

test.describe.serial('Z34 assigner: typical day', () => {
  test('signs in, registers an incoming protocol and assigns it to the writer (διεκπεραίωση) and the reader (ενημέρωση)', async ({ page }) => {
    await login(page, 'anathetis');
    await expect(page.locator('#nav-user')).toContainText('Αναθέτων');
    await page.goto('/home');
    await expect(page.locator('main')).toContainText('Νέο πρωτόκολλο');

    p.deadline = inDays(7);
    await fillProtocol(page, {
      thema: subject, fakelos: 'first',
      in_num: `Φ.21/${stamp}/Β2`, in_date: inDays(-1), in_topos_ekdosis: 'Πειραιάς',
      in_arxi_ekdosis: 'Διεύθυνση Δοκιμών Z34 Αναθέτων',
    });
    await openSection(page, 'assign');
    await expect(page.locator('#f-handle')).toBeEnabled();
    await page.locator('#f-handle').selectOption({ label: 'Συγγραφέας Δοκιμών' });
    await page.locator('#f-inform').selectOption({ label: 'Αναγνώστης Δοκιμών' });
    await page.locator('#f-diekp_eos').fill(p.deadline);
    await page.locator('#f-diekp_eos').press('Tab');
    await evidence(page, 'z34-assigner-new-assign', { fullPage: true });
    await saveProtocol(page);

    const text = await notice(page);
    [p.num, p.year] = numberIn(text);
    p.url = page.url();
    p.id = p.url.match(/\/home\/(\d+)$/)[1];
    p.mailed = /Στάλθηκε email ανάθεσης στον Συγγραφέας Δοκιμών/.test(text);
    expect(text).not.toMatch(/Δεν ήταν δυνατή η αποστολή/);

    // the saved protocol keeps the assignment and the deadline
    await openSection(page, 'assign');
    await expect(page.locator('#f-thema')).toHaveValue(subject);
    expect(await page.locator('#f-handle option:checked').allInnerTexts()).toEqual(['Συγγραφέας Δοκιμών']);
    expect(await page.locator('#f-inform option:checked').allInnerTexts()).toEqual(['Αναγνώστης Δοκιμών']);
    await expect(page.locator('#f-diekp_eos')).toHaveValue(p.deadline);
    await evidence(page, 'z34-assigner-saved', { fullPage: true });
  });

  test('the assignment e-mail reaches the writer, when the school sends them', async ({ request }) => {
    test.skip(!p.mailed, 'assignment e-mails are off in this installation (the save notice named none)');
    const search = await request.get(`http://localhost:8025/api/v1/search?query=${encodeURIComponent(`to:writer@school.test subject:"${stamp}"`)}`);
    expect(search.ok()).toBe(true);
    const found = await search.json();
    expect(found.messages.map((m) => m.Subject)).toContain(`Ανάθεση Πρωτοκόλλου για Διεκπεραίωση με θέμα "${subject}"`);
  });

  test('sees the assignment in the list of all users and in the writer\'s list', async ({ page }) => {
    await login(page, 'anathetis');
    // «Όλοι οι χρήστες → προς Διεκπεραίωση»
    await page.goto('/home/list/d/a');
    const row = page.locator('.protocol-row', { hasText: subject });
    await expect(row).toHaveCount(1);
    await expect(row.locator('a.fw-bold')).toHaveText(`${p.num}/${p.year}`);
    await expect(row.locator('.assignee-pill[data-type="d"]')).toHaveAttribute('title', 'Διεκπεραίωση: Συγγραφέας Δοκιμών');
    await expect(row.locator('.badge', { hasText: `έως ${p.deadline}` })).toBeVisible();
    await evidence(page, 'z34-assigner-list-all-d', { clip: { x: 0, y: 0, width: 1440, height: 700 } });

    // the user selector: the writer's open assignments
    await page.goto('/home/list/d');
    const who = page.locator('#list-who');
    await expect(who).toBeVisible();
    const writer = who.locator('option', { hasText: 'Συγγραφέας Δοκιμών' }).first();
    const writerId = await writer.getAttribute('value');
    const listed = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
    await who.selectOption(writerId);
    await listed;
    await expect(page.locator('.protocol-row', { hasText: subject })).toHaveCount(1);
    // and the Λίστα menu's «Ανά χρήστη → Διεκπ.» link
    await page.goto(`/home/list/d/${writerId}`);
    await expect(page.locator('.protocol-row', { hasText: subject })).toHaveCount(1);
    // the reader's «Ενημ.»
    await page.goto('/home/list/e/a');
    const informed = page.locator('.protocol-row', { hasText: subject });
    await expect(informed).toHaveCount(1);
  });

  test('uses Έλεγχοι πρωτοκόλλου: no missing numbers for this role, its own protocol without a file', async ({ page }) => {
    await login(page, 'anathetis');
    await page.goto('/home/list');
    await page.locator('nav.app-topbar #nav-user').click();
    await page.locator('.user-menu-manage').getByRole('link', { name: 'Έλεγχοι πρωτοκόλλου' }).click();
    await expect(page).toHaveURL(/\/checks/);
    await expect(page.locator('h1')).toHaveText('Έλεγχοι πρωτοκόλλου');
    await expect(page.locator('#checks-summary')).toBeVisible();
    // S08: the gaps are for the administrator and the Υπεύθυνος Πρωτοκόλλου only
    await expect(page.locator('#check-gaps')).toHaveCount(0);
    await expect(page.locator('.checks-action')).toHaveCount(0);   // «Καταχώριση με το …»: not for this role
    await expect(page.locator('#check-attachments')).toBeVisible();

    // «Δικά μου»: the protocol registered this morning has no file and no ΑΔΑ
    const filtered = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
    await page.locator('#checks-filters [data-filter="m"]').click();
    await filtered;
    await expect(page.locator('#checks-filters [data-filter="m"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('#checks-summary')).toContainText('στα δικά σας πρωτόκολλα');
    const box = page.locator('#check-attachments');
    await box.locator('.checks-toggle').click();
    await expect(page.locator('#check-attachments-body')).toHaveAttribute('class', 'collapse show');
    const finding = box.locator('.checks-finding').filter({ has: page.locator(`a[href$="/home/${p.id}"]`) });
    await expect(finding).toHaveCount(1);
    await expect(finding.locator('.checks-ref')).toContainText(`${p.num}/${p.year}`);
    await evidence(page, 'z34-assigner-checks', { fullPage: true });
  });

  test('the writer, in a second browser, finds it under «προς Διεκπεραίωση», adds the outgoing part and marks it done', async ({ browser, baseURL }) => {
    const { context, page } = await signedIn(browser, baseURL, 'writer');
    try {
      // the list's «προς Διεκπεραίωση», from the Λίστα menu
      await page.goto('/home/list');
      await page.locator('nav.app-topbar [aria-label="Περισσότερες: Λίστα"]').click();
      const menu = page.locator('nav.app-topbar .dropdown-menu.show');
      await expect(menu.locator('.dropdown-header', { hasText: 'Όλοι οι χρήστες' })).toHaveCount(0);   // a writer's own lists only
      await Promise.all([page.waitForURL(/\/home\/list\/d$/), menu.locator('a.dropdown-item[href$="/home/list/d"]').click()]);
      await expect(page.locator('[data-filter="d"]')).toHaveAttribute('aria-pressed', 'true');
      const row = page.locator('.protocol-row', { hasText: subject });
      await expect(row).toHaveCount(1);
      await expect(row.locator('.badge', { hasText: `έως ${p.deadline}` })).toBeVisible();
      await evidence(page, 'z34-assigner-writer-list-d', { clip: { x: 0, y: 0, width: 1440, height: 700 } });

      await Promise.all([page.waitForURL(new RegExp(`/home/${p.id}$`)), row.locator('a.fw-bold').click()]);
      await expect(page.locator('#f-thema')).toHaveValue(subject);
      // the writer cannot assign; the outgoing part and the done date are open to the one assigned for διεκπεραίωση (S07)
      await openSection(page, 'assign');
      await expect(page.locator('#f-handle')).toBeDisabled();
      await openSection(page, 'outgoing');
      await openSection(page, 'done');
      await expect(page.locator('#f-out_to')).toBeEditable();
      await expect(page.locator('#f-diekp_date')).toBeEditable();
      await expect(page.locator('#done-deadline')).toContainText(`Προθεσμία: ${p.deadline}`);

      await page.locator('#f-out_to').fill('Διεύθυνση Δοκιμών Z34 Αναθέτων');
      await page.locator('#f-out_to').press('Tab');
      await page.locator('#f-out_perilipsi').fill(`Απάντηση στο ${p.num}/${p.year} (${stamp})`);
      await page.locator('#f-out_perilipsi').press('Tab');
      // wire:model.change: sent with the save, no request of its own
      await page.locator('[data-date-input]', { has: page.locator('#f-out_date') }).locator('[data-date-action="today"]').click();
      await expect(page.locator('#f-out_date')).toHaveValue(inDays(0));
      const doneToday = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
      await page.locator('[data-date-input]', { has: page.locator('#f-diekp_date') }).locator('[data-date-action="today"]').click();
      await doneToday;
      await expect(page.locator('#f-diekp_date')).toHaveValue(inDays(0));
      // the protocol has a folder (the assigner chose one): no warning under the date
      await expect(page.locator('#done-needs-folder')).toHaveCount(0);
      await evidence(page, 'z34-assigner-writer-done-form', { fullPage: true });

      await page.locator('#form-save').click();
      await expect(page.locator('main > .alert', { hasText: 'Οι αλλαγές αποθηκεύτηκαν' })).toBeVisible();
      await page.goto(p.url);
      await openSection(page, 'outgoing');
      await openSection(page, 'done');
      await expect(page.locator('#f-out_to')).toHaveValue('Διεύθυνση Δοκιμών Z34 Αναθέτων');
      await expect(page.locator('#f-out_date')).toHaveValue(inDays(0));
      await expect(page.locator('#f-diekp_date')).toHaveValue(inDays(0));
      await expect(page.locator('[wire\\:click="markDone"]')).toHaveCount(0);   // done: no «Διεκπεραιώθηκε» button

      // it left «προς Διεκπεραίωση» and is under «Διεκπεραιώθηκε»
      await page.goto('/home/list/d');
      await expect(page.locator('.protocol-row', { hasText: subject })).toHaveCount(0);
      await page.goto('/home/list/f');
      const done = page.locator('.protocol-row', { hasText: subject });
      await expect(done).toHaveCount(1);
      await expect(done.locator('.badge', { hasText: `✔ ${inDays(0)}` })).toBeVisible();
      await evidence(page, 'z34-assigner-writer-list-f', { clip: { x: 0, y: 0, width: 1440, height: 700 } });
    } finally {
      await context.close();
    }
  });

  test('the assigner sees it done', async ({ page }) => {
    await login(page, 'anathetis');
    await page.goto('/home/list/d/a');
    await expect(page.locator('.protocol-row', { hasText: subject })).toHaveCount(0);
    await page.goto('/home/list/f/a');
    const row = page.locator('.protocol-row', { hasText: subject });
    await expect(row).toHaveCount(1);
    await expect(row.locator('.badge', { hasText: `✔ ${inDays(0)}` })).toBeVisible();
    await expect(row.locator('.assignee-pill[data-type="d"]')).toHaveAttribute('title', 'Διεκπεραίωση: Συγγραφέας Δοκιμών');
    await evidence(page, 'z34-assigner-list-done', { clip: { x: 0, y: 0, width: 1440, height: 700 } });

    await page.goto(p.url);
    await openSection(page, 'outgoing');
    await openSection(page, 'done');
    await expect(page.locator('#f-diekp_date')).toHaveValue(inDays(0));
    await expect(page.locator('#f-out_to')).toHaveValue('Διεύθυνση Δοκιμών Z34 Αναθέτων');
    // the history is the administrator's (X02): no «Ιστορικό» for the assigner
    await expect(page.locator('[data-form-actions] [data-action="history"]')).toHaveCount(0);
    await expect(page.locator('[data-form-actions] [data-action="delete"]')).toHaveCount(0);   // only A and M delete
    await evidence(page, 'z34-assigner-done-protocol', { fullPage: true });
  });

  // Z34 bug: «Τελευταία αλλαγή» in the protocol page's title line names the one who REGISTERED the protocol
  // (protocols.user_id, ProtocolForm::render() 'creator' => User::find($protocol->user_id)) next to the time of the last
  // change (updated_at). After the writer's save it reads «Τελευταία αλλαγή: Αναθέτων Δοκιμών, <time of the writer's
  // save>»; the manual (docs/manual/user/edit-a-protocol.md) says it «shows who changed it last, and when».
  test('the protocol page names who changed it last (the writer), not who registered it', async ({ page }) => {
    await login(page, 'anathetis');
    await page.goto(p.url);
    await expect(page.locator('.form-head-changed')).toContainText('Τελευταία αλλαγή: Συγγραφέας Δοκιμών');
  });

  /** The administrator's «Ιστορικό» of this protocol (X02), from the protocol page. */
  async function history(browser, baseURL, check) {
    const { context, page } = await signedIn(browser, baseURL, 'admin');
    try {
      await page.goto(p.url);
      await Promise.all([page.waitForURL(/\/history\?protocol=/), page.locator('[data-form-actions] [data-action="history"]').click()]);
      await expect(page.locator('#history-table .history-row').first()).toBeVisible();
      await check(page);
    } finally {
      await context.close();
    }
  }

  test('the administrator\'s Ιστορικό of the protocol shows who did what', async ({ browser, baseURL }) => {
    await history(browser, baseURL, async (page) => {
      const rows = page.locator('#history-table .history-row');
      // registered and assigned by the assigner
      await expect(rows.last()).toHaveAttribute('data-action', 'created');
      await expect(rows.last()).toContainText('anathetis');
      await expect(rows.last()).toContainText(`Θέμα: ${subject}`);
      const assigned = page.locator('#history-table .history-row[data-action="created"]', { hasText: 'Ανάθεση' });
      await expect(assigned).toHaveCount(2);
      await expect(assigned.filter({ hasText: 'Χρήστης: writer' })).toContainText('anathetis');
      await expect(assigned.filter({ hasText: 'Χρήστης: reader' })).toContainText('anathetis');
      // the outgoing part and the done date by the writer
      const update = page.locator('#history-table .history-row[data-action="updated"]', { hasText: 'Απευθύνεται' });
      await expect(update).toHaveCount(1);
      await expect(update).toContainText('writer');
      await expect(update).toContainText('Απευθύνεται: — → Διεύθυνση Δοκιμών Z34 Αναθέτων');
      await expect(update).toContainText(`Ημ/νία εξερχομένου: — → ${inDays(0)}`);
      await evidence(page, 'z34-assigner-history', { fullPage: true });
    });
  });

  // Z34 bug: the history names the done date by its column, «diekp_date: — → 10/12/2026», not «Διεκπεραιώθηκε την»:
  // App\Services\Audit\AuditPresenter::field() finds no label for diekp_date (not in FIELDS, nor in
  // SearchCriteria::DATE_FIELDS, which has only protocoldate, in_date, out_date).
  test('the history names the done date in Greek', async ({ browser, baseURL }) => {
    await history(browser, baseURL, async (page) => {
      const update = page.locator('#history-table .history-row[data-action="updated"]', { hasText: 'Απευθύνεται' });
      await expect(update).toContainText(`Διεκπεραιώθηκε την: — → ${inDays(0)}`);
      await expect(update).not.toContainText('diekp_date');
    });
  });

  // Z34 bug: an assignment's entry in the history shows «Πρωτόκολλο: 182», the protocol's internal id, where a user
  // reads a protocol number: the protocol is 184/2026. AuditPresenter::named() turns user_id into a user name but
  // leaves protocol_id as the raw id.
  test('the history names an assignment\'s protocol by its number, not its internal id', async ({ browser, baseURL }) => {
    await history(browser, baseURL, async (page) => {
      const assigned = page.locator('#history-table .history-row[data-action="created"]', { hasText: 'Χρήστης: writer' });
      await expect(assigned).toContainText(`Πρωτόκολλο: ${p.num}/${p.year}`);
    });
  });

  test('cannot open Ρυθμίσεις, Χρήστες, Ιστορικό ενεργειών', async ({ page }) => {
    await login(page, 'anathetis');
    await page.goto('/home/list');
    await page.locator('#nav-user').click();
    const menu = page.locator('.user-menu');
    await expect(menu).toBeVisible();
    for (const label of ['Ρυθμίσεις', 'Χρήστες', 'Ιστορικό ενεργειών', 'Αρχεία καταγραφής', 'Αντίγραφα ασφαλείας', 'Εκκαθάριση']) {
      await expect(menu.getByRole('link', { name: label, exact: true })).toHaveCount(0);
    }
    await expect(menu.getByRole('link', { name: 'Έλεγχοι πρωτοκόλλου' })).toBeVisible();
    await evidence(page, 'z34-assigner-menu');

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
});

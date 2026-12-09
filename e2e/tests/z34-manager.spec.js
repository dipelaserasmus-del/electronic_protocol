// Z34: a protocol manager's (Υπεύθυνος Πρωτοκόλλου, S08) typical day, end to end in the running app: sign in (the
// list is the home page), register an incoming protocol with «Έλεγχοι καταχώρισης» as the installation has them (on in
// the demo: the number is given on save, the date is today's, no «Διαγραφή», but every change may be saved), assign
// it to the writer (διεκπεραίωση) and the reader (ενημέρωση) with a deadline, the missing numbers (the list's
// «Κενά στην αρίθμηση» band and «Έλεγχοι πρωτοκόλλου»); then, with the checks switched off for a moment by the
// administrator (restored in finally): choose the number and the date, fill the missing number it left from the
// checks page, delete a protocol to the trash, see the whole trash (also what the administrator deleted) and restore
// from it, never delete for good; no administration page.
// Other agents use the same database at the same time: every protocol here carries «Z34-manager-<stamp>» in its
// subject and is found by it; the one setting changed (protocolValidate) is put back at once.
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol, notice } = require('./helpers');

const stamp = `${Date.now()}${Math.floor(Math.random() * 1000)}`;
const tag = `Z34-manager-${stamp}`;
const numberIn = (text) => text.match(/Καταχωρίστηκε με αριθμό (\d+)\/(\d{4})/).slice(1);
const pad = (n) => String(n).padStart(2, '0');
const ddmmyyyy = (d) => `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
const inDays = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return ddmmyyyy(d); };
const livewire = (page) => page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');

// what the day shares between its steps (serial: one worker, in order)
const p = { subject: `${tag} εισερχόμενο προς ανάθεση` };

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

/** Read a setting on Ρυθμίσεις (as admin) without saving anything. */
async function readSetting(page, name) {
  await page.goto(`/settings?setting=${name}`);
  const field = page.locator(`#s-${name}`);
  if ((await field.getAttribute('type')) === 'checkbox') return (await field.isChecked()) ? '1' : '0';
  return field.inputValue();
}

/** A section of the protocol page may be collapsed (each user's own layout, R1i): open it. */
async function openSection(page, id) {
  const toggle = page.locator(`[data-section-toggle="${id}"]`);
  if ((await toggle.getAttribute('aria-expanded')) !== 'true') {
    const done = livewire(page);
    await toggle.click();
    await done;
  }
  await expect(page.locator(`[data-section-toggle="${id}"]`)).toHaveAttribute('aria-expanded', 'true');
}

/** A check's box on /checks is closed on load (A09): open it. */
async function openCheck(page, key) {
  const toggle = page.locator(`#check-${key} .checks-toggle`);
  if ((await toggle.getAttribute('aria-expanded')) !== 'true') await toggle.click();
  await expect(page.locator(`#check-${key}-body`)).toHaveAttribute('class', 'collapse show');
}

/** «Διαγραφή» on the protocol page, confirmed: to the trash, back on the list with the notice. */
async function deleteToTrash(page, num, year) {
  await page.locator('[data-form-actions] [data-action="delete"]').click();
  await expect(page.locator('#app-confirm')).toContainText(`Να μεταφερθεί στον κάδο το πρωτόκολλο ${num}/${year}`);
  await Promise.all([page.waitForURL(/\/home\/list/), page.locator('#app-confirm [data-confirm-yes]').click()]);
  await expect(page.locator('main > .alert')).toHaveText(`Το πρωτόκολλο ${num}/${year} μεταφέρθηκε στον κάδο.`);
}

test.describe.serial('Z34 manager: typical day', () => {
  test('reads how the installation is set (as admin, nothing saved)', async ({ page }) => {
    await login(page, 'admin');
    p.validate = await readSetting(page, 'protocolValidate');
    p.writerDate = await readSetting(page, 'allowWriterChangeDate');
    expect(['0', '1']).toContain(p.validate);
  });

  test('signs in: the list is the home page, the role is in the user menu', async ({ page }) => {
    await login(page, 'ypeuthynos');
    await expect(page).toHaveURL(/\/home\/list/);
    await expect(page.locator('#nav-user')).toContainText('Υπεύθυνος Πρωτοκόλλου');
    await expect(page.locator('.protocol-row').first()).toBeVisible();
    // the lists of the other users (as the assigner)
    await page.locator('nav.app-topbar [aria-label="Περισσότερες: Λίστα"]').click();
    const lists = page.locator('nav.app-topbar .dropdown-menu.show');
    await expect(lists.locator('.dropdown-header', { hasText: 'Όλοι οι χρήστες' })).toBeVisible();
    await page.keyboard.press('Escape');
    await evidence(page, 'z34-manager-list');
  });

  test('registers an incoming protocol with «Έλεγχοι καταχώρισης» as they are', async ({ page }) => {
    await login(page, 'ypeuthynos');
    await page.goto('/home');
    await expect(page.locator('main')).toContainText('Νέο πρωτόκολλο');
    if (p.validate === '1') {
      // the checks on: as for the administrator, the number is given on save and the year is fixed
      await expect(page.locator('input#f-protocolnum')).toHaveCount(0);
      await expect(page.getByText(/Δίνεται κατά την αποθήκευση \(επόμενος: \d+\)/)).toBeVisible();
      await expect(page.locator('#f-etos')).toBeDisabled();
    } else {
      await expect(page.locator('input#f-protocolnum')).toBeEditable();
      await expect(page.locator('#f-etos')).toBeEnabled();
    }
    // the date: with the number, or with «Ο Συγγραφέας μπορεί να αλλάξει την ημερομηνία» (writers, assigners and this role)
    const dateOpen = p.validate === '0' || p.writerDate === '1';
    await expect(page.locator('#f-protocoldate')).toHaveValue(inDays(0));
    if (dateOpen) {
      await expect(page.locator('#f-protocoldate')).toBeEditable();
    } else {
      await expect(page.locator('#f-protocoldate')).not.toBeEditable();
      await expect(page.locator('#f-protocoldate-hint')).toHaveText('Η σημερινή, όπως ορίζουν οι ρυθμίσεις.');
    }

    await fillProtocol(page, {
      thema: p.subject, fakelos: 'first',
      in_num: `Φ.7/${stamp}/Γ3`, in_date: inDays(-2), in_topos_ekdosis: 'Λάρισα',
      in_arxi_ekdosis: 'Διεύθυνση Δοκιμών Z34 Υπευθύνου',
    });
    await evidence(page, 'z34-manager-new', { fullPage: true });
    await saveProtocol(page);
    [p.num, p.year] = numberIn(await notice(page));
    p.url = page.url();
    p.id = p.url.match(/\/home\/(\d+)$/)[1];
    await expect(page).toHaveTitle(new RegExp(`Πρωτόκολλο ${p.num}/${p.year}`));
    await expect(page.locator('#f-thema')).toHaveValue(p.subject);
    await expect(page.locator('#f-in_arxi_ekdosis')).toHaveValue('Διεύθυνση Δοκιμών Z34 Υπευθύνου');
    await expect(page.locator('#f-protocoldate')).toHaveValue(inDays(0));
    // «Διαγραφή» only with the number unlocked (the checks off), as for the administrator; no «Ιστορικό» (X02: admin)
    await expect(page.locator('[data-form-actions] [data-action="delete"]')).toHaveCount(p.validate === '1' ? 0 : 1);
    await expect(page.locator('[data-form-actions] [data-action="history"]')).toHaveCount(0);
    await expect(page.locator('#form-save')).toBeEnabled();
    await evidence(page, 'z34-manager-saved', { fullPage: true });
  });

  test('assigns it to the writer (διεκπεραίωση) and the reader (ενημέρωση) with a deadline', async ({ page }) => {
    await login(page, 'ypeuthynos');
    await page.goto(p.url);
    await openSection(page, 'assign');
    await expect(page.locator('#f-handle')).toBeEnabled();
    p.deadline = inDays(5);
    await page.locator('#f-handle').selectOption({ label: 'Συγγραφέας Δοκιμών' });
    await page.locator('#f-inform').selectOption({ label: 'Αναγνώστης Δοκιμών' });
    await page.locator('#f-diekp_eos').fill(p.deadline);
    await page.locator('#f-diekp_eos').press('Tab');
    await evidence(page, 'z34-manager-assign', { fullPage: true });
    await page.locator('#form-save').click();
    await expect(page.locator('main > .alert', { hasText: 'Οι αλλαγές αποθηκεύτηκαν' })).toBeVisible();
    expect(await notice(page)).not.toMatch(/Δεν ήταν δυνατή η αποστολή/);

    await page.goto(p.url);
    await openSection(page, 'assign');
    expect(await page.locator('#f-handle option:checked').allInnerTexts()).toEqual(['Συγγραφέας Δοκιμών']);
    expect(await page.locator('#f-inform option:checked').allInnerTexts()).toEqual(['Αναγνώστης Δοκιμών']);
    await expect(page.locator('#f-diekp_eos')).toHaveValue(p.deadline);

    // «Όλοι οι χρήστες → προς Διεκπεραίωση», and the writer's own list through the user selector
    await page.goto('/home/list/d/a');
    const row = page.locator('.protocol-row', { hasText: p.subject });
    await expect(row).toHaveCount(1);
    await expect(row.locator('a.fw-bold')).toHaveText(`${p.num}/${p.year}`);
    await expect(row.locator('.assignee-pill[data-type="d"]')).toHaveAttribute('title', 'Διεκπεραίωση: Συγγραφέας Δοκιμών');
    await expect(row.locator('.badge', { hasText: `έως ${p.deadline}` })).toBeVisible();
    await evidence(page, 'z34-manager-list-all-d', { clip: { x: 0, y: 0, width: 1440, height: 700 } });
    await page.goto('/home/list/d');
    const who = page.locator('#list-who');
    const writerId = await who.locator('option', { hasText: 'Συγγραφέας Δοκιμών' }).first().getAttribute('value');
    await page.goto(`/home/list/d/${writerId}`);
    await expect(page.locator('.protocol-row', { hasText: p.subject })).toHaveCount(1);
    await page.goto('/home/list/e/a');
    await expect(page.locator('.protocol-row', { hasText: p.subject })).toHaveCount(1);
  });

  test('the missing numbers: the list\'s band and «Έλεγχοι πρωτοκόλλου»', async ({ page }) => {
    await login(page, 'ypeuthynos');
    await page.goto('/home/list');
    const band = page.locator('#numberGaps');
    await expect(band).toBeVisible();   // the demo data has missing numbers this year (A02)
    await expect(band).toContainText('Κενά στην αρίθμηση:');
    await evidence(page, 'z34-manager-gaps-band', { clip: { x: 0, y: 0, width: 1440, height: 400 } });
    await Promise.all([page.waitForURL(/\/checks/), band.getByRole('link', { name: 'Έλεγχοι' }).click()]);
    await expect(page.locator('h1')).toHaveText('Έλεγχοι πρωτοκόλλου');
    await page.locator('#checks-year').click();   // «Φέτος»
    const gaps = page.locator('#check-gaps');
    await expect(gaps).toBeVisible();
    await expect(gaps).not.toHaveAttribute('data-count', '0');
    await openCheck(page, 'gaps');
    await expect(gaps.locator('.checks-finding').first().locator('.checks-message')).toContainText(/Λείπ(ει|ουν)/);
    // «Καταχώριση με το …» only for those who may choose the number (the checks off)
    if (p.validate === '1') await expect(page.locator('.checks-action')).toHaveCount(0);
    else await expect(page.locator('.checks-action').first()).toBeVisible();
    await evidence(page, 'z34-manager-checks', { fullPage: true });
  });

  test('with the checks off: chooses number and date, fills the gap from the checks, deletes, restores from the whole trash', async ({ page, browser, baseURL }) => {
    test.setTimeout(180000);
    const admin = await signedIn(browser, baseURL, 'admin');
    const previous = await setSetting(admin.page, 'protocolValidate', 0);
    try {
      // the administrator registers and deletes one too (it must show in the manager's trash)
      await admin.page.goto('/home');
      await fillProtocol(admin.page, { thema: `${tag} του διαχειριστή, για τον κάδο`, fakelos: 'first' });
      await saveProtocol(admin.page);
      const [adminNum, adminYear] = numberIn(await notice(admin.page));
      await deleteToTrash(admin.page, adminNum, adminYear);

      await login(page, 'ypeuthynos');
      await page.goto('/home');
      const number = page.locator('input#f-protocolnum');
      await expect(number).toBeEditable();
      await expect(page.locator('#f-etos')).toBeEnabled();
      await expect(page.locator('#f-protocoldate')).toBeEditable();
      const free = Number(await number.getAttribute('placeholder'));
      const year = Number(await page.locator('#f-etos').inputValue());
      // one number left out, on purpose: the next one, dated yesterday
      const status = livewire(page);
      await number.fill(String(free + 1));
      await status;
      await expect(page.locator('#number-status')).toContainText('✔ Ελεύθερος');
      await fillProtocol(page, { thema: `${tag} μετά το κενό`, fakelos: 'first', protocoldate: inDays(-1) });
      await evidence(page, 'z34-manager-choose-number', { fullPage: true });
      await saveProtocol(page);
      await expect(page).toHaveTitle(new RegExp(`Πρωτόκολλο ${free + 1}/${year}`));
      await expect(page.locator('#f-protocoldate')).toHaveValue(inDays(-1));
      const after = page.url();

      // the gap it left: on the list (green «ΚΕΝΟ» row) and on the checks page, with «Καταχώριση με το …»
      await page.goto('/home/list');
      await expect(page.locator('.gap-row', { hasText: `${free}/${year} ΚΕΝΟ` })).toBeVisible();
      await page.goto('/checks');
      await openCheck(page, 'gaps');
      const action = page.locator('#check-gaps .checks-action', { hasText: new RegExp(`^\\s*Καταχώριση με το ${free}\\s*$`) });
      await expect(action).toBeVisible();
      await evidence(page, 'z34-manager-checks-gap', { fullPage: true });
      await Promise.all([page.waitForURL(new RegExp(`/home\\?num=${free}$`)), action.click()]);
      await expect(page.locator('#f-protocolnum')).toHaveValue(String(free));
      await fillProtocol(page, { thema: `${tag} στο κενό`, fakelos: 'first' });
      await saveProtocol(page);
      await expect(page).toHaveTitle(new RegExp(`Πρωτόκολλο ${free}/${year}`));
      await page.goto('/home/list');
      await expect(page.locator('.gap-row', { hasText: `${free}/${year} ΚΕΝΟ` })).toHaveCount(0);

      // delete the one after the gap: to the trash
      await page.goto(after);
      await expect(page.locator('[data-form-actions] [data-action="delete"]')).toBeVisible();
      await deleteToTrash(page, free + 1, year);
      await page.goto(`/protocol/${free + 1}/${year}`);
      await expect(page.locator('#protocol-in-trash')).toContainText('Στον κάδο');

      // the whole trash: its own and the administrator's; restore, never delete for good
      await page.goto('/home/list');
      await page.locator('nav.app-topbar #nav-user').click();
      await Promise.all([page.waitForURL(/\/trash/), page.locator('.user-menu-manage').getByRole('link', { name: 'Κάδος' }).click()]);
      if (!/tab=protocols/.test(page.url()) && (await page.locator('#trash-tab-protocols').getAttribute('aria-selected')) !== 'true') {
        await page.locator('#trash-tab-protocols').click();
      }
      await expect(page.locator('#trash-protocols-info')).not.toContainText('μόνο όσα καταχωρίσατε');
      const searched = livewire(page);
      await page.locator('#trash-search').fill(tag);
      await searched;
      const mine = page.locator('.trash-protocol-row', { hasText: `${tag} μετά το κενό` });
      const theirs = page.locator('.trash-protocol-row', { hasText: `${tag} του διαχειριστή` });
      await expect(mine).toHaveCount(1);
      await expect(theirs).toHaveCount(1);
      await expect(mine).toContainText(`${free + 1}/${year}`);
      await expect(mine).toContainText('Υπεύθυνος Πρωτοκόλλου Δοκιμών');
      await expect(theirs).toContainText('Διαχειριστής Δοκιμών');
      await expect(page.locator('[data-action="purge-protocol"]')).toHaveCount(0);
      await expect(page.getByRole('button', { name: 'Οριστική διαγραφή' })).toHaveCount(0);
      await evidence(page, 'z34-manager-trash', { clip: { x: 0, y: 0, width: 1440, height: 560 } });

      for (const [row, label] of [[mine, `${free + 1}/${year}`], [theirs, `${adminNum}/${adminYear}`]]) {
        await row.locator('[data-action="restore-protocol"]').click();
        await expect(page.locator('#app-confirm')).toContainText(`Επαναφορά του πρωτοκόλλου ${label}`);
        await page.locator('#app-confirm [data-confirm-yes]').click();
        await expect(page.locator('#app-toasts .toast').last()).toContainText(/\d+\/\d{4}/);
        await expect(row).toHaveCount(0);
      }
      // back in the list, under their subjects
      await page.goto(after);
      await expect(page.locator('#f-thema')).toHaveValue(`${tag} μετά το κενό`);
    } finally {
      await setSetting(admin.page, 'protocolValidate', previous);
      await admin.context.close();
    }
  });

  test('no administration: not in the menu, refused by address', async ({ page }) => {
    await login(page, 'ypeuthynos');
    await page.goto('/home/list');
    await page.locator('nav.app-topbar #nav-user').click();
    const menu = page.locator('.user-menu');
    await expect(menu).toBeVisible();
    await expect(menu.locator('.dropdown-header', { hasText: /^Διαχείριση$/ })).toHaveCount(0);
    for (const label of ['Ρυθμίσεις', 'Χρήστες', 'Αντίγραφα ασφαλείας', 'Παλαιά έτη (ΑΡΙΑΔΝΗ)', 'Αρχεία καταγραφής', 'Ιστορικό ενεργειών', 'Εκκαθάριση']) {
      await expect(menu.getByRole('link', { name: label, exact: true })).toHaveCount(0);
    }
    for (const label of ['Έλεγχοι πρωτοκόλλου', 'Κάδος', 'Φάκελοι και διατήρηση']) {
      await expect(menu.getByRole('link', { name: label, exact: true })).toBeVisible();
    }
    await evidence(page, 'z34-manager-menu');
    await page.keyboard.press('Escape');

    for (const url of ['/settings', '/users', '/backups', '/old-years', '/logs', '/history', '/arxeio', '/settings?section=stamp']) {
      const r = await page.goto(url);
      const path = url.split('?')[0];
      expect(r.status(), `${url} answers`).toBeLessThan(500);
      const refused = r.status() === 403 || !new URL(page.url()).pathname.startsWith(path);
      expect(refused, `${url} refused (status ${r.status()}, at ${page.url()})`).toBe(true);
    }
  });
});

// Z34: an administrator's (Διαχειριστής) typical day, end to end in the running app: sign in; Χρήστες: a new user
// with a role and a password, who signs in in a second browser, is deactivated (signed out at their next click and
// refused at the sign-in form) and deleted (no protocols, no assignments); Φάκελοι: a new folder, found in the
// protocol form's folder picker, then deleted; Ρυθμίσεις: every section opens, one harmless setting is saved with its
// own value; Ιστορικό ενεργειών: the entries of this day; Αρχεία καταγραφής; Έλεγχοι πρωτοκόλλου; Αντίγραφα
// ασφαλείας (the page only: no backup started, no restore); Παλαιά έτη; Λογότυπο και banner; sign out.
// Other agents use the same database at the same time: the user and the folder carry «Z34-admin-<stamp>» and are
// found by it; no setting changes value; the only wrong sign-in is the deactivated Z34 user's own (never a demo user).
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting } = require('./helpers');

const stamp = `${Date.now()}${Math.floor(Math.random() * 1000)}`;
const username = `Z34-admin-${stamp}`;
const fullName = `Χρήστης Δοκιμών Z34-admin-${stamp}`;
const password = `z34-${stamp}-secret`;
const folder = `Φ.Z34-admin-${stamp}`;
const livewire = (page) => page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');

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

/** The administrator's user menu: open it and return its «Διαχείριση» links. */
async function manageMenu(page) {
  await page.locator('nav.app-topbar #nav-user').click();
  return page.locator('.user-menu');
}

/** A row of the history table about this subject, under the filters given (user: the administrator). */
async function historyRows(page, action) {
  await page.goto('/history');
  const adminOption = await page.locator('#history-user option', { hasText: '(admin)' }).first().getAttribute('value');
  await page.locator('#history-user').selectOption(adminOption);
  await page.locator('#history-action').selectOption(action);
  const done = livewire(page);
  await page.locator('#history-apply').click();
  await done;
  await expect(page).toHaveURL(new RegExp(`action=${action}`));
  return page.locator('#history-table .history-row');
}

test.describe('Z34 admin: typical day', () => {
  test.describe.configure({ mode: 'serial' });

  test('sign in: the administration menu lists every administrator page', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page, 'admin');
    const menu = await manageMenu(page);
    for (const label of ['Ρυθμίσεις', 'Χρήστες', 'Αντίγραφα ασφαλείας', 'Παλαιά έτη (ΑΡΙΑΔΝΗ)', 'Αρχεία καταγραφής',
      'Ιστορικό ενεργειών', 'Φάκελοι και διατήρηση', 'Έλεγχοι πρωτοκόλλου', 'Κάδος']) {
      await expect(menu.getByRole('link', { name: label, exact: true })).toBeVisible();
    }
    await evidence(page, 'z34-admin-menu');
  });

  test('Χρήστες: a new user signs in, is deactivated and refused, then deleted', async ({ page, browser, baseURL }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page, 'admin');
    await page.goto('/users');
    await expect(page.locator('h1')).toHaveText('Χρήστες');
    await expect(page.locator('#roles .card')).toHaveCount(5);

    // a new writer, with a password set in the form
    await page.locator('#user-new').click();
    await expect(page.locator('#user-form')).toBeVisible();
    await page.locator('#f-name').fill(fullName);
    await page.locator('#f-username').fill(username);
    await page.locator('#f-email').fill(`z34admin${stamp}@example.org`);
    await page.locator('#f-role_id').selectOption({ label: 'Συγγραφέας' });
    await expect(page.locator('#role-help')).toContainText('Καταχωρίζει πρωτόκολλα');
    await page.locator('#f-password').fill(password);
    await page.locator('#f-password_confirmation').fill(password);
    await evidence(page, 'z34-admin-user-new');
    await page.locator('#user-save').click();
    await expect(page.locator('#app-toasts .toast', { hasText: 'προστέθηκε' })).toBeVisible();
    await expect(page.locator('#user-form')).toHaveCount(0);

    await page.locator('#user-search').fill(username);
    const row = page.locator(`.user-row[data-username="${username}"]`);
    await expect(page.locator('.user-row')).toHaveCount(1);
    await expect(row).toContainText(fullName);
    await expect(row).toContainText('Συγγραφέας');
    await expect(row).not.toContainText('ανενεργός');

    // the new user signs in, in a browser of their own, and sees a writer's menu (no administration)
    const other = await browser.newContext();
    watch(other, app(baseURL));
    const theirs = await other.newPage();
    try {
      await theirs.goto('/login');
      await theirs.fill('input[name=username]', username);
      await theirs.fill('input[name=password]', password);
      await theirs.click('button[type=submit]');
      await expect(theirs).not.toHaveURL(/\/login/);
      await expect(theirs.locator('nav.app-topbar')).toBeVisible();
      await theirs.locator('nav.app-topbar #nav-user').click();
      await expect(theirs.locator('.user-menu').getByRole('link', { name: 'Χρήστες', exact: true })).toHaveCount(0);
      await expect(theirs.locator('.user-menu').getByRole('link', { name: 'Ρυθμίσεις', exact: true })).toHaveCount(0);
      await evidence(theirs, 'z34-admin-new-user-signed-in');
      const refused = await theirs.goto('/users');
      expect(refused.status()).toBeLessThan(500);
      await expect(theirs).not.toHaveURL(/\/users/);

      // deactivated: the form says they are signed out; the list marks them
      await row.getByRole('button', { name: 'Επεξεργασία' }).click();
      await expect(page.locator('#f-username')).toHaveValue(username);
      await page.locator('#f-active').uncheck();
      await expect(page.locator('#user-form')).toContainText('αποσυνδέεται');
      await page.locator('#user-save').click();
      await expect(row).toContainText('ανενεργός');
      await expect(page.locator('#user-form')).toHaveCount(0);
      await evidence(page, 'z34-admin-user-inactive');

      // their next click signs them out; the sign-in form refuses them (the only wrong sign-in of this test)
      await theirs.goto('/home/list');
      await expect(theirs).toHaveURL(/\/login/);
      await theirs.fill('input[name=username]', username);
      await theirs.fill('input[name=password]', password);
      await theirs.click('button[type=submit]');
      await expect(theirs).toHaveURL(/\/login/);
      // the same answer as a wrong password: the form does not tell that the account exists
      await expect(theirs.locator('.invalid-feedback').first()).toHaveText('Τα στοιχεία αυτά δεν ταιριάζουν με τα δικά μας.');
      await evidence(theirs, 'z34-admin-inactive-refused');
    } finally {
      await other.close();
    }

    // no protocols, no assignments: it may be deleted (asked first)
    const remove = row.getByRole('button', { name: 'Διαγραφή' });
    await expect(remove).toBeEnabled();
    await remove.click();
    await expect(page.locator('#app-confirm')).toContainText(fullName);
    await page.locator('#app-confirm [data-confirm-yes]').click();
    await expect(page.locator('#app-toasts .toast', { hasText: 'διαγράφηκε' })).toBeVisible();
    await expect(row).toHaveCount(0);
    await expect(page.locator('#users-table')).toContainText('Κανένας χρήστης δεν ταιριάζει');
  });

  test('Φάκελοι: a new folder is offered in the protocol form, then deleted', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page, 'admin');
    await page.goto('/keep');
    await expect(page.locator('h1')).toHaveText('Φάκελοι και διατήρηση');
    await page.locator('#folder-new').click();
    await page.locator('#f-fakelos').fill(folder);
    await page.locator('#f-keep').fill('3');
    await page.locator('#f-describe').fill(`Φάκελος δοκιμής Z34 διαχειριστή ${stamp}`);
    await evidence(page, 'z34-admin-folder-new');
    await page.locator('#folder-save').click();
    await expect(page.locator('#app-toasts .toast', { hasText: 'προστέθηκε' })).toBeVisible();
    await page.locator('#folder-search').fill(folder);
    const row = page.locator(`.folder-row[data-code="${folder}"]`);
    await expect(row).toContainText('3 έτη');
    await expect(row).toContainText(`Φάκελος δοκιμής Z34 διαχειριστή ${stamp}`);

    // the protocol form's folder picker finds it by its code and by a word of its description (nothing is saved)
    await page.goto('/home');
    const picker = page.locator('#f-fakelos');
    await picker.click();
    await picker.fill(folder);
    const option = page.locator('#folder-list li[role=option]', { hasText: folder });
    await expect(option).toHaveCount(1);
    await expect(option).toContainText(`Φάκελος δοκιμής Z34 διαχειριστή ${stamp}`);
    await evidence(page, 'z34-admin-folder-in-picker');
    await picker.fill(`διαχειριστή ${stamp}`);
    await expect(page.locator('#folder-list li[role=option]', { hasText: folder })).toHaveCount(1);
    await picker.press('Escape');

    // unused: it may be deleted (asked first)
    await page.goto('/keep');
    await page.locator('#folder-search').fill(folder);
    const remove = row.getByRole('button', { name: 'Διαγραφή' });
    await expect(remove).toBeEnabled();
    await remove.click();
    await expect(page.locator('#app-confirm')).toContainText(folder);
    await page.locator('#app-confirm [data-confirm-yes]').click();
    await expect(page.locator('#app-toasts .toast', { hasText: 'διαγράφηκε' })).toBeVisible();
    await expect(row).toHaveCount(0);

    // gone from the picker too
    await page.goto('/home');
    await page.locator('#f-fakelos').click();
    await page.locator('#f-fakelos').fill(folder);
    await expect(page.locator('#folder-list li[role=option]', { hasText: folder })).toHaveCount(0);
  });

  test('Ρυθμίσεις: every section opens; one setting saved with its own value', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await login(page, 'admin');
    await page.goto('/settings');
    await expect(page.locator('h1')).toHaveText('Ρυθμίσεις');
    const items = page.locator('.settings-nav .settings-nav-item');
    const sections = await items.evaluateAll((as) => as.map((a) => [a.dataset.section, a.textContent.trim()]));
    expect(sections.length).toBeGreaterThanOrEqual(16);
    for (const [id, title] of sections) {
      const wasCurrent = (await page.locator(`.settings-nav-item[data-section="${id}"]`).getAttribute('aria-current')) === 'page';
      await page.locator(`.settings-nav-item[data-section="${id}"]`).click();
      // the section shown first (Υπηρεσία/Οργανισμός) is not written into the address until another one was chosen
      if (!wasCurrent) await expect(page).toHaveURL(new RegExp(`section=${id}(&|$)`));
      await expect(page.locator(`.settings-nav-item[data-section="${id}"]`)).toHaveAttribute('aria-current', 'page');
      await expect(page.locator('h2').first()).toHaveText(title);
      if (['branding', 'stamp', 'suggestions', 'senders'].includes(id)) continue;   // sections with a page of their own
      await expect(page.locator('#settings-save')).toBeVisible();
      await expect(page.locator(`#set-${id}`)).toBeVisible();
    }
    // the inbox account's section (the mail server's folders) has answered by now: no error notice for the section
    await expect(page.locator('#settings-errors')).toHaveCount(0);

    // a harmless one: the rows of the list, saved with the value it has
    await page.goto('/settings?setting=showRowsInPage');
    const rows = await page.locator('#s-showRowsInPage').inputValue();
    const previous = await setSetting(page, 'showRowsInPage', rows);
    expect(previous).toBe(rows);
    await expect(page.locator('#settings-errors')).toHaveCount(0);
    await expect(page.locator('#s-showRowsInPage')).toHaveValue(rows);
    await evidence(page, 'z34-admin-settings-saved');
  });

  test('Ιστορικό ενεργειών: the user and the folder of this day', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page, 'admin');

    let rows = await historyRows(page, 'created');
    await expect(rows.filter({ hasText: username }).first()).toBeVisible();
    await expect(rows.filter({ hasText: folder }).first()).toBeVisible();
    await evidence(page, 'z34-admin-history-created', { clip: { x: 0, y: 0, width: 1440, height: 800 } });

    rows = await historyRows(page, 'deleted');
    await expect(rows.filter({ hasText: username }).first()).toBeVisible();
    await expect(rows.filter({ hasText: folder }).first()).toBeVisible();

    rows = await historyRows(page, 'updated');
    const deactivated = rows.filter({ hasText: username }).first();
    await expect(deactivated).toBeVisible();
    await expect(deactivated.locator('.history-changes')).not.toBeEmpty();
    await evidence(page, 'z34-admin-history-updated', { clip: { x: 0, y: 0, width: 1440, height: 800 } });

    // the new user's own sign-in, and the refused one after the deactivation
    await page.goto('/history?action=login');
    await expect(page.locator('#history-table .history-row', { hasText: username }).first()).toBeVisible();
    await page.goto('/history?action=login_failed');
    await expect(page.locator('#history-table .history-row', { hasText: username }).first()).toBeVisible();
  });

  test('Αρχεία καταγραφής, Έλεγχοι, Αντίγραφα ασφαλείας, Παλαιά έτη, Λογότυπο και banner; sign out', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page, 'admin');

    // Αρχεία καταγραφής: from the menu
    let menu = await manageMenu(page);
    await menu.getByRole('link', { name: 'Αρχεία καταγραφής', exact: true }).click();
    await expect(page).toHaveURL(/\/logs/);
    await expect(page.locator('h1')).toHaveText('Αρχεία καταγραφής');
    await expect(page.locator('#log-summary')).toContainText('καταγραφές στις');
    await evidence(page, 'z34-admin-logs', { clip: { x: 0, y: 0, width: 1440, height: 760 } });

    // Έλεγχοι πρωτοκόλλου: the administrator sees the gaps check too
    menu = await manageMenu(page);
    await menu.getByRole('link', { name: 'Έλεγχοι πρωτοκόλλου', exact: true }).click();
    await expect(page).toHaveURL(/\/checks/);
    await expect(page.locator('h1')).toHaveText('Έλεγχοι πρωτοκόλλου');
    await expect(page.locator('#checks-summary')).toBeVisible();
    await expect(page.locator('#check-gaps')).toBeVisible();
    await evidence(page, 'z34-admin-checks', { clip: { x: 0, y: 0, width: 1440, height: 800 } });

    // Αντίγραφα ασφαλείας: the page only (no backup started, no restore)
    menu = await manageMenu(page);
    await menu.getByRole('link', { name: 'Αντίγραφα ασφαλείας', exact: true }).click();
    await expect(page).toHaveURL(/\/backups/);
    await expect(page.locator('h1')).toHaveText('Αντίγραφα ασφαλείας');
    await expect(page.locator('#full-env')).toContainText('Το αρχείο .env δεν περιλαμβάνεται');
    await expect(page.locator('#full-run')).toBeVisible();
    await expect(page.locator('#daily-reference-only')).toBeVisible();
    await evidence(page, 'z34-admin-backups', { clip: { x: 0, y: 0, width: 1440, height: 900 } });

    // Παλαιά έτη (ΑΡΙΑΔΝΗ)
    menu = await manageMenu(page);
    await menu.getByRole('link', { name: 'Παλαιά έτη (ΑΡΙΑΔΝΗ)', exact: true }).click();
    await expect(page).toHaveURL(/\/old-years/);
    await expect(page.locator('h1')).toHaveText('Παλαιά έτη (ΑΡΙΑΔΝΗ)');
    await expect(page.locator('#archive-folder')).toBeVisible();
    await evidence(page, 'z34-admin-old-years', { clip: { x: 0, y: 0, width: 1440, height: 900 } });

    // Λογότυπο και banner (a section of Ρυθμίσεις): what pictures are needed; nothing uploaded
    await page.goto('/settings?section=branding');
    await expect(page.locator('#branding-logo-needs')).toContainText('512 × 512');
    await expect(page.locator('#branding-banner-needs')).toContainText('2000 × 400');
    await expect(page.locator('#branding-logo-state')).toBeVisible();
    await evidence(page, 'z34-admin-branding', { clip: { x: 0, y: 0, width: 1440, height: 900 } });

    // sign out: back at the sign-in form, and the pages need a sign-in again
    await page.locator('nav.app-topbar #nav-user').click();
    await Promise.all([page.waitForURL((u) => !/\/settings/.test(u.pathname)), page.locator('.user-menu').getByRole('button', { name: 'Έξοδος' }).click()]);
    await expect(page.locator('input[name=username]')).toBeVisible();
    await page.goto('/users');
    await expect(page).toHaveURL(/\/login/);
    await evidence(page, 'z34-admin-signed-out');
  });
});

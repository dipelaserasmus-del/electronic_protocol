// R6a: the users page (administrators): add a user, the role's description, deactivate (the user can no longer log
// in), and the rules that keep at least one active administrator.
const { test, expect } = require('@playwright/test');
const { login, evidence } = require('./helpers');

test('add, deactivate and refused delete on the users page (R6a)', async ({ page, browser }) => {
  const username = `r6a${Date.now()}`;
  await login(page, 'admin');
  await page.goto('/users');
  await expect(page.locator('#roles .card')).toHaveCount(5);   // S08: the fifth role, Υπεύθυνος Πρωτοκόλλου

  await page.locator('#user-new').click();
  await page.locator('#f-name').fill('Δοκιμαστική Χρήστρια R6a');
  await page.locator('#f-username').fill(username);
  await page.locator('#f-email').fill(`${username}@example.org`);
  await page.locator('#f-role_id').selectOption({ label: 'Συγγραφέας' });
  await expect(page.locator('#role-help')).toContainText('Καταχωρίζει πρωτόκολλα');
  await page.locator('#f-password').fill('r6a-secret');
  await page.locator('#f-password_confirmation').fill('r6a-secret');
  await evidence(page, 'r6a-new-user');
  await page.locator('#user-save').click();
  await expect(page.locator('#app-toasts .toast')).toContainText('προστέθηκε');
  await expect(page.locator('#user-form')).toHaveCount(0);

  // the new user logs in
  const other = await browser.newContext();
  const theirs = await other.newPage();
  await theirs.goto('/login');
  await theirs.fill('input[name=username]', username);
  await theirs.fill('input[name=password]', 'r6a-secret');
  await theirs.click('button[type=submit]');
  await expect(theirs).not.toHaveURL(/\/login/);

  // deactivate: they are logged out at their next click, and cannot log in again
  await page.locator('#user-search').fill(username);
  const row = page.locator(`.user-row[data-username="${username}"]`);
  await expect(page.locator('.user-row')).toHaveCount(1);
  await row.getByRole('button', { name: 'Επεξεργασία' }).click();
  await page.locator('#f-active').uncheck();
  await expect(page.locator('#user-form')).toContainText('αποσυνδέεται');
  await page.locator('#user-save').click();
  await expect(row).toContainText('ανενεργός');
  await evidence(page, 'r6a-users-list');

  await theirs.goto('/home/list');
  await expect(theirs).toHaveURL(/\/login/);
  await theirs.fill('input[name=username]', username);
  await theirs.fill('input[name=password]', 'r6a-secret');
  await theirs.click('button[type=submit]');
  await expect(theirs).toHaveURL(/\/login/);
  await other.close();
});

test('an administrator cannot deactivate or delete their own account (R6a)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/users');
  await page.locator('#user-search').fill('admin');
  const me = page.locator('.user-row[data-username="admin"]');
  await expect(me).toContainText('εσείς');
  await expect(me.getByRole('button', { name: 'Διαγραφή' })).toBeDisabled();
  await me.getByRole('button', { name: 'Επεξεργασία' }).click();
  await page.locator('#f-active').uncheck();
  await page.locator('#user-save').click();
  await expect(page.locator('#user-form .invalid-feedback')).toContainText('δικό σας λογαριασμό');
  await evidence(page, 'r6a-own-account');
});

test('the users page is for administrators only (R6a)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/users');
  await expect(page).not.toHaveURL(/\/users/);
});

// R6aa (owner, 2026-12-11): «Επεξεργασία» on a row far down the list goes back to the top, where its form opens
test('editing a user from far down the list scrolls up to the form (R6aa)', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 500 });
  await login(page, 'admin');
  await page.goto('/users');
  const last = page.locator('.user-row').last();
  await last.evaluate((el) => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
  await last.getByRole('button', { name: 'Επεξεργασία' }).click();
  await expect(page.locator('#user-form')).toBeInViewport();
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
  await evidence(page, 'r6aa-user-form-in-view');
  await page.locator('#user-form').getByRole('button', { name: /Άκυρο|Ακύρωση/ }).click();
});

// S09: Τελευταία κίνηση is kept with the account, so it is still there after the user signs out
test('the last activity stays after signing out, and unused accounts can be found (S09)', async ({ page, browser }) => {
  const other = await browser.newContext();
  const theirs = await other.newPage();
  await login(theirs, 'reader');
  await other.request.get('/home/list');
  await other.close();

  await login(page, 'admin');
  await page.goto('/users');
  const seen = page.locator('.user-row[data-username="reader"] .user-seen');
  await expect(seen).toHaveText(/^\s*\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\s*$/);
  await evidence(page, 's09-last-activity');
  await page.locator('#user-state').selectOption('idle');
  await expect(page.locator('.user-row[data-username="reader"]')).toHaveCount(0);
  await expect(page.locator('.user-row[data-username="admin"]')).toHaveCount(0);
});

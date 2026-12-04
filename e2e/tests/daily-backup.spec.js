// R6p (owner, 2026-12-03): the daily backup. Ρυθμίσεις → «Αντίγραφα ασφαλείας» (on/off, time, folder, keeping
// days, e-mail); the page Διαχείριση → «Αντίγραφα ασφαλείας» (was «Backup») with a row per backup and its figures,
// «Αντίγραφο τώρα», download, delete; the e-mail to the administrators (read back from the dev stack's Mailpit).
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol, setSetting } = require('./helpers');

function mailpit(baseURL) {
  if (process.env.MAILPIT_URL) return process.env.MAILPIT_URL;
  const url = new URL(baseURL);
  url.port = '8025';
  return url.origin;
}

test('daily backup: settings section, a backup now with the day\'s protocol and its e-mail (R6p)', async ({ page, baseURL, request }) => {
  const stamp = Date.now();
  const subject = `R6p ημερήσιο ${stamp}`;
  await login(page, 'admin');

  // the menu's new name
  await page.goto('/home/list');
  await page.locator('#nav-user').click();
  await expect(page.locator('.user-menu-manage').getByRole('link', { name: 'Αντίγραφα ασφαλείας' })).toBeVisible();
  await expect(page.locator('.user-menu-manage').getByRole('link', { name: 'Backup', exact: true })).toHaveCount(0);

  // the settings section: a Windows path is refused at once, with the reason
  await page.goto('/settings?section=backups');
  await expect(page.locator('h2, h1').filter({ hasText: 'Αντίγραφα ασφαλείας' }).first()).toBeVisible();
  for (const key of ['dailyBackup', 'dailyBackupTime', 'dailyBackupDir', 'dailyBackupKeepDays', 'dailyBackupNotify']) {
    await expect(page.locator(`#s-${key}`)).toBeVisible();
  }
  await expect(page.locator('#s-dailyBackupDatabase')).toHaveCount(0);   // R6q: the full backup holds the database
  await expect(page.locator('#s-dailyBackupTime')).toHaveValue('20:00');
  await page.locator('#s-dailyBackupDir').fill('D:\\Backups');
  await page.locator('#settings-save').click();
  await expect(page.locator('.invalid-feedback, .text-danger').filter({ hasText: 'όχι των Windows' }).first()).toBeVisible();
  await page.locator('#s-dailyBackupDir').fill('');
  await evidence(page, 'r6p-settings', { fullPage: true });

  // turned on (the first backup is the next 20:00, never one at once), then off again at the end
  const previous = await setSetting(page, 'dailyBackup', '1');
  try {
    // a protocol of today, with an attachment
    await page.goto('/home');
    await fillProtocol(page, { fakelos: 'first', thema: subject });
    await page.setInputFiles('#f-uploads', { name: 'r6p-έγγραφο.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 R6p\n') });
    await expect(page.locator('#attachments')).toContainText('r6p-έγγραφο.pdf');
    await saveProtocol(page);

    await page.goto('/backups');
    await expect(page.locator('h1')).toHaveText('Αντίγραφα ασφαλείας');
    await expect(page.locator('#daily-state')).toContainText('Ενεργό: κάθε μέρα στις 20:00');
    await page.locator('#daily-run').click();
    const toast = page.locator('#app-toasts .toast', { hasText: 'Δημιουργήθηκε το ημερήσιο αντίγραφο' });
    await expect(toast).toBeVisible({ timeout: 60000 });
    const name = (await toast.innerText()).match(/(imerisio-\d{4}-\d{2}-\d{2}_\d{4}(-\d+)?\.zip)/)[1];
    const rowId = await page.locator('.daily-row', { hasText: name }).getAttribute('data-id');
    const row = page.locator(`.daily-row[data-id="${rowId}"]`);   // after a delete the row stays, without the name
    await expect(row).toContainText('Ολοκληρώθηκε');
    await expect(row).toContainText('χειροκίνητο');
    // owner, 2026-12-04: «N / N / N» explained by a tooltip
    await row.locator('.daily-protocols').hover();
    await expect(page.locator('.tooltip')).toContainText(/\d+ νέα, \d+ με αλλαγές, \d+ διαγραμμένα/);
    await evidence(page, 'r6r-protocols-tooltip');
    await page.mouse.move(0, 0);
    await evidence(page, 'r6p-backups-page', { fullPage: true });

    // the zip: the CSV and the attachment are in it (zip keeps the names readable in its directory)
    const [download] = await Promise.all([page.waitForEvent('download'), row.getByRole('link', { name: 'Λήψη' }).click()]);
    expect(download.suggestedFilename()).toBe(name);
    const bytes = require('fs').readFileSync(await download.path());
    expect(bytes.subarray(0, 2).toString()).toBe('PK');
    expect(bytes.includes(Buffer.from('protokolla-'))).toBe(true);
    expect(bytes.includes(Buffer.from('r6p-έγγραφο.pdf'))).toBe(true);
    // only by its row's number, never a path
    expect((await page.request.get('/downloadDailyBackup/env')).status()).toBe(404);
    expect((await page.request.get('/downloadDailyBackup/999999999')).status()).toBe(404);

    // the administrators' e-mail
    const box = mailpit(baseURL);
    let id;
    await expect.poll(async () => {
      const found = await (await request.get(`${box}/api/v1/search?query=${encodeURIComponent('subject:"Αντίγραφο ασφαλείας"')}`)).json();
      id = (found.messages || []).find((m) => new Date(m.Created).getTime() >= stamp - 5000)?.ID;
      return id;
    }, { timeout: 15000 }).toBeTruthy();
    const mail = await page.context().newPage();
    await mail.setViewportSize({ width: 900, height: 700 });
    await mail.goto(`${box}/view/${id}.html`);
    await expect(mail.locator('body')).toContainText('Το ημερήσιο αντίγραφο ασφαλείας ολοκληρώθηκε');
    await expect(mail.locator('body')).toContainText(name);
    await evidence(mail, 'r6p-email', { fullPage: true });
    await mail.close();

    await row.getByRole('button', { name: 'Διαγραφή' }).click();
    await page.locator('#app-confirm [data-confirm-yes]').click();
    await expect(row).toContainText('διαγράφηκε');
    await expect(row.getByRole('link', { name: 'Λήψη' })).toHaveCount(0);
  } finally {
    await setSetting(page, 'dailyBackup', previous);
  }
});

// owner, 2026-12-03: each administrator turns the daily backup's e-mails off for themselves, under ⚙ of the page (on by default)
test('daily backup: an administrator turns the e-mails off for themselves (R6p)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/backups');
  await page.locator('#page-prefs').click();
  const on = page.locator('[data-preference="backupMail"][data-value="on"]');
  const off = page.locator('[data-preference="backupMail"][data-value="off"]');
  await expect(on).toHaveAttribute('aria-pressed', 'true');
  try {
    const saved = page.waitForResponse((r) => r.url().endsWith('/preferences') && r.request().method() === 'POST');
    await off.click();
    expect((await saved).status()).toBe(200);
    await expect(off).toHaveAttribute('aria-pressed', 'true');
    await evidence(page, 'r6p-mail-preference');
    await page.reload();
    await page.locator('#page-prefs').click();
    await expect(off).toHaveAttribute('aria-pressed', 'true');
  } finally {
    const back = page.waitForResponse((r) => r.url().endsWith('/preferences') && r.request().method() === 'POST');
    await on.click();
    await back;
  }
  await expect(on).toHaveAttribute('aria-pressed', 'true');
});

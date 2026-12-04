// B10/R6c: the backups page. R6q (owner, 2026-12-04): the database-only copies are replaced by the full backup: asked
// for on the page, made by the scheduler container within a minute (the page follows it), the database of it
// downloaded, checked, deleted; .env not in it, said on the page.
const { test, expect } = require('@playwright/test');
const zlib = require('zlib');
const fs = require('fs');
const { login, evidence, setSetting } = require('./helpers');

test('full backup: asked for on the page, made by the scheduler, downloaded, checked and deleted (R6q)', async ({ page }) => {
  test.setTimeout(300000);   // the scheduler checks once a minute
  await login(page, 'admin');
  await page.goto('/backups');
  await expect(page.locator('#full-env')).toContainText('Το αρχείο .env δεν περιλαμβάνεται');
  await expect(page.locator('#backup-create')).toHaveCount(0);   // the database-only copies are gone

  const before = await page.locator('.full-row').count();
  await page.locator('#full-run').click();
  await expect(page.locator('#app-toasts .toast', { hasText: 'Το πλήρες αντίγραφο ξεκινά' })).toBeVisible();
  const row = page.locator('.full-row').first();
  await expect(page.locator('.full-row')).toHaveCount(before + 1);
  await expect(row).toContainText(/Σε αναμονή|Σε εξέλιξη/);
  await expect(page.locator('#full-run')).toBeDisabled();
  // the page refreshes itself (wire:poll) until the scheduler has made it
  await expect(row).toHaveAttribute('data-status', 'ok', { timeout: 240000 });
  await expect(row).toContainText('Ολοκληρώθηκε');
  await expect(row).toContainText('χειροκίνητο');
  await expect(page.locator('#backup-space')).toContainText('Χώρος των αντιγράφων');   // R6r: the summary
  await evidence(page, 'r6q-backups-page', { fullPage: true });

  const [download] = await Promise.all([page.waitForEvent('download'), row.getByRole('link', { name: 'Λήψη βάσης' }).click()]);
  expect(download.suggestedFilename()).toMatch(/^plires-\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?-vasi\.sql\.gz$/);
  const sql = zlib.gunzipSync(fs.readFileSync(await download.path())).toString('utf8');
  expect(sql).toContain('CREATE TABLE `protocols`');
  expect(sql).toMatch(/-- Dump completed/);
  // only by the row's number; the old links are gone
  expect((await page.request.get('/downloadFullBackup/env')).status()).toBe(404);
  expect((await page.request.get('/downloadBackup/x_back_1.sql.gz')).status()).toBe(404);

  await row.getByRole('button', { name: 'Έλεγχος' }).click();
  await expect(row).toContainText('εντάξει', { timeout: 240000 });
  await evidence(page, 'r6q-checked');

  await row.getByRole('button', { name: 'Διαγραφή' }).click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(page.locator('.full-row')).toHaveCount(before);
});

// R6r (owner, 2026-12-04): scheduled full backups at 21:00 with tiers, the year archive; the report on the page
test('scheduled full backups: the settings, the report of the tiers and the space (R6r)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/settings?section=backups');
  for (const key of ['fullBackup', 'fullBackupTime', 'fullKeepDaily', 'fullKeepWeekly', 'fullKeepMonthly', 'fullKeepYearly', 'yearArchive']) {
    await expect(page.locator(`#s-${key}`)).toBeVisible();
  }
  await expect(page.locator('#s-fullBackupTime')).toHaveValue('21:00');
  await evidence(page, 'r6r-settings', { fullPage: true });

  const previous = await setSetting(page, 'fullBackup', '1');
  try {
    await page.goto('/backups');
    await expect(page.locator('#full-schedule')).toContainText('κάθε μέρα στις 21:00');
    const report = page.locator('#tier-report');
    for (const tier of ['daily', 'weekly', 'monthly', 'yearly']) {
      await expect(report.locator(`tr[data-tier="${tier}"] .tier-cell`).first()).toBeVisible();
    }
    // just turned on: nothing missing yet, the next one waits for its time
    await expect(report.locator('.tier-cell[data-state="missing"]')).toHaveCount(0);
    await expect(page.locator('#backup-space')).toContainText('σύνολο');
    await evidence(page, 'r6r-report', { fullPage: true });
  } finally {
    await setSetting(page, 'fullBackup', previous);
  }
});

// B10/R6c: the backups page. R6q (owner, 2026-12-04): the database-only copies are replaced by the full backup: asked
// for on the page, made by the scheduler container within a minute (the page follows it), the database of it
// downloaded, checked, deleted; .env not in it, said on the page.
const { test, expect } = require('@playwright/test');
const zlib = require('zlib');
const fs = require('fs');
const { login, evidence } = require('./helpers');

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
  await expect(page.locator('#full-space')).toBeVisible();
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

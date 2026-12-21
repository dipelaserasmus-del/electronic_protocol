// Z57 (owner, 2026-12-18): a backup whose files were deleted by hand (outside the application) is shown on /backups as
// «δεν βρέθηκε στον δίσκο», without «Λήψη» or a tier, and the page's «Διαγραφή» forgets it. The files are deleted in the
// app container (docker exec), as someone would on the server's disk.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const { login, evidence } = require('./helpers');

const APP = process.env.E2E_APP_CONTAINER || 'ep-dev-app';
// as root, as someone on the server would (and tinker keeps its history in the user's home, which www-data cannot write)
const php = (code) => execFileSync('docker', ['exec', APP, 'php', 'artisan', 'tinker', '--execute', code], { encoding: 'utf8', timeout: 120000 });

/** the page asks the disk again after a few seconds (BackupPresence::TTL): reload until the row says so */
async function until(page, row, state) {
  await expect(async () => {
    await page.goto('/backups');
    await expect(row).toHaveAttribute('data-absent', state, { timeout: 1000 });
  }).toPass({ timeout: 60000, intervals: [3000] });
}

test('a daily backup whose zip was deleted by hand: «δεν βρέθηκε στον δίσκο», then forgotten with «Διαγραφή» (Z57)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/backups');
  await page.locator('#daily-run').click();
  await expect(page.locator('#app-toasts .toast', { hasText: 'Δημιουργήθηκε το ημερήσιο αντίγραφο' })).toBeVisible({ timeout: 60000 });
  const id = await page.locator('.daily-row').first().getAttribute('data-id');
  const row = page.locator(`.daily-row[data-id="${id}"]`);
  await expect(row.getByRole('link', { name: 'Λήψη' })).toBeVisible();

  php(`unlink(App\\Models\\DailyBackup::find(${id})->archivePath());`);
  await until(page, row, 'missing');
  await expect(row).toContainText('δεν βρέθηκε στον δίσκο');
  await expect(row.getByRole('link', { name: 'Λήψη' })).toHaveCount(0);
  await row.scrollIntoViewIfNeeded();
  await evidence(page, 'z57-daily-not-found', { clip: await row.boundingBox() });

  await row.getByRole('button', { name: 'Διαγραφή' }).click();
  await expect(page.locator('#app-confirm')).toContainText('δεν βρέθηκε στον δίσκο');
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(row).toContainText('διαγράφηκε');   // the row stays, as the day's record
  await expect(row).not.toHaveAttribute('data-absent', /./);
});

test('a full backup whose folder was deleted by hand: no ✓ of a tier, no space, the banner; «Διαγραφή» forgets it (Z57) @scheduler-a', async ({ page }) => {
  test.setTimeout(360000);   // the scheduler makes it within a minute or two
  await login(page, 'admin');
  await page.goto('/backups');
  await page.locator('#full-run').click();
  await expect(page.locator('#app-toasts .toast', { hasText: 'Το πλήρες αντίγραφο ξεκινά' })).toBeVisible();
  const id = await page.locator('.full-row').first().getAttribute('data-id');
  const row = page.locator(`.full-row[data-id="${id}"]`);
  await expect(row).toHaveAttribute('data-status', 'ok', { timeout: 240000 });
  await expect(row.getByRole('link', { name: 'Λήψη βάσης' })).toBeVisible();
  const space = (await page.locator('#backup-space').innerText()).trim();

  php(`Illuminate\\Support\\Facades\\File::deleteDirectory(App\\Models\\FullBackup::find(${id})->folder());`);
  await until(page, row, 'missing');
  await expect(row).toContainText('δεν βρέθηκε στον δίσκο');
  await expect(row.locator('.full-tier')).toHaveCount(0);
  for (const name of ['Λήψη βάσης', 'Έλεγχος', 'Επαναφορά', 'Εξαγωγή σε φακέλους']) {
    await expect(row.getByRole('button', { name }).or(row.getByRole('link', { name }))).toHaveCount(0);
  }
  await expect(page.locator('#backup-space')).not.toHaveText(space);   // its database no longer counted
  await expect(page.locator('#daily-backup-alert')).toBeVisible();   // a banner (this one, or one before it in order)
  await row.scrollIntoViewIfNeeded();
  await evidence(page, 'z57-full-not-found', { clip: await row.boundingBox() });

  await row.getByRole('button', { name: 'Διαγραφή' }).click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(page.locator('#app-toasts .toast', { hasText: 'Διαγράφηκε το πλήρες αντίγραφο' })).toBeVisible();
  await expect(row).toHaveCount(0);
});

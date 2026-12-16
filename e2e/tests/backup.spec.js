// B10/R6c: the backups page. R6q (owner, 2026-12-04): the database-only copies are replaced by the full backup: asked
// for on the page, made by the scheduler container within a minute (the page follows it), the database of it
// downloaded, checked, deleted; .env not in it, said on the page.
const { test, expect } = require('@playwright/test');
const zlib = require('zlib');
const fs = require('fs');
const { login, evidence, setSetting } = require('./helpers');

// R6w (owner, 2026-12-04): the full backups' three notes side by side; the daily backups for reading and printing only
test('backups page: the notes side by side, the daily backups for reference only (R6w)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/backups');
  const boxes = await Promise.all(['#full-about', '#full-working-hours', '#full-env'].map((id) => page.locator(id).boundingBox()));
  expect(Math.abs(boxes[0].y - boxes[1].y)).toBeLessThan(2);
  expect(Math.abs(boxes[1].y - boxes[2].y)).toBeLessThan(2);
  expect(boxes[0].x).toBeLessThan(boxes[1].x);
  expect(boxes[1].x).toBeLessThan(boxes[2].x);
  expect(Math.abs(boxes[0].height - boxes[2].height)).toBeLessThan(2);   // the same height
  await expect(page.locator('#daily-reference-only')).toContainText('Προσοχή! Μόνο για αναφορά και εκτύπωση. Δεν χρησιμοποιούνται για επαναφορά συστήματος.');
  await expect(page.getByRole('heading', { name: 'Έντυπα ημερήσια αντίγραφα' })).toBeVisible();
  await evidence(page, 'r6w-notes', { fullPage: false });
  // a narrow screen: one under the other
  await page.setViewportSize({ width: 600, height: 900 });
  const narrow = await Promise.all(['#full-about', '#full-working-hours'].map((id) => page.locator(id).boundingBox()));
  expect(narrow[1].y).toBeGreaterThan(narrow[0].y + narrow[0].height - 1);
});

test('full backup: asked for on the page, made by the scheduler, downloaded, checked and deleted (R6q) @scheduler-a', async ({ page }) => {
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
  expect(download.suggestedFilename()).toMatch(/^full-\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?-database\.sql\.gz$/);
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

// R7d (owner, 2026-12-07): the backup settings in parts under a line; the daily part with the page's warning
test('backup settings: the daily, the full and the shared settings apart, the daily ones for reference only (R7d)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/settings?section=backups');
  await expect(page.getByRole('heading', { name: 'Έντυπα ημερήσια αντίγραφα' })).toBeVisible();
  await expect(page.locator('#part-daily-notice')).toContainText('Προσοχή! Μόνο για αναφορά και εκτύπωση. Δεν χρησιμοποιούνται για επαναφορά συστήματος.');
  await expect(page.getByRole('heading', { name: 'Πλήρη αντίγραφα' })).toBeVisible();
  await expect(page.locator('.settings-part-rule')).toHaveCount(4);   // Z26: a fourth part, Ωράριο λειτουργίας; P21: a fifth, Ελεύθερος χώρος
  // each part above the next: the daily settings, then the full ones, then the folder and the e-mails
  const y = async (sel) => (await page.locator(sel).boundingBox()).y;
  expect(await y('#s-dailyBackupKeepDays')).toBeLessThan(await y('#part-full'));
  expect(await y('#s-restoreTestTime')).toBeLessThan(await y('#part-common'));
  expect(await y('#part-common')).toBeLessThan(await y('#s-dailyBackupDir'));
  expect(await y('#s-dailyBackupNotify')).toBeLessThan(await y('#part-hours'));
  expect(await y('#part-hours')).toBeLessThan(await y('#s-workDays'));
  expect(await y('#s-workEnd')).toBeLessThan(await y('#part-space'));
  expect(await y('#part-space')).toBeLessThan(await y('#s-diskWarnPercent'));
  await evidence(page, 'r7d-settings', { fullPage: true });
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

// R6t (owner, 2026-12-04): «it stayed in this status for an hour … we need a way to cancel an ongoing backup». A backup
// waiting (or being made) is cancelled from its row; the page says who cancelled it.
test('a full backup is cancelled from its row (R6t)', async ({ page }) => {
  test.setTimeout(180000);
  await login(page, 'admin');
  await page.goto('/backups');
  await expect(page.locator('#scheduler-down')).toHaveCount(0);   // the dev stack's scheduler runs
  // not right before the scheduler's minute, so the backup is still waiting when «Ακύρωση» is clicked
  const s = new Date().getSeconds();
  if (s > 40 || s < 10) await page.waitForTimeout(((70 - s) % 60) * 1000);

  const before = await page.locator('.full-row').count();
  await page.locator('#full-run').click();
  await expect(page.locator('.full-row')).toHaveCount(before + 1);
  const row = page.locator('.full-row').first();
  await expect(row).toContainText('ξεκινά μέσα σε ένα λεπτό');
  await evidence(page, 'r6t-waiting', { clip: await page.locator('#full-table').boundingBox() });

  await row.getByRole('button', { name: 'Ακύρωση' }).click();
  await expect(page.locator('#app-confirm')).toContainText('Να ακυρωθεί το πλήρες αντίγραφο;');
  await page.locator('#app-confirm [data-confirm-yes]').click();
  // waiting: cancelled at once; if the scheduler started it meanwhile, it stops at its next step
  await expect(page.locator('#app-toasts .toast', { hasText: /Ακυρώθηκε|Ζητήθηκε ακύρωση/ })).toBeVisible();
  await expect(row).toHaveAttribute('data-status', 'cancelled', { timeout: 120000 });
  await expect(row).toContainText('Ακυρώθηκε');
  await expect(row.locator('.full-cancelled-by')).toHaveText('από Διαχειριστής Δοκιμών');
  await expect(page.locator('#full-run')).toBeEnabled();   // a new one can be asked for
  await expect(page.locator('.modal-backdrop')).toHaveCount(0);   // the confirmation has faded out
  await evidence(page, 'r6t-cancelled', { clip: await page.locator('#full-table').boundingBox() });

  await row.getByRole('button', { name: 'Διαγραφή' }).click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(page.locator('.full-row')).toHaveCount(before);
});

// R6t: with the scheduler stopped (`docker stop ep-dev-scheduler`, then a few minutes), the page says so and a backup
// asked for says it does not start. Skipped while the scheduler runs (CI): PHPUnit covers it (CancelFullBackupTest).
test('the page says when the scheduler is not running (R6t)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/backups');
  test.skip((await page.locator('#scheduler-down').count()) === 0, 'the scheduler is running');
  await expect(page.locator('#scheduler-down')).toContainText('Η υπηρεσία «scheduler» δεν λειτουργεί');
  await page.locator('#full-run').click();
  const row = page.locator('.full-row').first();
  await expect(row.locator('.full-waiting')).toHaveText('δεν ξεκινά: η υπηρεσία «scheduler» δεν λειτουργεί');
  await evidence(page, 'r6t-scheduler-down', { fullPage: true });
  await row.getByRole('button', { name: 'Ακύρωση' }).click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(row).toHaveAttribute('data-status', 'cancelled');
  await row.getByRole('button', { name: 'Διαγραφή' }).click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
});

// R6s (owner, 2026-12-04): restore a full backup from the page: confirmed with the password and the backup's date,
// done by the scheduler with the application closed, everyone signs in again, the restore listed as done
test('full backup restore: confirmed on the page, done by the scheduler (R6s) @scheduler-b', async ({ page }) => {
  test.setTimeout(600000);
  // signs in with short time limits: while the application is closed (503) it fails at once instead of waiting
  const signIn = async () => {
    await page.context().clearCookies();
    const r = await page.goto('/login', { timeout: 15000 });
    if (!r || r.status() !== 200) throw new Error('closed');
    await page.fill('input[name=username]', 'admin', { timeout: 5000 });
    await page.fill('input[name=password]', 'password', { timeout: 5000 });
    await Promise.all([page.waitForURL(/\/home/, { timeout: 15000 }), page.click('button[type=submit]', { timeout: 5000 })]);
  };
  await login(page, 'admin');
  await page.goto('/backups');
  try {
    // a full backup made now, so the restore takes back no change of the tests before
    const before = await page.locator('.full-row').count();
    await page.locator('#full-run').click();
    await expect(page.locator('.full-row')).toHaveCount(before + 1);
    await expect(page.locator('.full-row').first()).toHaveAttribute('data-status', 'ok', { timeout: 240000 });
    const row = page.locator('.full-row').first();
    await row.locator('.full-restore').click();
    const card = page.locator('#restore-confirm');
    await expect(card).toContainText('χάνεται από την εφαρμογή');
    const date = (await card.locator('label[for="restore-date"] strong').innerText()).trim();
    await page.locator('#restore-password').fill('wrong');
    await page.locator('#restore-date').fill(date);
    await page.locator('#restore-go').click();
    await expect(card.locator('.invalid-feedback')).toContainText('Λάθος κωδικός');
    await evidence(page, 'r6s-confirm');
    await page.locator('#restore-password').fill('password');
    await page.locator('#restore-go').click();
    await expect(page.locator('#app-toasts .toast', { hasText: 'Η επαναφορά ξεκινά' })).toBeVisible();
    await expect(page.locator('.restore-row').first()).toHaveAttribute('data-status', 'queued');
    await page.reload();   // the banner is in the layout: it changes on the next page
    await expect(page.locator('#daily-backup-alert')).toContainText('Ζητήθηκε επαναφορά');
    await evidence(page, 'r6s-queued');

    // the scheduler takes it within a minute, closes the application, restores, opens it and ends the sessions:
    // sign in again (fresh) until the restore is listed as done; the moment it is closed may be too short to see
    await expect(async () => {
      await signIn();
      await page.goto('/backups', { timeout: 15000 });
      await expect(page.locator('.restore-row').first()).toHaveAttribute('data-status', 'ok', { timeout: 2000 });
    }).toPass({ timeout: 300000, intervals: [5000] });
    await expect(page.locator('#daily-backup-alert')).toContainText('Έγινε επαναφορά');
    await expect(page.locator('.full-row').filter({ hasText: 'πριν από επαναφορά' }).first()).toHaveAttribute('data-status', 'ok');
    await evidence(page, 'r6s-done', { fullPage: true });
  } finally {
    // the banner shows on every page until «Το είδα»: closed, so the tests after this one see their own alerts only
    await expect(async () => {
      await signIn();
      const seen = page.locator('#daily-backup-alert button', { hasText: 'Το είδα' });
      if (await seen.count()) await seen.click({ timeout: 5000 });
    }).toPass({ timeout: 120000, intervals: [5000] }).catch(() => {});
  }
});

// R6v (owner, 2026-12-04): a test restore asked for on the page, made by the scheduler; the application does not change
test('test restore: asked for on the page, done by the scheduler in a scratch database (R6v) @scheduler-b', async ({ page }) => {
  test.setTimeout(420000);   // a full backup first, then the test: the scheduler checks once a minute
  await login(page, 'admin');
  await page.goto('/backups');
  await expect(page.locator('#test-schedule')).toContainText('χωριστή βάση δοκιμής');
  // a full backup to test (the newest good one is tested)
  const before = await page.locator('.full-row').count();
  await page.locator('#full-run').click();
  await expect(page.locator('.full-row')).toHaveCount(before + 1);
  await expect(page.locator('.full-row').first()).toHaveAttribute('data-status', 'ok', { timeout: 240000 });

  const tests = await page.locator('.test-row').count();
  await page.locator('#test-run').click();
  await expect(page.locator('#app-toasts .toast', { hasText: 'Η δοκιμαστική επαναφορά ξεκινά' })).toBeVisible();
  await expect(page.locator('.test-row')).toHaveCount(tests + 1);
  const row = page.locator('.test-row').first();
  await expect(row).toHaveAttribute('data-status', 'ok', { timeout: 240000 });
  await expect(row).toContainText('Εντάξει');
  await expect(row.locator('.test-figures')).toContainText('πρωτόκολλα');
  await expect(row).toContainText(/full-\d{4}-\d{2}-\d{2}_\d{6}/);
  for (const toast of await page.locator('#app-toasts .toast').all()) await toast.click();
  await row.scrollIntoViewIfNeeded();
  await evidence(page, 'r6v-test-restore', { fullPage: false });
  // the setting, with the next date once on
  await page.goto('/settings?section=backups');
  await expect(page.locator('body')).toContainText('Μηνιαία δοκιμαστική επαναφορά');
});

// R6u (owner, 2026-12-04): optional encryption of the full backups; the key in .env (the dev stack makes one: dev.sh),
// its fingerprint on the settings and on the page, a lock on the encrypted row, the database still downloaded readable
test('encrypted full backups: turned on in the settings, the fingerprint, the lock, a readable download (R6u) @scheduler-a', async ({ page }) => {
  test.setTimeout(300000);   // the scheduler checks once a minute
  await login(page, 'admin');
  await page.goto('/settings?setting=fullBackupEncrypt');
  await expect(page.locator('body')).toContainText('Κρυπτογράφηση των πλήρων αντιγράφων');
  await expect(page.locator('body')).toContainText('Χωρίς το κλειδί τους δεν διαβάζονται από κανέναν');
  const fingerprint = (await page.locator('body').innerText()).match(/αποτύπωμα ([0-9A-F]{4}(?:-[0-9A-F]{4}){3})/)?.[1];
  expect(fingerprint, 'the dev stack has a key (dev.sh up)').toBeTruthy();
  await page.locator('#s-fullBackupEncrypt').scrollIntoViewIfNeeded();
  await evidence(page, 'r6u-setting');

  const previous = await setSetting(page, 'fullBackupEncrypt', '1');
  try {
    await page.goto('/backups');
    await expect(page.locator('#full-encryption')).toContainText(fingerprint);
    const before = await page.locator('.full-row').count();
    await page.locator('#full-run').click();
    await expect(page.locator('.full-row')).toHaveCount(before + 1);
    const row = page.locator('.full-row').first();
    await expect(row).toHaveAttribute('data-status', 'ok', { timeout: 240000 });
    await expect(row.locator('.full-encrypted')).toContainText('κρυπτογραφημένο');
    await expect(row.locator('.full-encrypted')).toHaveAttribute('title', `Κλειδί ${fingerprint}`);
    for (const toast of await page.locator('#app-toasts .toast').all()) await toast.click();
    await evidence(page, 'r6u-backups-page', { fullPage: true });

    const [download] = await Promise.all([page.waitForEvent('download'), row.getByRole('link', { name: 'Λήψη βάσης' }).click()]);
    expect(download.suggestedFilename()).toMatch(/-database\.sql\.gz$/);
    expect(zlib.gunzipSync(fs.readFileSync(await download.path())).toString('utf8')).toMatch(/-- Dump completed/);

    await row.getByRole('button', { name: 'Έλεγχος' }).click();
    await expect(row).toContainText('εντάξει', { timeout: 240000 });
    await row.getByRole('button', { name: 'Διαγραφή' }).click();
    await page.locator('#app-confirm [data-confirm-yes]').click();
    await expect(page.locator('.full-row')).toHaveCount(before);
  } finally {
    await setSetting(page, 'fullBackupEncrypt', previous);
  }
});

// P06 (owner, 2026-12-08): «Εξαγωγή σε φακέλους» on a backup's row: the scheduler writes it out as ordinary folders
// (database.sql.gz, files/ under the real names) into <backups folder>/exports/<name>; listed, then deleted
test('a full backup written out as normal folders from the page (P06) @scheduler-b', async ({ page }) => {
  test.setTimeout(600000);   // the scheduler checks once a minute: the backup, then the export
  await login(page, 'admin');
  await page.goto('/backups');
  const before = await page.locator('.full-row').count();
  await page.locator('#full-run').click();
  await expect(page.locator('.full-row')).toHaveCount(before + 1);
  const row = page.locator('.full-row').first();
  await expect(row).toHaveAttribute('data-status', 'ok', { timeout: 240000 });
  for (const toast of await page.locator('#app-toasts .toast').all()) await toast.click();

  const exportsBefore = await page.locator('.export-row').count();
  await row.getByRole('button', { name: 'Εξαγωγή σε φακέλους' }).click();
  await expect(page.locator('#app-confirm')).toContainText('ως κανονικοί φάκελοι στο');
  await expect(page.locator('#app-confirm')).toContainText(/\/exports\/full-\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?; Θα χρειαστούν περίπου/);
  await expect(page.locator('#app-confirm')).toHaveCSS('opacity', '1');   // the dialog faded in, not only the backdrop
  await evidence(page, 'p06-export-confirm');
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(page.locator('#app-toasts .toast', { hasText: 'Η εξαγωγή σε φακέλους ξεκινά μέσα σε ένα λεπτό' })).toBeVisible();
  await expect(page.locator('.export-row')).toHaveCount(exportsBefore + 1);
  const exported = page.locator('.export-row').first();
  await expect(exported).toContainText(/Σε αναμονή|Σε εξέλιξη/);
  await expect(row.getByRole('button', { name: 'Εξαγωγή σε φακέλους' })).toHaveCount(0);   // one at a time
  await expect(page.locator('#exports-note')).toContainText('README.txt');

  // the page refreshes itself (wire:poll) until the scheduler has written it
  await expect(exported).toHaveAttribute('data-status', 'ok', { timeout: 240000 });
  await expect(exported).toContainText('Ολοκληρώθηκε');
  await expect(exported.locator('.export-folder')).toContainText(/\/exports\/full-/);
  for (const toast of await page.locator('#app-toasts .toast').all()) await toast.click();
  await evidence(page, 'p06-export-done', { clip: await page.locator('#exports-table').boundingBox() });
  await evidence(page, 'p06-backups-page', { fullPage: true });

  // a second export of the same backup waits until the first is deleted
  await row.getByRole('button', { name: 'Εξαγωγή σε φακέλους' }).click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(page.locator('#app-toasts .toast', { hasText: 'υπάρχει ήδη' })).toBeVisible();

  await exported.getByRole('button', { name: 'Διαγραφή' }).click();
  await expect(page.locator('#app-confirm')).toContainText('Να διαγραφεί ο φάκελος της εξαγωγής; Το πλήρες αντίγραφο μένει.');
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(page.locator('#app-toasts .toast', { hasText: 'Διαγράφηκε η εξαγωγή.' })).toBeVisible();
  await expect(page.locator('.export-row')).toHaveCount(exportsBefore);
  await expect(page.locator('.full-row')).toHaveCount(before + 1);   // the full backup stays

  await row.getByRole('button', { name: 'Διαγραφή' }).click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(page.locator('.full-row')).toHaveCount(before);
});

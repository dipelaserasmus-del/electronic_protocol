// Z25: new code before `migrate` (the owner's logs of 7–8 December: an error every minute for 17 hours). With a
// migration not yet run, the scheduler container holds back its database jobs, writes one warning an hour to the log,
// and the backups page says the jobs wait for the database instead of «ξεκινά μέσα σε ένα λεπτό». The spec drops a
// do-nothing migration into database/migrations (the repository is mounted: the scheduler sees it on its next minute),
// and always removes it again.
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { login, evidence } = require('./helpers');

const PENDING = path.join(__dirname, '..', '..', 'database', 'migrations', '2099_12_31_235959_e2e_z25_pending.php');

// Z30: the warning is written once an hour (SchemaGate::warnOncePerHour, a mark in the file cache). The stack's own start
// (its first minute before `migrate`) can have written it already: then this test's pause writes none, and after midnight
// the log page opens on a day without it (CI, 2026-12-10 00:07). Remove the mark, as an hour gone by would, so the
// warning checked below is the one this test causes. The key and the path as Laravel's FileStore makes them.
function clearHourlyWarningMark() {
  const root = path.join(__dirname, '..', '..');
  const envFile = ['.env.development', '.env.development.example'].map((f) => path.join(root, f)).find((f) => fs.existsSync(f));
  const env = Object.fromEntries((envFile ? fs.readFileSync(envFile, 'utf8') : '').split('\n')
    .map((l) => l.match(/^(DB_HOST|DB_DATABASE)=(.*)$/)).filter(Boolean).map((m) => [m[1], m[2].trim()]));
  const key = `scheduler:schema-gate-warned:${env.DB_HOST ?? 'db'}/${env.DB_DATABASE ?? 'laravel'}`;
  const hash = require('crypto').createHash('sha1').update(key).digest('hex');
  fs.rmSync(path.join(root, 'storage', 'framework', 'cache', 'data', hash.slice(0, 2), hash.slice(2, 4), hash), { force: true });
}

test('the scheduler waits for migrate: the backups page and the log say so (Z25) @scheduler-a', async ({ page }) => {
  test.setTimeout(600000);   // the scheduler beats once a minute, up to three times here
  await login(page, 'admin');
  // the dev stack's scheduler runs, its jobs not held back (a notice left from before a migrate goes on its next minute)
  await expect(async () => {
    await page.goto('/backups');
    await expect(page.locator('#scheduler-paused')).toHaveCount(0, { timeout: 2000 });
  }).toPass({ timeout: 150000, intervals: [10000] });
  await expect(page.locator('#scheduler-down')).toHaveCount(0);

  clearHourlyWarningMark();
  fs.writeFileSync(PENDING, "<?php\n\n// Z25 e2e: a migration not yet run, removed by the spec\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void {}\n};\n");
  fs.chmodSync(PENDING, 0o644);
  try {
    // the page polls while paused; reload until the next heartbeat has seen the gate closed
    await expect(async () => {
      await page.goto('/backups');
      await expect(page.locator('#scheduler-paused')).toBeVisible({ timeout: 2000 });
    }).toPass({ timeout: 150000, intervals: [10000] });
    await expect(page.locator('#scheduler-paused')).toContainText('Οι προγραμματισμένες εργασίες έχουν σταματήσει προσωρινά');
    await expect(page.locator('#scheduler-paused')).toContainText('η εφαρμογή ενημερώθηκε, αλλά η βάση δεδομένων όχι ακόμη');
    await expect(page.locator('#scheduler-down')).toHaveCount(0);
    await evidence(page, 'z25-backups-paused', { clip: { x: 0, y: 0, width: 1440, height: 520 } });

    // the log: one warning (an hour) instead of an error a minute
    await page.goto('/logs');
    await page.locator('#log-search').fill('Scheduled jobs skipped');
    await expect(page.locator('.log-entry:not(:has(mark))')).toHaveCount(0);   // the search applied
    await expect(page.locator('.log-entry[data-level="warning"]').first()).toBeVisible();
    await expect(page.locator('.log-entry[data-level="error"]')).toHaveCount(0);   // a warning, not an error a minute
    await expect(page.locator('.log-entry .log-message').first()).toContainText('migrations pending');
    await evidence(page, 'z25-log-warning', { clip: { x: 0, y: 0, width: 1440, height: 560 } });
  } finally {
    fs.rmSync(PENDING, { force: true });
  }

  // migrated (here: the file gone): the next heartbeat clears the notice, the jobs run again
  await expect(async () => {
    await page.goto('/backups');
    await expect(page.locator('#scheduler-paused')).toHaveCount(0, { timeout: 2000 });
  }).toPass({ timeout: 150000, intervals: [10000] });
});

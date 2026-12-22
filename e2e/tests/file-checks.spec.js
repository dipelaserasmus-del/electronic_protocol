// A15 (owner, 2026-12-22): an attachment whose file was deleted from the server's disk is found by the day's check: the
// administrators' banner, and «Έλεγχοι» with the protocol, the file and what to do. The file is taken away and put back in
// the app container, as someone would on the server's disk.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const { login, evidence } = require('./helpers');

const APP = process.env.E2E_APP_CONTAINER || 'ep-dev-app';
const artisan = (...args) => execFileSync('docker', ['exec', APP, 'php', 'artisan', ...args], { encoding: 'utf8', timeout: 120000 });

test('a file gone from the disk: the banner, the row on «Έλεγχοι», and gone again when it is put back (A15)', async ({ page }) => {
  const pick = "App\\Models\\Attachment::whereNotNull('sha256')->whereNotNull('protocol_id')->where('savedPath', 'like', 'arxeio/%')->orderBy('id')->get()"
    + '->first(fn ($a) => $a->protocol && $a->storedFilePath())';
  const file = JSON.parse(artisan('tinker', '--execute', `$a = ${pick}; echo json_encode(['id' => $a->id, 'name' => $a->name, 'protocol' => $a->protocol_id]);`).trim().split('\n').pop());
  const move = (from, to) => artisan('tinker', '--execute',
    `$p = Storage::path(App\\Models\\Attachment::find(${file.id})->savedPath); rename($p.'${from}', $p.'${to}');`);
  await login(page, 'admin');
  move('', '.a15');
  try {
    artisan('attachments:check-files', '--now');
    await page.goto('/home/list');
    const banner = page.locator('#daily-backup-alert', { hasText: 'στον δίσκο του διακομιστή' });
    await expect(banner).toBeVisible();
    await evidence(page, 'a15-banner');
    await banner.getByRole('link', { name: 'Έλεγχοι' }).click();
    const row = page.locator('#check-files li', { hasText: file.name }).filter({ hasText: 'Λείπει το αρχείο' }).first();
    await expect(row).toBeVisible();
    await expect(row.locator('.checks-ref')).toHaveAttribute('href', new RegExp(`/home/${file.protocol}$`));
    await page.locator('#check-files').scrollIntoViewIfNeeded();
    await evidence(page, 'a15-checks');
    await page.setViewportSize({ width: 390, height: 844 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.locator('#check-files').scrollIntoViewIfNeeded();
    await evidence(page, 'a15-checks-phone');
  } finally {
    move('.a15', '');
    artisan('attachments:check-files', '--now');
  }
  await page.goto('/checks');
  await expect(page.locator('#check-files li', { hasText: file.name })).toHaveCount(0);
});

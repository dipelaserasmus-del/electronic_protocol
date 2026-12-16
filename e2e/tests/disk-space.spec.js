// P21 (owner, 2026-12-16): the drives' real free space on «Αντίγραφα ασφαλείας». The server's cron writes it
// (./ops.sh disk-report → storage/conf/host-disks.json); here the test writes that file itself, as the server would, and
// puts back whatever was there.
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { login, evidence } = require('./helpers');

const REPORT = path.join(__dirname, '..', '..', 'storage', 'conf', 'host-disks.json');
const GB = 1024 ** 3;

function write(drives) {
  fs.mkdirSync(path.dirname(REPORT), { recursive: true });
  fs.writeFileSync(REPORT, JSON.stringify({
    format: 1, measured_at: new Date().toISOString().replace(/\.\d+Z$/, 'Z'), host: 'wsl',
    drives: drives.map(([name, size, free, holds]) => ({ name, mount: `/mnt/${name[0].toLowerCase()}`, size: size * GB, free: free * GB, holds })),
  }));
}

test('free space: the drives on the backups page, a red banner for a full drive, the limits in Ρυθμίσεις (P21)', async ({ page }) => {
  const before = fs.existsSync(REPORT) ? fs.readFileSync(REPORT) : null;
  try {
    await login(page, 'admin');

    // a drive with the attachments almost full (8 %): red, on every page, with the way to the backups page
    write([['C:', 477, 396, ['database']], ['D:', 1900, 1700, ['offsite']], ['E:', 1000, 80, ['files', 'archive']]]);
    await page.goto('/home/list');
    const banner = page.locator('#daily-backup-alert');
    await expect(banner).toHaveClass(/alert-danger/);
    await expect(banner).toContainText('Ο δίσκος E: έχει ελεύθερο μόνο το 8,0 % (80 GB).');
    await expect(banner.getByRole('button', { name: 'Το είδα' })).toHaveCount(0);   // it goes when the space is there
    await evidence(page, 'p21-banner');
    await banner.getByRole('link', { name: 'Αντίγραφα ασφαλείας' }).click();

    const card = page.locator('#disk-space');
    await expect(card).toContainText('Ελεύθερος χώρος των δίσκων');
    await expect(card.locator('#disk-measured')).toContainText('μέτρηση');
    const rows = card.locator('#disk-table tbody tr');
    await expect(rows).toHaveCount(3);
    await expect(rows.nth(0)).toContainText('C:');
    await expect(rows.nth(0)).toContainText('η βάση δεδομένων');
    await expect(rows.nth(0)).toContainText('396 GB από 477 GB');
    await expect(rows.nth(1)).toContainText('ο φάκελος αντιγράφων');
    await expect(rows.nth(2)).toContainText('τα συνημμένα, το αρχείο παλαιών ετών');
    await expect(rows.nth(2).locator('.disk-level')).toHaveText('Ο δίσκος E: έχει ελεύθερο μόνο το 8,0 % (80 GB).');
    await expect(rows.nth(2).locator('.progress-bar')).toHaveClass(/bg-danger/);
    await expect(rows.nth(0).locator('.progress-bar')).toHaveClass(/bg-success/);
    // the forecast needs a week of figures, and is always an estimate
    await expect(rows.nth(0).locator('.disk-forecast')).toContainText('Δεν υπάρχουν ακόμη αρκετά στοιχεία');
    await expect(card.locator('#disk-estimate-note')).toContainText('μην βασίζεστε μόνο σε αυτήν');
    await card.scrollIntoViewIfNeeded();
    await evidence(page, 'p21-backups-card');

    // room enough everywhere: no banner about the drives
    write([['C:', 477, 396, ['database']], ['D:', 1900, 1700, ['offsite']], ['E:', 1000, 800, ['files', 'archive']]]);
    await page.reload();
    await expect(page.locator('#daily-backup-alert', { hasText: 'Ο δίσκος' })).toHaveCount(0);
    await expect(page.locator('#disk-table .progress-bar.bg-danger')).toHaveCount(0);

    // the limits, in Ρυθμίσεις → Αντίγραφα ασφαλείας → Ελεύθερος χώρος
    await page.locator('#disk-space').getByRole('link', { name: 'Όρια' }).click();
    await expect(page.locator('#s-diskWarnPercent')).toBeVisible();
    await expect(page.locator('#s-diskDangerPercent')).toBeVisible();
    await page.locator('#part-space').evaluate((el) => window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY - 90));
    await evidence(page, 'p21-settings');

    // no report at all: the page says how the system operator turns it on
    fs.rmSync(REPORT, { force: true });
    await page.goto('/backups');
    await expect(page.locator('#disk-missing')).toContainText('./ops.sh disk-report --install');
  } finally {
    if (before !== null) fs.writeFileSync(REPORT, before); else fs.rmSync(REPORT, { force: true });
  }
});

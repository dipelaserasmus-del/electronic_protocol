// A13 (owner, 2026-12-03): one period for every check: «Έλεγχος κενών αριθμών και ασυνεχειών για το τελευταίο
// διάστημα», a number and its unit (ημέρες / εβδομάδες / μήνες), beside each other in Ρυθμίσεις → Αρίθμηση και έλεγχοι.
// The page «Έλεγχοι» opens with it, its quick button says it, and the list's band counts the findings of that period.
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting } = require('./helpers');

test('the checks\' period: number and unit in Ρυθμίσεις, the page opens with it (A13)', async ({ page }) => {
  await login(page, 'admin');
  const before = { amount: await setSetting(page, 'gapCheckMonths', '2'), unit: await setSetting(page, 'gapCheckUnit', 'weeks') };
  try {
    await page.goto('/settings?section=numbering');
    const box = page.locator('#box-numbering');
    const group = box.locator('.setting-with-unit');
    await expect(group.locator('#s-gapCheckMonths')).toHaveValue('2');
    await expect(group.locator('#s-gapCheckUnit')).toHaveValue('weeks');
    await expect(group.locator('#s-gapCheckUnit option')).toHaveText(['ημέρες', 'εβδομάδες', 'μήνες']);
    await expect(box.locator('label[for=s-gapCheckMonths]')).toHaveText('Έλεγχος κενών αριθμών και ασυνεχειών για το τελευταίο διάστημα');
    await evidence(page, 'a13-settings', { clip: await box.evaluate((el) => {
      const r = el.getBoundingClientRect();
      return { x: Math.max(0, r.x - 8), y: Math.max(0, r.y + window.scrollY - 8), width: r.width + 16, height: r.height + 16 };
    }) });

    // over the unit's limit: refused, in Greek
    await page.locator('#s-gapCheckMonths').fill('105');
    await page.locator('#settings-save').click();
    await expect(page.locator('[data-setting=gapCheckMonths] .invalid-feedback')).toHaveText('Έως 104 εβδομάδες.');

    await page.goto('/checks');
    const today = new Date();
    const from = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 13);
    const ddmmyyyy = (d) => [d.getDate(), d.getMonth() + 1].map((n) => String(n).padStart(2, '0')).join('/') + '/' + d.getFullYear();
    await expect(page.locator('#checks-from')).toHaveValue(ddmmyyyy(from));
    await expect(page.locator('#checks-days')).toHaveText('2 εβδομάδες');
    await evidence(page, 'a13-checks', { clip: { x: 0, y: 0, width: 1440, height: 330 } });

    // the list's band, when there is one, names the period
    await page.goto('/home/list');
    const band = page.locator('#checks-count, #checks-notice');
    if (await band.count()) {
      await expect(band.first()).toContainText('τις τελευταίες 2 εβδομάδες');
      await evidence(page, 'a13-list', { clip: { x: 0, y: 0, width: 1440, height: 260 } });
    }
  } finally {
    await setSetting(page, 'gapCheckUnit', before.unit || 'months');
    await setSetting(page, 'gapCheckMonths', before.amount);
  }
});

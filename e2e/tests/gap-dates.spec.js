// A14 (owner, 2026-12-18): a missing number shows its date when certain: the protocols just before and just after it
// have the same date (on «Έλεγχοι» in the date column, in the list on the «ΚΕΝΟ» row).
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol } = require('./helpers');

function today() {
  const d = new Date();
  return `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}`;
}

test('a missing number between two protocols of the same day shows that day (A14)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin');
  const previousValidate = await setSetting(page, 'protocolValidate', 0);
  try {
    // two protocols of today with one number left out between them
    await page.goto('/home');
    const free = Number(await page.locator('#f-protocolnum').getAttribute('placeholder'));
    const year = new Date().getFullYear();
    await fillProtocol(page, { thema: `A14 πριν από το κενό ${Date.now()}`, fakelos: 'first' });
    await saveProtocol(page);
    await page.goto('/home');
    await page.locator('#f-protocolnum').fill(String(free + 2));
    await fillProtocol(page, { thema: `A14 μετά το κενό ${Date.now()}`, fakelos: 'first' });
    await saveProtocol(page);
    const missing = free + 1;

    // «Έλεγχοι»: the date column of the gap's row
    await page.goto('/checks');
    const row = page.locator(`tr.checks-row[data-gap="${missing}/${year}"]`);
    await expect(row.locator('td.gap-date')).toHaveText(today());
    await expect(row.locator('td.gap-date span')).toHaveAttribute('title', /ίδια ημερομηνία/);
    await row.scrollIntoViewIfNeeded();
    await evidence(page, 'a14-checks-date');

    // the list: the «ΚΕΝΟ» row says the day too
    await page.goto('/home/list');
    const gap = page.locator('.gap-row', { hasText: `${missing}/${year} ΚΕΝΟ` });
    await expect(gap.locator('.gap-date')).toHaveText(`· ${today()}`);
    await evidence(page, 'a14-list-date', { clip: { x: 0, y: 0, width: 1440, height: 560 } });

    // fill the gap again, so the other tests see the list as before
    await gap.locator('a.gap-create').click();
    await expect(page.locator('#f-protocolnum')).toHaveValue(String(missing));
    await fillProtocol(page, { thema: `A14 στο κενό ${Date.now()}`, fakelos: 'first' });
    await saveProtocol(page);
  } finally {
    await setSetting(page, 'protocolValidate', previousValidate);
  }
});

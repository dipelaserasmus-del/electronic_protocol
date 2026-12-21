// R2za (owner, 2026-12-18): the numbers of «Κενά στην αρίθμηση» are links: a click goes to the number's green «ΚΕΝΟ» row,
// as «Μετάβαση σε» does; a missing number typed into «Μετάβαση σε» goes there too (no «nearest» message).
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol } = require('./helpers');

async function settled(page) {
  await page.waitForFunction(() => new Promise(r => { const y = scrollY; setTimeout(() => r(scrollY === y), 150); }));
}

test('a missing number in the gaps notice goes to its ΚΕΝΟ row (R2za)', async ({ page }) => {
  await login(page, 'admin');
  const previousValidate = await setSetting(page, 'protocolValidate', 0);
  try {
    // leave one number out: save with the next free number + 1
    await page.goto('/home');
    const free = Number(await page.locator('#f-protocolnum').getAttribute('placeholder'));
    const year = new Date().getFullYear();
    await page.locator('#f-protocolnum').fill(String(free + 1));
    await fillProtocol(page, { thema: `R2za μετά το κενό ${Date.now()}`, fakelos: 'first' });
    await saveProtocol(page);

    // from another page: the click in the notice goes to the gap's page, its row in view and framed
    await page.goto('/home/list?page=3');
    const jump = page.locator(`#numberGaps [data-gap-jump="${year}-${free}"]`);
    await expect(jump).toBeVisible();
    await expect(jump).toHaveText(String(free));
    await jump.click();
    await expect(page.locator('#pager-top .page-item.active')).toHaveText('1');
    const row = page.locator(`tr.gap-row[data-gap="${year}-${free}"]`);
    await expect(row).toHaveClass(/goto-flash/);
    await expect(row).toBeInViewport();
    await expect(row.locator('a.gap-create')).toBeFocused();
    await expect(page.locator('#app-toasts .toast')).toHaveCount(0);   // no «nearest» message
    await settled(page);
    await evidence(page, 'r2za-notice-click', { clip: { x: 0, y: 0, width: 1440, height: 640 } });

    // typed into «Μετάβαση σε», from another page: the same row (the change of filter to «Όλα» is in ListGotoTest:
    // a filtered list may have a single page, and then no pager and no «Μετάβαση σε», as in CI's demo database)
    await page.goto('/home/list?page=2');
    const box = page.locator('#pager-top .list-goto');
    await page.evaluate(() => localStorage.removeItem('protocolList.gotoMode'));
    await page.reload();
    await box.locator('#list-goto-number').fill(String(free));
    await box.locator('#list-goto-number').press('Enter');
    await expect(row).toHaveClass(/goto-flash/);
    await expect(row).toBeInViewport();
    await expect(page.locator('#pager-top .page-item.active')).toHaveText('1');
    await expect(page.locator('#app-toasts .toast')).toHaveCount(0);   // no «nearest» message
    await settled(page);
    await evidence(page, 'r2za-typed');

    // fill the gap again, so the other tests see the list as before
    await row.locator('a.gap-create').click();
    await expect(page.locator('#f-protocolnum')).toHaveValue(String(free));
    await fillProtocol(page, { thema: `R2za στο κενό ${Date.now()}`, fakelos: 'first' });
    await saveProtocol(page);
  } finally {
    await setSetting(page, 'protocolValidate', previousValidate);
  }
});

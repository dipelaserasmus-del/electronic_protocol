// X05 (owner, 2026-12-22): a protocol number typed without its year is the current year's, everywhere it can be typed.
const { test, expect } = require('@playwright/test');
const { login, evidence } = require('./helpers');

test('a number alone is this year\'s protocol: history, search box, bin (X05)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/home/list');
  const label = (await page.locator('.protocol-row').first().innerText()).match(/(\d+)\/(\d{4})/);
  const [number, year] = [label[1], label[2]];

  await page.goto('/history');
  await page.locator('#history-protocol').fill(number);
  await page.locator('#history-protocol').press('Enter');
  await expect(page.locator('#history-protocol')).toHaveValue(`${number}/${year}`);   // the year it searched
  await expect(page.locator('#history-protocol')).not.toHaveClass(/is-invalid/);
  await expect(page.locator('#history-protocol-link')).toContainText(`${number}/${year}`);
  await evidence(page, 'x05-history');

  await page.locator('#app-search-q').fill(number);
  const first = page.locator('#app-search [role=option], #app-search-list a').first();
  await expect(first).toContainText(`${number}/${year}`);
  await evidence(page, 'x05-search-box');
  await page.goto(`/search?q=${number}`);
  await expect(page.locator('main')).toContainText(`${number}/${year}`);

  await page.goto('/find');
  await page.locator('#s-num').fill(`${number}/2020`);
  await page.locator('#s-num').press('Enter');
  await expect(page.locator('#s-num')).toHaveValue(number);
  await expect(page.locator('#s-year')).toHaveValue('2020');
});

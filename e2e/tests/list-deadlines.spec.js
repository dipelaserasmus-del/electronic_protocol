// R2zb: «Εκπρόθεσμα» and «Λήγουν» on the list with their number, and έως: in the search box and the advanced screen.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol } = require('./helpers');

const day = (plus) => new Date(Date.now() + plus * 86400000).toLocaleDateString('en-GB', { timeZone: 'Europe/Athens' });

test('overdue and due assignments: filters with a number, search by deadline (R2zb)', async ({ page }) => {
  const stamp = Date.now();
  const [late, soon] = [`R2zb εκπρόθεσμο ${stamp}`, `R2zb λήγει ${stamp}`];
  await login(page, 'admin');
  for (const [thema, eos] of [[late, day(-3)], [soon, day(4)]]) {
    await page.goto('/home');
    await fillProtocol(page, { thema, fakelos: 'first' });
    await page.locator('#f-handle').selectOption({ label: 'Συγγραφέας Δοκιμών' });
    await page.locator('#f-diekp_eos').fill(eos);
    await page.locator('#f-diekp_eos').press('Tab');
    await saveProtocol(page);
  }
  await page.context().clearCookies();

  // the writer: both numbers are there as the list opens, and each filter shows its own
  await login(page, 'writer');
  await page.goto('/home/list');
  const count = async (k) => Number(await page.locator(`[data-due="${k}"]`).innerText());
  expect(await count('o')).toBeGreaterThan(0);
  expect(await count('w')).toBeGreaterThan(0);
  const list = page.locator('.protocol-list');
  await page.locator('[data-filter="o"]').click();
  await expect(page.locator('[data-filter="o"]')).toHaveAttribute('aria-pressed', 'true');
  await expect(list).toContainText(late);
  await expect(list).not.toContainText(soon);
  await evidence(page, 'r2zb-overdue', { clip: { x: 0, y: 0, width: 1440, height: 560 } });
  await page.locator('[data-filter="w"]').click();
  await expect(list).toContainText(soon);
  await expect(list).not.toContainText(late);

  // a phone: nothing runs off the side
  await page.setViewportSize({ width: 390, height: 844 });
  expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
  await evidence(page, 'r2zb-phone');
  await page.setViewportSize({ width: 1440, height: 900 });

  // the search box offers έως: and finds by it
  const box = page.locator('#app-search-q');
  await box.pressSequentially('έω');
  await expect(page.locator('#app-search-list .search-hint', { hasText: 'έως:' })).toBeVisible();
  await box.fill(`έως:7μέρες ${stamp}`);
  await Promise.all([page.waitForURL(/\/search\?q=/), box.press('Enter')]);
  await expect(page.locator('main')).toContainText(soon);
  await expect(page.locator('main')).not.toContainText(late);

  // the advanced screen
  await page.goto('/find');
  await page.locator('#s-words').fill(String(stamp));
  await page.locator('#more-toggle').click();
  await page.locator('#s-due-to').fill(day(-1));
  await page.locator('#s-due-to').press('Tab');
  await evidence(page, 'r2zb-advanced', { fullPage: true });
  const searched = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
  await page.locator('#search-submit').click();
  await searched;
  await expect(page.locator('.search-page')).toContainText(late);
  await expect(page.locator('.search-page')).not.toContainText(soon);
  await expect(page.locator('#search-as-text')).toContainText('έως:..');
});

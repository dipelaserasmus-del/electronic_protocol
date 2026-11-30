// FS02: Φάκελοι → «Προτεινόμενος φάκελος» (user menu, under «Φάκελοι και διατήρηση») (/folder-suggestions): the state, «Εκμάθηση τώρα» for the last 360 days,
// every year or a range; the settings in Ρυθμίσεις. Others get 403.
const { test, expect } = require('@playwright/test');
const { login, evidence } = require('./helpers');

test('the administrator learns from the protocols and sees what was learned (FS02)', async ({ page }) => {
  await login(page, 'admin');
  // from the user menu's Διαχείριση
  await page.goto('/settings');
  await page.locator('nav.app-topbar #nav-user').click();
  await page.locator('.user-menu-manage').getByRole('link', { name: 'Προτεινόμενος φάκελος' }).click();
  await expect(page).toHaveURL(/\/folder-suggestions$/);
  await expect(page.locator('h1')).toHaveText('Προτεινόμενος φάκελος');
  await expect(page.locator('#suggest-state')).toContainText('Προτάσεις:');

  // every year
  await page.locator('#suggest-period-all').check();
  await page.locator('#suggest-learn-now').click();
  await expect(page.locator('#suggest-done')).toContainText('Η εκμάθηση ολοκληρώθηκε');
  await expect(page.locator('#suggest-learned')).toContainText('περίοδος: όλα τα έτη');

  // a range: two date fields; a reversed range is refused at «έως»
  await page.locator('#suggest-period-range').check();
  await page.locator('#suggest-from').fill('31/12/2026');
  await page.locator('#suggest-to').fill('01/01/2026');
  await page.locator('#suggest-learn-now').click();
  await expect(page.locator('#suggest-learn')).toContainText('πριν από την «από»');
  await page.locator('#suggest-from').fill('01/01/2026');
  await page.locator('#suggest-to').fill('31/12/2026');
  await page.locator('#suggest-learn-now').click();
  await expect(page.locator('#suggest-learned')).toContainText('περίοδος: από 01/01/2026 έως 31/12/2026');

  // the default: the last 360 days
  await page.locator('#suggest-period-days').check();
  await expect(page.locator('#suggest-from')).toHaveCount(0);   // the dates go with «Από – έως»
  await page.locator('#suggest-learn-now').click();
  await expect(page.locator('#suggest-learned')).not.toContainText('έως 31/12/2026');
  await expect(page.locator('#suggest-learned')).toContainText('περίοδος: από ');
  await expect(page.locator('#suggest-learn-now')).toBeEnabled();
  await evidence(page, 'fs02-learning', { fullPage: true });

  // the settings' section
  await page.locator('#suggest-state a[href*="/settings"]').click();
  await expect(page.locator('main')).toContainText('Προτεινόμενος φάκελος κατά την καταχώριση');
  await expect(page.locator('main')).toContainText('Ελάχιστη βεβαιότητα της εκμάθησης (%)');
  await evidence(page, 'fs02-settings', { fullPage: true });
});

test('only administrators open «Προτεινόμενος φάκελος» (FS02)', async ({ page }) => {
  await login(page, 'writer');
  const response = await page.goto('/folder-suggestions');
  expect(response.status()).toBe(403);
});

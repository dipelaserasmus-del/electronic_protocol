// W03 (owner, 2026-12-01): «Λογότυπο και banner» (R6n: Ρυθμίσεις → «Λογότυπο και banner», after Υπηρεσία/Οργανισμός): the page says what pictures are needed (type, shape,
// size); an administrator uploads their own logo and banner (invented examples in e2e/fixtures/brand), sees them
// before saving, and «Επαναφορά της αρχικής» brings back the application's own.
const path = require('path');
const { test, expect } = require('@playwright/test');
const { evidence, login } = require('./helpers');

const FIXTURES = path.join(__dirname, '..', 'fixtures', 'brand');

test.describe.configure({ mode: 'serial' });

// the dev stack is shared: whatever happens, leave the application's own pictures in place
test.afterAll(async ({ browser }) => {
  const page = await browser.newPage();
  await login(page);
  await page.goto('/settings?section=branding');
  for (const kind of ['logo', 'banner']) {
    const restore = page.locator(`#branding-${kind}-restore`);
    if (await restore.count()) {
      await restore.click();
      await page.locator('[data-confirm-yes]').click();
      await expect(restore).toHaveCount(0);
    }
  }
  await page.close();
});

test('W03 the administrator uploads their own logo and banner, then restores the originals', async ({ page, browser }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page);
  // R6n: in Ρυθμίσεις, right after Υπηρεσία/Οργανισμός
  await page.goto('/settings');
  await page.locator('.settings-nav-item[data-section="branding"]').click();
  await expect(page).toHaveURL(/section=branding/);
  await expect(page.locator('#branding-logo-needs')).toContainText('512 × 512');
  await expect(page.locator('#branding-banner-needs')).toContainText('2000 × 400');
  await expect(page.locator('#branding-logo-state')).toHaveText('της εφαρμογής');
  await evidence(page, 'w03-page', { fullPage: true });

  // a wrong picture: the logo field says why (the banner is not square)
  await page.locator('#branding-banner-file').setInputFiles(path.join(FIXTURES, 'logo-example.png'));
  await expect(page.locator('#branding-banner-error')).toContainText('οριζόντια λωρίδα');
  await evidence(page, 'w03-refused', { clip: await page.locator('#branding-banner').boundingBox() });

  // the banner: preview, then save
  await page.locator('#branding-banner-file').setInputFiles(path.join(FIXTURES, 'banner-example.png'));
  await expect(page.locator('#branding-banner-new')).toBeVisible();
  await evidence(page, 'w03-banner-preview', { clip: await page.locator('#branding-banner').boundingBox() });
  await page.locator('#branding-banner-save').click();
  await expect(page.locator('#branding-banner-state')).toHaveText('δικό σας');
  await expect(page.locator('#branding-banner-new')).toHaveCount(0);

  // the logo: preview, then save; the top bar shows it after the next page load
  await page.locator('#branding-logo-file').setInputFiles(path.join(FIXTURES, 'logo-example.png'));
  await expect(page.locator('#branding-logo-new')).toBeVisible();
  await page.locator('#branding-logo-save').click();
  await expect(page.locator('#branding-logo-state')).toHaveText('δικό σας');
  await page.reload();
  const topLogo = page.locator('.app-topbar .brand-logo');
  await expect(topLogo).toHaveAttribute('src', /\/brand\/logo-48\.webp\?v=/);
  expect(await topLogo.evaluate((img) => img.complete && img.naturalWidth > 0)).toBe(true);
  await evidence(page, 'w03-saved', { fullPage: true });

  // the first page, for a visitor who has not signed in
  const visitor = await browser.newPage();
  await visitor.setViewportSize({ width: 1440, height: 900 });
  await visitor.goto('/');
  const banner = visitor.locator('#welcome-banner');
  await expect(banner).toHaveAttribute('src', /\/brand\/banner-1200\.webp\?v=/);
  expect(await banner.evaluate((img) => img.complete && img.naturalWidth > 0)).toBe(true);
  await expect(visitor.locator('#login-form')).toBeVisible();
  await evidence(visitor, 'w03-first-page');
  await visitor.close();

  // back to the application's own
  for (const kind of ['logo', 'banner']) {
    await page.locator(`#branding-${kind}-restore`).click();
    await page.locator('[data-confirm-yes]').click();
    await expect(page.locator(`#branding-${kind}-state`)).toHaveText('της εφαρμογής');
  }
  await page.goto('/');   // signed in: on to the home page
  await page.reload();
  await expect(page.locator('.app-topbar .brand-logo')).toHaveAttribute('src', /\/images\/brand\/logo-48\.webp$/);
});

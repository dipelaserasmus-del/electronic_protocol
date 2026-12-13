// W01 (owner, 2026-12-01): the first page is the sign-in page (banner over the form, the banner's paper as background,
// room for «Πληροφορίες» and the manual at the bottom); the institution's logo top left on every page (optional).
const { test, expect } = require('@playwright/test');
const { evidence, login, setSetting } = require('./helpers');

const SIZES = [
  ['desktop', 1440, 900],
  ['laptop', 1280, 720],
  ['tablet', 820, 1180],
  ['phone', 390, 844],
];

for (const [name, width, height] of SIZES) {
  test(`W01 the first page on a ${name} (${width}×${height}): banner right above the form, all in view`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await page.goto('/');
    const banner = page.locator('#welcome-banner');
    const card = page.locator('#login-card');
    await expect(banner).toBeVisible();
    await expect(card).toBeVisible();
    await expect(page.locator('#welcome-extras')).toBeVisible();
    await expect(page.locator('nav.app-topbar')).toHaveCount(0);   // no second page, no «Είσοδος» link to click
    // the banner loaded (a WebP of the right width for the screen), sits above the form and is not cut off
    expect(await banner.evaluate((img) => img.complete && img.naturalWidth > 0)).toBe(true);
    const b = await banner.boundingBox();
    const c = await card.boundingBox();
    expect(b.y + b.height).toBeLessThanOrEqual(c.y);
    expect(c.y - (b.y + b.height)).toBeLessThan(60);
    expect(b.x).toBeGreaterThanOrEqual(0);
    expect(b.x + b.width).toBeLessThanOrEqual(width);
    // everything fits in the window: no scrolling sideways, nor down
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    expect(await page.evaluate(() => document.documentElement.scrollHeight)).toBeLessThanOrEqual(height);
    await evidence(page, `w01-${name}`, { fullPage: true });
  });
}

test('W01 signing in from the first page, then the logo top left on every page', async ({ page }) => {
  await page.goto('/');
  await page.fill('#username', 'writer');
  await page.fill('#password', 'λάθος');
  await page.click('#login-form button[type=submit]');
  await expect(page).toHaveURL(/\/(login)?$/);
  await expect(page.locator('#username')).toHaveClass(/is-invalid/);
  await expect(page.locator('#welcome-banner')).toBeVisible();
  await evidence(page, 'w01-wrong-password', { fullPage: true });

  await page.fill('#password', 'password');
  await Promise.all([page.waitForURL(/\/home/), page.click('#login-form button[type=submit]')]);
  const logo = page.locator('nav.app-topbar .navbar-brand img.brand-logo');
  await expect(logo).toBeVisible();
  expect(await logo.evaluate((img) => img.complete && img.naturalWidth > 0)).toBe(true);
  const box = await logo.boundingBox();
  expect(box.x).toBeLessThan(40);   // top left
  expect(box.y).toBeLessThan(20);
  await evidence(page, 'w01-logo-topbar', { clip: { x: 0, y: 0, width: 1280, height: 200 } });

  // a signed-in user who opens / goes on to the app
  await page.goto('/');
  await expect(page).toHaveURL(/\/home/);
  await page.goto('/about');
  await expect(page.locator('nav.app-topbar img.brand-logo')).toBeVisible();

  // a phone: the logo, the name shortened with …, and the menu button still in view
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/about');
  await expect(page.locator('nav.app-topbar img.brand-logo')).toBeVisible();
  const toggler = await page.locator('nav.app-topbar .navbar-toggler').boundingBox();
  expect(toggler.x + toggler.width).toBeLessThanOrEqual(390);
  await evidence(page, 'w01-logo-phone', { clip: { x: 0, y: 0, width: 390, height: 160 } });
});

test('W01 the logo is optional: off in Ρυθμίσεις, no logo and the application\'s name instead of the banner', async ({ page, browser }) => {
  await login(page, 'admin');
  const previous = await setSetting(page, 'showLogo', '0');
  try {
    await page.goto('/about');
    await expect(page.locator('nav.app-topbar img.brand-logo')).toHaveCount(0);
    const guest = await browser.newPage();
    await guest.goto('/');
    await expect(guest.locator('#welcome-banner')).toHaveCount(0);
    await expect(guest.locator('#welcome-title h1')).toBeVisible();
    await expect(guest.locator('#login-form')).toBeVisible();
    await evidence(guest, 'w01-no-logo', { fullPage: true });
    await guest.close();
  } finally {
    await setSetting(page, 'showLogo', previous);
  }
  await page.goto('/about');
  await expect(page.locator('nav.app-topbar img.brand-logo')).toBeVisible();
});

// W02 (owner, 2026-12-01): «Πληροφορίες» opens the about page for every visitor; W04: the manual's link opens the Greek manual
test('W02 a visitor opens Πληροφορίες from the first page and comes back', async ({ page }) => {
  await page.goto('/');
  // the manual (W04: built and committed): the link opens its Greek edition (GR01), a page of its own
  const manual = page.locator('#welcome-manual');
  await expect(manual).toHaveAttribute('href', /\/manual\/el\/index\.html$/);
  await expect(manual).not.toContainText('σύντομα');
  const guide = await page.context().newPage();
  await guide.goto(await manual.getAttribute('href'));
  await expect(guide.locator('main h1')).toContainText('Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: εγχειρίδιο');
  await guide.close();
  await evidence(page, 'w02-first-page', { fullPage: true });
  await Promise.all([page.waitForURL(/\/about$/), page.click('#welcome-about')]);
  await expect(page.locator('main h1')).toHaveText('Πληροφορίες');
  await expect(page.locator('main')).toContainText('Γεώργιος Θεοδώρου');
  await expect(page.locator('#nav-user')).toHaveCount(0);
  await evidence(page, 'w02-about-visitor', { fullPage: true });
  await Promise.all([page.waitForURL((url) => url.pathname === '/'), page.click('#about-back')]);
  await expect(page.locator('#login-form')).toBeVisible();
});

// LIC01 (owner, 2026-12-04): «Πληροφορίες» states the licence in short, links the full text, keeps the original
// developers in «Ιστορικό» and has no donation button or e-mail addresses
test('LIC01 Πληροφορίες: the licence, the disclaimer and the history', async ({ page }) => {
  await page.goto('/about');
  const licence = page.locator('#about-licence');
  await expect(licence).toContainText('Άδεια χρήσης');
  await expect(licence).toContainText('sch.gr');
  await expect(licence).toContainText('Αποποίηση ευθυνών');
  await expect(licence.getByRole('link', { name: 'Άδεια Μη Εμπορικής Χρήσης' })).toHaveAttribute('href', /\/blob\/master\/LICENSE$/);
  await expect(page.locator('#about-history')).toContainText('Γεώργιος Θεοδώρου');
  await expect(page.locator('#about-history')).toContainText('Παναγιώτης Ζώτος');
  await expect(page.locator('main')).not.toContainText('GNU');
  await expect(page.locator('main form[action*="paypal"]')).toHaveCount(0);
  await expect(page.locator('main a[href^="mailto:"]')).toHaveCount(0);
  await evidence(page, 'lic01-about', { fullPage: true });
});

// RD01 (owner, 2026-12-05): «Πληροφορίες» names Claude Code as the programmer of the new version, under the maintainer
test('RD01 Πληροφορίες: Claude Code as the programmer', async ({ page }) => {
  await page.goto('/about');
  const app = page.locator('#about-app');
  await expect(app).toContainText('Συντήρηση: thagorastos');
  const programming = page.locator('#about-programming');
  await expect(programming).toContainText('Προγραμματισμός: Claude Code (Anthropic)');
  await expect(programming.getByRole('link', { name: 'Claude Code' })).toHaveAttribute('href', 'https://claude.com/claude-code');
  await evidence(page, 'rd01-about', { fullPage: true });
});

// TH01 (owner, 2026-12-06): the application is «Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ»; the ship of Theseus is a watermark
// centred behind the see-through sign-in form (under it on a phone), and a drawing on «Πληροφορίες»
for (const [name, width, height] of [['desktop', 1440, 900], ['phone', 390, 844]]) {
  test(`TH01 the ship of Theseus behind the sign-in form on a ${name}`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await page.goto('/');
    await expect(page).toHaveTitle(/ΘΗΣΕΑΣ/);
    const ship = page.locator('#welcome-ship');
    const card = page.locator('#login-card');
    await expect(ship).toBeVisible();
    expect(await ship.evaluate((el) => getComputedStyle(el).backgroundImage)).toContain('theseus-ship');
    const s = await ship.boundingBox();
    const c = await card.boundingBox();
    expect(Math.abs((s.x + s.width / 2) - (c.x + c.width / 2))).toBeLessThan(2);   // centred on the form
    if (name === 'desktop') {
      expect(s.width).toBeGreaterThan(c.width * 2);   // the stern and the bow show on the form's two sides
      expect(Math.abs((s.y + s.height / 2) - (c.y + c.height / 2))).toBeLessThan(2);
    } else {
      expect(s.y).toBeGreaterThan(c.y + c.height - 40);   // under the form, which fills the window
    }
    // the form still takes the clicks (the drawing is behind it), and the old credit line is gone
    await page.fill('#username', 'writer');
    await expect(page.locator('#username')).toHaveValue('writer');
    await expect(page.locator('.welcome-credit')).toHaveCount(0);
    await expect(page.locator('#welcome-extras')).not.toContainText('Laravel');
    await page.fill('#username', '');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    expect(await page.evaluate(() => document.documentElement.scrollHeight)).toBeLessThanOrEqual(height);
    await evidence(page, `th01-first-page-${name}`, { fullPage: true });
  });
}

test('TH01 the name in the top bar; the ship and the maintainer\'s GitHub profiles on «Πληροφορίες»', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/about');
  await expect(page.locator('nav.app-topbar .navbar-brand')).toContainText('ΘΗΣΕΑΣ');
  await expect(page.locator('#about-app .card-header')).toHaveText('Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ');
  const ship = page.locator('#about-ship');
  await expect(ship).toBeVisible();
  expect(await ship.evaluate((el) => getComputedStyle(el).backgroundImage)).toContain('theseus-ship');
  await expect(page.locator('#about-maintainer a[href="https://github.com/thagorastos"]')).toHaveText('thagorastos');
  await expect(page.locator('#about-maintainer a[href="https://github.com/dipelaserasmus-del"]')).toHaveText('dipelaserasmus-del');
  await evidence(page, 'th01-about', { clip: { x: 0, y: 0, width: 1280, height: 620 } });
});

// W06 (owner, 2026-12-13): «Πληροφορίες» links to the manual (everyone) and tells signed-in users the installed version
test('W06 Πληροφορίες: the manual for everyone, the installed version only after signing in', async ({ page }) => {
  await page.goto('/about');
  await expect(page.locator('#about-manual a')).toHaveAttribute('href', /\/manual\/el\/index\.html$/);
  await expect(page.locator('#about-version')).toHaveCount(0);

  await login(page, 'writer');
  await page.goto('/about');
  // the date and the short id of the code's last commit, as ./ops.sh update prints them
  await expect(page.locator('#about-version')).toHaveText(/^Έκδοση: \d{4}-\d{2}-\d{2} \([0-9a-f]{8}\)$/);
  await evidence(page, 'w06-about', { fullPage: true });
  const [guide] = await Promise.all([page.waitForEvent('popup'), page.click('#about-manual a')]);
  await expect(guide.locator('main h1')).toContainText('Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: εγχειρίδιο');
});

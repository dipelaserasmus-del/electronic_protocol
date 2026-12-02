// R3l (owner, 2026-11-30): the user's own choices under ⚙ at the right end of each page's title row (only those the page
// can use, each section with a tooltip), and the user menu as the owner planned it (Φάκελοι και αρχεία, Κάδος there for
// administrators too, no Προτιμήσεις).
const { test, expect } = require('@playwright/test');
const { login, evidence, openInbox } = require('./helpers');

test('⚙ on every page, at the right end of the title row under the top bar (R3l)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin');
  for (const path of ['/home/list', '/home', '/find', '/print', '/keep', '/checks', '/settings?section=stamp', '/trash', '/users', '/settings', '/backups', '/arxeio', '/logs', '/history', '/settings?section=suggestions', '/settings?section=branding', '/about']) {
    await page.goto(path);
    const gear = page.locator('#page-prefs');
    await expect(gear, path).toBeVisible();
    const box = await gear.boundingBox();
    const bar = await page.locator('nav.app-topbar').boundingBox();
    expect(box.y, `${path}: under the top bar`).toBeGreaterThan(bar.y + bar.height - 1);
    expect(box.y, `${path}: at the top of the page`).toBeLessThan(bar.y + bar.height + 120);
    expect(1440 - (box.x + box.width), `${path}: at the right`).toBeLessThan(80);
    await gear.click();
    const menu = page.locator('.page-prefs-menu');
    await expect(menu, path).toContainText('Πλάτος σελίδας');
    await expect(menu.locator('[data-preference="home"]'), path).toHaveCount(path === '/home/list' ? 3 : 0);
    await expect(menu.locator('[data-preference="envelope"]'), path).toHaveCount(0);
    await page.keyboard.press('Escape');
  }
});

test('the list: Πλάτος σελίδας and Αρχική σελίδα, each with a tooltip; the menu stays open while choosing (R3l)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin');
  await page.goto('/home/list');
  await page.locator('#page-prefs').click();
  const menu = page.locator('.page-prefs-menu');
  await expect(menu).toBeVisible();
  for (const [key, words] of [['width', 'Πόσο φαρδιές'], ['home', 'Ποια λίστα ανοίγει']]) {
    await menu.locator(`[data-pref-tip="${key}"]`).hover();
    await expect(page.locator('.tooltip.page-prefs-tooltip.show')).toContainText(words);
    if (key === 'home') await evidence(page, 'r3l-list-tooltip', { clip: { x: 640, y: 0, width: 800, height: 520 } });
  }
  // a choice keeps the menu open (the page changes behind it), and the check moves
  const chosen = await menu.locator('[data-preference="home"][aria-pressed="true"]').getAttribute('data-value');
  const other = chosen === 'all' ? 'd' : 'all';
  await Promise.all([page.waitForResponse((r) => r.url().endsWith('/preferences')), menu.locator(`[data-preference="home"][data-value="${other}"]`).click()]);
  await expect(menu).toBeVisible();
  await expect(menu.locator(`[data-preference="home"][data-value="${other}"]`)).toHaveAttribute('aria-pressed', 'true');
  await Promise.all([page.waitForResponse((r) => r.url().endsWith('/preferences')), menu.locator(`[data-preference="home"][data-value="${chosen}"]`).click()]);
  // closing the menu closes the tooltip too
  await menu.locator('[data-pref-tip="width"]').hover();
  await expect(page.locator('.tooltip.page-prefs-tooltip.show')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(menu).toBeHidden();
  await expect(page.locator('.tooltip.page-prefs-tooltip')).toHaveCount(0);
});

test('the inbox: ⚙ right after «Ανανέωση», with Εμφάνιση των e-mail (R3l)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin');
  await openInbox(page);
  const refresh = page.getByRole('button', { name: 'Ανανέωση', exact: true });
  const gear = page.locator('#page-prefs');
  const [r, g] = [await refresh.boundingBox(), await gear.boundingBox()];
  expect(g.x).toBeGreaterThan(r.x + r.width - 1);
  expect(g.x - (r.x + r.width)).toBeLessThan(20);   // next to it
  expect(Math.abs((g.y + g.height / 2) - (r.y + r.height / 2))).toBeLessThan(4);   // on the same line
  await gear.click();
  const menu = page.locator('.page-prefs-menu');
  await expect(menu.locator('[data-preference="envelope"]')).toHaveCount(4);
  await expect(menu.locator('[data-preference="home"]')).toHaveCount(0);
  await menu.locator('[data-pref-tip="envelope"]').hover();
  await expect(page.locator('.tooltip.page-prefs-tooltip.show')).toContainText('Πώς ξεχωρίζουν');
  await evidence(page, 'r3l-inbox', { clip: { x: 640, y: 0, width: 800, height: 520 } });
  await page.keyboard.press('Escape');
});

test('the user menu: Φάκελοι και αρχεία with Κάδος for administrators too; no Προτιμήσεις (R3l)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  for (const role of ['admin', 'writer']) {
    await login(page, role);
    await page.goto('/home/list');
    await page.locator('#nav-user').click();
    const menu = page.locator('.user-menu');
    const files = menu.locator('.dropdown-header', { hasText: 'Φάκελοι και αρχεία' });
    await expect(files).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Κάδος' })).toHaveCount(1);
    await expect(menu.getByRole('link', { name: 'Πληροφορίες εφαρμογής…' })).toBeVisible();
    await expect(menu).not.toContainText('Προτιμήσεις');
    if (role === 'admin') {
      // the groups in the owner's order: Διαχείριση, Φάκελοι και αρχεία (with Κάδος), Εκτύπωση
      const y = async (loc) => (await loc.boundingBox()).y;
      const [admin, filesY, trash, print] = [await y(menu.locator('.dropdown-header', { hasText: 'Διαχείριση' })), await y(files),
        await y(menu.getByRole('link', { name: 'Κάδος' })), await y(menu.locator('.dropdown-header', { hasText: 'Εκτύπωση' }))];
      expect(admin).toBeLessThan(filesY);
      expect(filesY).toBeLessThan(trash);
      expect(trash).toBeLessThan(print);
      // R6n: Λογότυπο και banner, Προτεινόμενος φάκελος and Έντυπη Σφραγίδα are in Ρυθμίσεις now
      for (const gone of ['Λογότυπο και banner', 'Προτεινόμενος φάκελος', 'Έντυπη Σφραγίδα']) {
        await expect(menu.getByRole('link', { name: gone })).toHaveCount(0);
      }
      await evidence(page, 'r3l-user-menu-admin', { clip: { x: 840, y: 0, width: 600, height: 620 } });
    }
    await page.keyboard.press('Escape');
    await page.locator('#nav-user').click();
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/home')), page.getByRole('button', { name: 'Έξοδος' }).click()]);
  }
});

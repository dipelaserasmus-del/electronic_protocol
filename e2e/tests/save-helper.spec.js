// Z40: saveProtocol() returns only once the save's redirect has loaded, also when it leads to the page already open
// (/home/N → /home/N). Before, waitForURL was satisfied at once there, so the redirect reloaded the page in the middle
// of the test's next step (X03's history popover lost its entries in CI). The redirect is slowed down here on purpose.
const { test, expect } = require('@playwright/test');
const { login, fillProtocol, saveProtocol } = require('./helpers');

test('saveProtocol waits for the redirect of a second save to the same page (Z40)', async ({ page }) => {
  const stamp = Date.now();
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { thema: `Z40 ${stamp}`, fakelos: 'first' });
  await saveProtocol(page);
  const address = page.url();

  // the page as it is before the second save, and that page's own address delayed by 1.5 s
  await page.evaluate(() => { window.z40BeforeSave = true; });
  const same = (url) => url.href === address;
  const slow = async (route) => {
    await new Promise((done) => setTimeout(done, 1500));
    await route.continue();
  };
  await page.route(same, slow);
  await fillProtocol(page, { thema: `Z40 ${stamp} αλλαγμένο` });
  await saveProtocol(page);
  await page.unroute(same, slow);

  expect(page.url()).toBe(address);
  expect(await page.evaluate(() => window.z40BeforeSave ?? null), 'the page after the save is the new one').toBeNull();
  await expect(page.locator('#f-thema')).toHaveValue(`Z40 ${stamp} αλλαγμένο`);
});

// R5zt (owner, 2026-12-22): the inbox's forms: Σχετικοί αριθμοί (checked as in the protocol form), Παραλήπτης and Τόπος
// έκδοσης in the fold «Επιπλέον πεδία Εισερχόμενων», Διατήρηση in «Ανάθεση και απόδειξη παραλαβής»; a fold opens or closes
// in every e-mail of the page at once and stays so for the user. Nothing is registered: the mock mailbox stays as it is.
const { test, expect } = require('@playwright/test');
const { login, evidence, openInbox } = require('./helpers');

const prefer = (page, key, value) => page.evaluate(async ([key, value]) => (await fetch('/preferences', { method: 'POST', credentials: 'same-origin',
  body: JSON.stringify({ key, value }), headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json', 'Content-Type': 'application/json' } })).ok, [key, value]);

const errors = [];
test.beforeEach(async ({ page }) => { errors.length = 0; page.on('pageerror', (e) => errors.push(String(e))); });
test.afterEach(async ({ page }) => {
  for (const [key, value] of [['inboxExtra', 'closed'], ['inboxAssign', 'closed'], ['inboxMail', 'below']]) await prefer(page, key, value).catch(() => {});
  expect(errors, 'no script errors on the page').toEqual([]);
});

const isOpen = (page, fold) => page.locator(`details[data-fold="${fold}"]`).evaluateAll((all) => all.map((d) => d.open));

test('the folds open and close in every e-mail at once, kept in place, and stay so for the user (R5zt)', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'admin');
  await openInbox(page, '/inbox');
  const extra = await isOpen(page, 'inboxExtra');
  expect(extra.length).toBeGreaterThan(1);
  expect(extra).toEqual(extra.map(() => false));   // closed by default

  // the third e-mail's: those above it open too, and the page does not jump
  const summary = page.locator('details[data-fold="inboxExtra"] > summary').nth(2);
  await summary.scrollIntoViewIfNeeded();
  await page.waitForTimeout(500);
  const before = (await summary.boundingBox()).y;
  const saved = page.waitForResponse((r) => r.url().endsWith('/preferences') && r.request().method() === 'POST');
  await summary.click();
  expect((await saved).status()).toBe(200);
  expect(await isOpen(page, 'inboxExtra')).toEqual(extra.map(() => true));
  expect(await isOpen(page, 'inboxAssign')).toEqual(extra.map(() => false));   // the other fold is its own choice
  await expect.poll(async () => Math.abs((await summary.boundingBox()).y - before)).toBeLessThan(3);

  // still so after a redraw and on a new page; with the keyboard too
  await page.reload();
  await page.locator('details[data-fold="inboxExtra"]').first().waitFor();
  expect(await isOpen(page, 'inboxExtra')).toEqual(extra.map(() => true));
  await page.locator('details[data-fold="inboxAssign"] > summary').first().focus();
  const savedToo = page.waitForResponse((r) => r.url().endsWith('/preferences') && r.request().method() === 'POST');
  await page.keyboard.press('Enter');
  await savedToo;
  expect(await isOpen(page, 'inboxAssign')).toEqual(extra.map(() => true));
  const assign = page.locator('details[data-fold="inboxAssign"]').first();
  const [until, keep] = [await assign.locator('[id$="-diekp_eos"]').boundingBox(), await assign.locator('[id$="-keep"]').boundingBox()];
  expect(Math.abs(until.x - keep.x)).toBeLessThan(2);   // Διατήρηση right under Διεκπεραίωση έως
  expect(keep.y).toBeGreaterThan(until.y);
  expect(keep.y - until.y).toBeLessThan(100);
  await page.locator('details[data-fold="inboxExtra"] > summary').first().click();
  expect(await isOpen(page, 'inboxExtra')).toEqual(extra.map(() => false));
});

test('Σχετικοί αριθμοί in an e-mail\'s form: tags checked against the protocols; a closed fold says what it holds (R5zt)', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'admin');
  await page.goto('/home/list');
  const row = (await page.locator('.protocol-row').first().innerText()).match(/(\d+)\s*\/\s*(\d{4})/);
  const known = `${row[1]}/${row[2]}`;
  expect(await prefer(page, 'inboxExtra', 'open')).toBe(true);
  expect(await prefer(page, 'inboxAssign', 'open')).toBe(true);
  expect(await prefer(page, 'inboxMail', 'beside')).toBe(true);
  await openInbox(page, '/inbox');
  const message = page.locator('article.inbox-message:not(.is-done)').first();
  const box = message.locator('[id$="-sxetiko"]');
  await box.fill(known);
  await box.press('Enter');
  await expect(message.locator(`[data-tag="${known}"]`)).toHaveClass(/tag-ok/);
  await expect(message.locator(`[data-tag="${known}"] a.tag-open`)).toHaveAttribute('href', /\/home\/\d+$/);
  await box.fill('999777');   // a bare number: this year's; no such protocol
  await box.press('Enter');
  await expect(message.locator('[data-tag^="999777/"]')).toHaveClass(/tag-missing/);
  await message.locator('[data-tag^="999777/"] .btn-close').click();
  await expect(message.locator('[data-tag^="999777/"]')).toHaveCount(0);
  await box.fill('999778');
  await box.press('Enter');
  await expect(message.locator('[data-tag^="999778/"]')).toBeVisible();
  await message.locator('[id$="-in_perilipsi"]').evaluate((el) => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
  await page.evaluate(() => window.scrollBy(0, -320));
  await page.waitForTimeout(500);
  await evidence(page, 'r5zt-form');

  const note = message.locator('details[data-fold="inboxExtra"] .inbox-fold-note');
  await expect(note).toBeHidden();
  await message.locator('details[data-fold="inboxExtra"] > summary').click();
  await expect(note).toBeVisible();
  await expect(note).toHaveText('· συμπληρωμένα: σχετικοί αριθμοί');   // not Παραλήπτης: the form offered the user's name
  await expect(page.locator('details[data-fold="inboxExtra"] .inbox-fold-note').nth(1)).toHaveText('');
  await message.locator('details[data-fold="inboxAssign"] > summary').click();
  await page.waitForTimeout(400);
  await evidence(page, 'r5zt-folded');
});

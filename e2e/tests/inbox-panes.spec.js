// R5zw (owner, 2026-12-22): the borders between the inbox's columns (list | form | e-mail) are dragged; the widths stay for the
// user, fit another screen, and never leave a column too narrow; double click, Enter or ⚙ bring the original widths back.
const { test, expect } = require('@playwright/test');
const { login, evidence, openInbox } = require('./helpers');

const prefer = (page, key, value) => page.evaluate(async ([key, value]) => (await fetch('/preferences', { method: 'POST', credentials: 'same-origin',
  body: JSON.stringify({ key, value }), headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json', 'Content-Type': 'application/json' } })).ok, [key, value]);
const widths = async (page) => Object.fromEntries(await Promise.all([['list', '.inbox-aside'], ['form', '.inbox-main'], ['mail', '#inbox-reading']]
  .map(async ([k, s]) => [k, (await page.locator(s).boundingBox())?.width ?? 0])));
const saved = (page) => page.waitForResponse((r) => r.url().endsWith('/preferences') && r.request().method() === 'POST');
/** drags the border of a column by so many pixels, slowly enough for the guide line */
async function drag(page, pane, by, { drop = true } = {}) {
  const grip = page.locator(`.inbox-divider[data-pane="${pane}"] > span`);
  const box = await grip.boundingBox();
  const [x, y] = [box.x + box.width / 2, box.y + box.height / 2];
  await page.mouse.move(x, y);
  await page.mouse.down();
  await page.mouse.move(x + by / 2, y, { steps: 4 });
  await page.mouse.move(x + by, y, { steps: 4 });
  if (drop) await page.mouse.up();
}

const errors = [];
test.beforeEach(async ({ page }) => {
  errors.length = 0;
  page.on('pageerror', (e) => errors.push(String(e)));
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'writer');
  await openInbox(page, '/inbox');
  await prefer(page, 'inboxMail', 'beside');
  await openInbox(page, '/inbox');
});
test.afterEach(async ({ page }) => {
  for (const key of ['inboxListWidth', 'inboxMailWidth']) await prefer(page, key, null).catch(() => {});
  await prefer(page, 'inboxMail', 'below').catch(() => {});
  expect(errors, 'no script errors on the page').toEqual([]);
});

test('the borders between the columns are dragged and stay so for the user (R5zw) @firefox', async ({ page }) => {
  const original = await widths(page);
  // while dragging only a line moves; the columns change when it is let go
  await drag(page, 'list', 120, { drop: false });
  await expect(page.locator('.inbox-divider-guide')).toBeVisible();
  expect((await widths(page)).list).toBeCloseTo(original.list, 0);
  await evidence(page, 'r5zw-dragging');
  let answer = saved(page);
  await page.mouse.up();
  expect((await answer).status()).toBe(200);
  await expect(page.locator('.inbox-divider-guide')).toHaveCount(0);
  let now = await widths(page);
  expect(Math.abs(now.list - original.list - 120)).toBeLessThan(3);
  expect(Math.abs(now.mail - original.mail)).toBeLessThan(2);   // the form gives the room
  answer = saved(page);
  await drag(page, 'mail', 150);   // the e-mail narrower, over its frame
  await answer;
  now = await widths(page);
  expect(Math.abs(original.mail - now.mail - 150)).toBeLessThan(3);

  // drawn so by the server on a new page and kept when Livewire draws the page again; on a smaller screen the same shares
  await openInbox(page, '/inbox');
  let again = await widths(page);
  expect(Math.abs(again.list - now.list)).toBeLessThan(2);
  await page.locator('.inbox-sidebar-pager [data-pager="side-next"]').click();
  await expect(page.locator('.inbox-sidebar-pager')).toContainText('Σελίδα 2 από');
  again = await widths(page);
  expect(Math.abs(again.list - now.list) + Math.abs(again.mail - now.mail)).toBeLessThan(4);
  await evidence(page, 'r5zw-own-widths');
  const share = (w) => w.mail / (w.list + w.form + w.mail);
  await page.setViewportSize({ width: 1600, height: 900 });
  expect(Math.abs(share(await widths(page)) - share(now))).toBeLessThan(0.01);

  // the way back under ⚙
  await page.locator('#page-prefs').click();
  await expect(page.locator('#inbox-widths-reset')).toBeEnabled();
  await page.locator('#inbox-widths-reset').click();
  await expect(page.locator('#inbox-widths-reset')).toBeDisabled();
  await page.setViewportSize({ width: 1920, height: 960 });
  now = await widths(page);
  expect(Math.abs(now.list - original.list) + Math.abs(now.mail - original.mail)).toBeLessThan(2);
  await page.waitForLoadState('networkidle');
  await openInbox(page, '/inbox');
  expect(await page.evaluate(() => document.body.style.getPropertyValue('--inbox-list') + document.body.style.getPropertyValue('--inbox-mail'))).toBe('');
});

test('no column gets too narrow; keyboard, double click, Esc; the fields follow the form\'s own width (R5zw)', async ({ page }) => {
  const original = await widths(page);
  await drag(page, 'mail', -1200);   // far to the left: the form keeps 25rem and its fields go one under the other
  let now = await widths(page);
  expect(now.form).toBeGreaterThan(25 * 16 - 2);
  expect(now.form).toBeLessThan(25 * 16 + 4);
  const fields = () => page.locator('article.inbox-message:not(.is-done)').first().evaluate((el) => {
    const [a, b] = ['fakelos', 'thema'].map((f) => el.querySelector(`[id$="-${f}"]`).closest('[class*="col-md-"]').getBoundingClientRect());
    const date = el.querySelector('input[id$="-in_date"]');
    return { stacked: b.top >= a.bottom - 1, dateCut: date.scrollWidth > date.clientWidth, over: document.documentElement.scrollWidth > window.innerWidth };
  });
  expect(await fields()).toEqual({ stacked: true, dateCut: false, over: false });
  await evidence(page, 'r5zw-narrow-form');
  // with a wide system font too (the date was cut on CI's computer)
  const wide = await page.addStyleTag({ content: 'body, input, .btn { font-family: "DejaVu Sans" !important; }' });
  expect((await fields()).dateCut).toBe(false);
  await wide.evaluate((el) => el.remove());
  await page.setViewportSize({ width: 1420, height: 900 });   // a smaller window: the least widths again
  now = await widths(page);
  expect(now.form).toBeGreaterThan(25 * 16 - 2);
  expect(now.mail).toBeGreaterThan(20 * 16 - 2);
  expect((await fields()).over).toBe(false);
  await page.setViewportSize({ width: 1920, height: 960 });

  let answer = saved(page);
  await page.locator('.inbox-divider[data-pane="mail"] > span').dblclick();
  await answer;
  expect(Math.abs((await widths(page)).mail - original.mail)).toBeLessThan(2);
  expect(await fields()).toEqual({ stacked: false, dateCut: false, over: false });

  await drag(page, 'list', 200, { drop: false });   // Esc while dragging: nothing changes
  await page.keyboard.press('Escape');
  await expect(page.locator('.inbox-divider-guide')).toHaveCount(0);
  await page.mouse.up();
  expect((await widths(page)).list).toBeCloseTo(original.list, 0);

  const border = page.locator('.inbox-divider[data-pane="list"]');
  await border.focus();
  answer = saved(page);
  for (let i = 0; i < 3; i++) await page.keyboard.press('ArrowRight');
  await answer;   // one save, of the last width
  expect(Math.abs((await widths(page)).list - original.list - 48)).toBeLessThan(4);
  expect(Number(await border.getAttribute('aria-valuenow'))).toBeGreaterThan(17);
  answer = saved(page);
  await page.keyboard.press('Enter');
  await answer;
  expect(Math.abs((await widths(page)).list - original.list)).toBeLessThan(2);
});

test('a reset right after an arrow key wins, both borders are saved, and the least width of a very wide screen too (R5zw, review of #443)', async ({ page }) => {
  const posts = [];
  page.on('request', (r) => { if (r.url().endsWith('/preferences') && r.method() === 'POST') posts.push(r.postDataJSON()); });
  const [list, mail] = ['list', 'mail'].map((p) => page.locator(`.inbox-divider[data-pane="${p}"]`));
  await list.focus();
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Enter');
  await page.waitForTimeout(900);
  expect(posts.map((p) => p.value)).toEqual([null]);
  posts.length = 0;
  await page.keyboard.press('ArrowRight');
  await mail.focus();
  await page.keyboard.press('ArrowLeft');
  await expect.poll(() => posts.map((p) => p.key).sort()).toEqual(['inboxListWidth', 'inboxMailWidth']);
  await page.setViewportSize({ width: 3840, height: 1000 });
  const answer = saved(page);
  await drag(page, 'mail', 2000);
  expect((await answer).status()).toBe(200);
});

test('a file\'s preview over the e-mail follows its column, and the form stays in place (R5zw)', async ({ page }) => {
  const uid = await page.evaluate(() => [...document.querySelectorAll('article.inbox-message')].slice(1).find((a) => !a.classList.contains('is-done') && a.querySelector('.inbox-attachment [data-preview-kind]'))?.dataset.uid);
  expect(uid).toBeTruthy();
  await page.locator(`.inbox-sidebar-item[href="#msg-${uid}"]`).click();
  await page.waitForTimeout(1800);
  await page.locator(`#pane-${uid} [data-preview-kind]`).first().click();
  await expect(page.locator('#preview-modal')).toHaveClass(/preview-docked/);
  const before = (await page.locator(`#msg-${uid}`).boundingBox()).y;
  const answer = saved(page);
  await drag(page, 'mail', 220);
  await answer;
  await expect.poll(async () => {
    const [pane, preview] = [await page.locator('.inbox-pane').boundingBox(), await page.locator('#preview-modal').boundingBox()];
    return Math.abs(pane.x - preview.x) + Math.abs(pane.width - preview.width);
  }).toBeLessThan(4);
  await expect.poll(async () => Math.abs((await page.locator(`#msg-${uid}`).boundingBox()).y - before)).toBeLessThan(4);
});

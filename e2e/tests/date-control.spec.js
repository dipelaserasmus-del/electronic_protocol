// R5zx (owner, 2026-12-22: «tidy the date control everywhere throughout the app»): ◀ date ▶ Σήμερα 📅 on one line on every
// page that has it, at every usual window width, with the date whole (a wide system font too) and nothing out of its column.
const { test, expect } = require('@playwright/test');
const { login, evidence, openInbox } = require('./helpers');

const WIDTHS = [1920, 1600, 1440, 1366, 1280, 1200, 1024, 992, 800, 768, 600, 390];

/** the date controls on screen that are not in order: what is wrong with each */
const untidy = (page) => page.evaluate(() => [...document.querySelectorAll('[data-date-input] .input-group')].filter((g) => g.offsetParent !== null && g.getBoundingClientRect().width > 0).flatMap((g) => {
  const items = [...g.children].filter((c) => c.matches('button, [data-date-value]')).map((c) => c.getBoundingClientRect());
  const input = g.querySelector('[data-date-value]');
  const column = g.closest('[data-date-input]').getBoundingClientRect();
  const wrong = [];
  if (Math.max(...items.map((r) => r.top)) - Math.min(...items.map((r) => r.top)) > 2) wrong.push('two lines');
  if (items.at(-1).right > column.right + 1) wrong.push('out of its column');
  const actions = g.closest('.number-head')?.querySelector('.number-head-actions')?.getBoundingClientRect();
  if (actions && actions.top < items[0].bottom && actions.bottom > items[0].top && actions.left < items.at(-1).right + 4) wrong.push('under the actions');
  const value = input.value;
  input.value = '28/08/2026';
  if (input.scrollWidth > input.clientWidth) wrong.push('date cut');
  input.value = value;
  return wrong.length ? [`${input.id.replace(/\d+/, 'N')} (${Math.round(column.width)}px): ${wrong.join(', ')}`] : [];
}));

async function tidyAtEveryWidth(page, name, problems) {
  expect(await page.locator('[data-date-input] .input-group:visible').count(), `${name}: date controls on the page`).toBeGreaterThan(0);
  for (const width of WIDTHS) {
    await page.setViewportSize({ width, height: 950 });
    for (const line of new Set(await untidy(page))) problems.push(`${name} at ${width}: ${line}`);
  }
  await page.setViewportSize({ width: 1440, height: 950 });
}

for (const font of ['', 'DejaVu Sans']) {
  test(`◀ date ▶ Σήμερα 📅 on one line on every page${font && `, with ${font}`} (R5zx)`, async ({ page }) => {
    test.setTimeout(120_000);
    const problems = [];
    const ready = async () => { if (font) await page.addStyleTag({ content: `body, input, .btn { font-family: "${font}" !important; }` }); };
    const picture = async (name, target) => { if (!font) { await target?.scrollIntoViewIfNeeded(); await evidence(page, name); } };
    await login(page, 'admin');
    await page.goto('/home/list');
    const protocol = await page.locator('.protocol-row a[href*="/home/"]').first().getAttribute('href');
    for (const [name, url, open] of [
      ['search', '/find', () => page.locator('#more-toggle').click()],
      ['history', '/history'],
      ['checks', '/checks'],
      ['folders', '/settings?section=suggestions', () => page.locator('#suggest-period-range').check()],
      ['form', '/home'],
      ['protocol', protocol],   // with the actions beside its date
    ]) {
      await page.goto(url);
      await page.waitForLoadState('networkidle');
      await open?.();
      if (name === 'folders') await expect(page.locator('#suggest-from')).toBeVisible();
      await page.evaluate(() => document.querySelectorAll('.collapse:has([data-date-input]), details:has([data-date-input])').forEach((el) => { el.classList.add('show'); el.open = true; }));
      await page.evaluate(() => document.querySelectorAll('.card-body[hidden]:has([data-date-input])').forEach((el) => { el.hidden = false; }));
      await ready();
      await tidyAtEveryWidth(page, name, problems);
      await picture(`r5zx-${name}`);
    }
    await openInbox(page, '/inbox');
    for (const beside of [false, true]) {
      if (beside) {
        await prefer(page, 'inboxMail', 'beside');
        await openInbox(page, '/inbox');
      }
      await page.evaluate(() => document.querySelectorAll('article.inbox-message [id^="out-"]:has([data-date-input])').forEach((el) => { el.style.display = ''; }));
      await ready();
      await tidyAtEveryWidth(page, beside ? 'inbox, beside' : 'inbox', problems);
      if (beside) { await page.setViewportSize({ width: 1920, height: 950 }); await picture('r5zx-inbox'); }
    }
    await prefer(page, 'inboxMail', 'below');
    expect(problems).toEqual([]);
  });
}

const prefer = (page, key, value) => page.evaluate(async ([key, value]) => (await fetch('/preferences', { method: 'POST', credentials: 'same-origin',
  body: JSON.stringify({ key, value }), headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json', 'Content-Type': 'application/json' } })).ok, [key, value]);

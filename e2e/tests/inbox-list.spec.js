// R5zv (owner, 2026-12-22): the inbox's list on the left says more of each e-mail: the number alone, the sender and the time on
// one line, the subject on up to two over the whole width with «Fwd:» as a mark, the first attachment's name and «+N».
const { test, expect } = require('@playwright/test');
const { login, evidence, openInbox, setSetting } = require('./helpers');

const prefer = (page, key, value) => page.evaluate(async ([key, value]) => (await fetch('/preferences', { method: 'POST', credentials: 'same-origin',
  body: JSON.stringify({ key, value }), headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json', 'Content-Type': 'application/json' } })).ok, [key, value]);

test('the list says more of each e-mail, wider where there is room (R5zv)', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'admin');
  const previous = await setSetting(page, 'emailNumFetch', '12');
  try {
    await openInbox(page, '/inbox');
    expect(await prefer(page, 'inboxMail', 'beside')).toBe(true);
    await openInbox(page, '/inbox');
    const items = page.locator('.inbox-sidebar-item');
    expect(await items.count()).toBeGreaterThan(8);
    const forwarded = items.filter({ hasText: 'προγραμματισμός μεταφοράς' });
    await expect(forwarded.locator('.inbox-sidebar-subject')).not.toContainText('Fwd');
    await expect(forwarded.locator('.inbox-sidebar-subject .visually-hidden')).toHaveText('Προώθηση:');
    await expect(forwarded).toHaveAttribute('title', /Fwd: Αρχικό μήνυμα/);   // the whole of it, as sent
    await expect(items.filter({ hasText: /\+\d+\s*$/ }).first().locator('.inbox-sidebar-files')).toHaveText(/\S+\s*\+\d+/);

    // each row: the sender beside the time, the subject over the whole width on at most two lines, nothing wider than the list
    for (const row of await items.all()) {
      const m = await row.evaluate((el) => {
        const box = (s) => el.querySelector(s)?.getBoundingClientRect();
        const [from, when, subject] = [box('.inbox-sidebar-from'), box('.inbox-sidebar-when'), box('.inbox-sidebar-subject')];
        const line = parseFloat(getComputedStyle(el.querySelector('.inbox-sidebar-subject')).lineHeight);
        return { done: el.classList.contains('is-done'), beside: from.right <= when.left + 1 && Math.abs(from.top - when.top) < 8, lines: subject.height / line,
          share: subject.width / el.clientWidth, fits: el.scrollWidth <= el.clientWidth };
      });
      expect(m.beside).toBe(true);
      expect(m.lines).toBeLessThan(2.1);
      if (!m.done) expect(m.share).toBeGreaterThan(0.85);
      expect(m.fits).toBe(true);
    }
    // the chosen row: the time readable on the blue (WCAG AA)
    await forwarded.click();
    await expect(forwarded).toHaveClass(/active/);
    await page.waitForTimeout(500);
    const contrast = await forwarded.evaluate((el) => {
      const rgb = (c) => c.match(/[\d.]+/g).slice(0, 3).map(Number);
      const lum = (c) => { const [r, g, b] = rgb(c).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
      const [a, b] = [lum(getComputedStyle(el.querySelector('.inbox-sidebar-when small')).color), lum(getComputedStyle(el).backgroundColor)].sort((x, y) => y - x);
      return (a + 0.05) / (b + 0.05);
    });
    expect(contrast).toBeGreaterThan(4.5);
    await evidence(page, 'r5zv-list');

    // more rows than fit: the chosen one stays in view in the list while the page scrolls
    await page.setViewportSize({ width: 1920, height: 500 });
    await items.last().evaluate((el) => document.querySelector(el.getAttribute('href')).scrollIntoView({ block: 'start', behavior: 'instant' }));
    await expect.poll(() => page.evaluate(() => {
      const list = document.getElementById('inbox-sidebar').getBoundingClientRect();
      const row = document.querySelector('.inbox-sidebar-item.active').getBoundingClientRect();
      return row.top >= list.top - 1 && row.bottom <= list.bottom + 1 && document.getElementById('inbox-sidebar').scrollTop > 0;
    })).toBe(true);

    // 20rem where the form keeps its 40rem beside it, 16rem on a narrower page
    for (const [width, rem] of [[1920, 20], [1720, 20], [1690, 16], [1420, 16]]) {
      await page.setViewportSize({ width, height: 900 });
      expect(Math.abs((await page.locator('.inbox-aside').boundingBox()).width - rem * 16), `${width}px`).toBeLessThan(1.5);
      if (width > 1580) expect((await page.locator('.inbox-main').boundingBox()).width, `${width}px`).toBeGreaterThan(640);
    }
    await evidence(page, 'r5zv-list-1420');
  } finally {
    await prefer(page, 'inboxMail', 'below').catch(() => {});
    await setSetting(page, 'emailNumFetch', previous);
  }
});

// R5zy (owner, 2026-12-23): «I can scroll past the header on the left side panel. I shouldn't be able to do this»
test('the header of the list on the left stays while its e-mails scroll (R5zy)', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 400 });
  await login(page, 'admin');
  const previous = await setSetting(page, 'emailNumFetch', '6');   // few: earlier tests have registered some, and one page has no header
  try {
    await openInbox(page, '/inbox');
    const header = page.locator('.inbox-sidebar-pager');
    const items = page.locator('.inbox-sidebar-item');
    await expect(header).toBeVisible();
    await items.first().click();
    await expect(items.first()).toHaveClass(/active/);
    await page.waitForTimeout(500);   // the page's own scroll to the e-mail
    await page.locator('#inbox-sidebar').hover();
    await page.mouse.wheel(0, 150);
    await expect.poll(() => page.locator('#inbox-sidebar').evaluate((el) => el.scrollTop)).toBeGreaterThan(40);
    // in place, and in front of the rows, the chosen one included
    expect(await header.evaluate((el) => {
      const [h, list] = [el.getBoundingClientRect(), el.parentElement.getBoundingClientRect()];
      return Math.abs(h.top - list.top) <= 2 && el.contains(document.elementFromPoint(h.left + h.width / 2, h.top + h.height / 2));
    })).toBe(true);
    await evidence(page, 'r5zy-header');

    // going back up to an e-mail, the list stops with its row below the header, not under it
    await page.locator('#inbox-sidebar').evaluate((el) => { el.scrollTop = el.scrollHeight; });
    await items.nth(1).evaluate((el) => document.querySelector(el.getAttribute('href')).scrollIntoView({ block: 'start', behavior: 'instant' }));
    await expect.poll(() => page.evaluate(() => {
      const row = document.querySelector('.inbox-sidebar-item.active').getBoundingClientRect();
      return row.top >= document.querySelector('.inbox-sidebar-pager').getBoundingClientRect().bottom - 1;
    })).toBe(true);
    await expect(items.last()).not.toHaveClass(/active/);
  } finally {
    await setSetting(page, 'emailNumFetch', previous);
  }
});

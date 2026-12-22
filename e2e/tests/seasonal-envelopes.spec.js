// HD01 (owner, 2026-12-02): in the holiday periods (Christmas 1/12–15/1, Easter −15…+1 day, summer 1/6–30/8) the inbox's
// envelopes get a small seasonal touch; each user turns it off under ⚙ until the next period; an administrator turns it
// off for everyone (inboxSeasonal). The server decides the period from today's date, so this test checks whichever
// period is running (or that nothing changes outside them). Only invented e-mails (--no-private). The user's choices
// are put back at the end (shared database).
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, openInbox } = require('./helpers');

const post = (page, key, value) => page.evaluate(async ([k, v]) => {
  const token = document.querySelector('meta[name="csrf-token"]').content;
  const r = await fetch('/preferences', { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ key: k, value: v }) });
  return r.status;
}, [key, value]);

test('the holiday touch on the envelopes, off until the next period (HD01)', async ({ page }) => {
  await login(page, 'admin');
  const previousSeasonal = await setSetting(page, 'inboxSeasonal', '1');
  const previousCount = await setSetting(page, 'emailNumFetch', 3);
  const decorated = page.locator('.inbox-envelope[class*=" season-"]');
  const choose = async (key, value) => {
    const item = page.locator(`[data-preference="${key}"][data-value="${value}"]`);
    if (!(await item.isVisible())) await page.locator('#page-prefs').click();
    const saved = page.waitForResponse((r) => r.url().endsWith('/preferences') && r.request().method() === 'POST');
    await item.click();
    expect((await saved).status()).toBe(200);
  };
  try {
    await openInbox(page);
    await page.locator('#page-prefs').click();
    const switchShown = await page.locator('[data-preference="season"]').count();
    if (!switchShown) {   // outside the holiday periods: no switch, the envelopes as always
      test.info().annotations.push({ type: 'period', description: 'none today' });
      await expect(decorated).toHaveCount(0);
      return;
    }
    const name = (await page.locator('.page-prefs-menu .season-pic').getAttribute('class')).match(/season-pic-(\w+)/)[1];
    test.info().annotations.push({ type: 'period', description: name });
    await expect(page.locator('[data-preference="season"][data-value="on"]')).toHaveAttribute('aria-pressed', 'true');
    await evidence(page, `hd01-${name}-menu`, { clip: await page.locator('.page-prefs-menu').boundingBox() });

    for (const look of ['airmail', 'paper', 'plain']) {
      await choose('envelope', look);
      const envelopes = page.locator(`.inbox-envelope.inbox-envelope-${look}.season-${name}`);
      const shown = await page.locator('.inbox-message').count();
      await expect(envelopes).toHaveCount(shown);
      await expect(envelopes.nth(1).locator('.inbox-envelope-n')).toHaveText(/^2 από \d+$/);   // the drawing is not text
      await page.keyboard.press('Escape');
      const second = envelopes.nth(1);
      await second.evaluate((el) => { el.scrollIntoView({ block: 'start', behavior: 'instant' }); window.scrollBy({ top: -300, behavior: 'instant' }); });
      const box = await second.boundingBox();
      await evidence(page, `hd01-${name}-${look}`, { clip: { x: box.x - 12, y: Math.max(0, box.y - 190), width: box.width + 24, height: 400 } });
    }

    await choose('envelope', 'none');   // «Καμία» never changes
    await expect(page.locator('.inbox-noenvelope[class*=" season-"]')).toHaveCount(0);
    await choose('envelope', 'airmail');

    await choose('season', 'off');   // at once, and kept after a reload
    await expect(decorated).toHaveCount(0);
    await page.reload();
    await expect(page.locator('.inbox-envelope').first()).toBeVisible();
    await expect(decorated).toHaveCount(0);
    await page.locator('#page-prefs').click();
    await expect(page.locator('[data-preference="season"][data-value="off"]')).toHaveAttribute('aria-pressed', 'true');
    await evidence(page, `hd01-${name}-menu-off`, { clip: await page.locator('.page-prefs-menu').boundingBox() });
    await choose('season', 'on');
    await expect(page.locator(`.inbox-envelope.season-${name}`).first()).toBeVisible();

    // the administrator's setting: nobody sees it, no switch
    await setSetting(page, 'inboxSeasonal', '0');
    await openInbox(page);
    await expect(page.locator('.inbox-envelope').first()).toBeVisible();
    await expect(decorated).toHaveCount(0);
    await page.locator('#page-prefs').click();
    await expect(page.locator('.page-prefs-menu')).toContainText('Εμφάνιση των e-mail');
    await expect(page.locator('[data-preference="season"]')).toHaveCount(0);
  } finally {
    await setSetting(page, 'inboxSeasonal', previousSeasonal ?? '1');
    await post(page, 'season', 'on');   // any page of the app has the token; outside a period this is refused, harmlessly
    await post(page, 'envelope', null);
    await setSetting(page, 'emailNumFetch', previousCount);
  }
});

// HD02 (owner, 2026-12-22): the same touch on the inbox's list and pane (the forms have their envelope), and on the list of protocols
test('the holiday touch on every pane and on the list of protocols moves nothing (HD02)', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 900 });
  await login(page, 'admin');
  const previousSeasonal = await setSetting(page, 'inboxSeasonal', '1');
  const box = (selector) => page.locator(selector).first().evaluate((el) => { const r = el.getBoundingClientRect(); return [r.width, r.height].map(Math.round); });
  const line = (selector) => page.locator(selector).first().evaluate((el) => getComputedStyle(el).backgroundImage);
  // the three seasons by changing the class: the server draws the one of today's date
  const seasons = async (name, clip) => {
    let now = await page.evaluate(() => document.querySelector('[class*="season-line-"]').className.match(/season-line-(\w+)/)[1]);
    for (const next of ['christmas', 'easter', 'summer']) {
      await page.evaluate(([a, b]) => document.querySelectorAll(`[class*="season-"]`).forEach((el) => { el.className = el.className.replaceAll(a, b); }), [now, next]);
      now = next;
      await evidence(page, `hd02-${name}-${next}`, { clip });
    }
  };
  try {
    await page.goto('/home/list');
    if (!(await page.locator('.list-head[class*="season-line-"]').count())) {
      test.info().annotations.push({ type: 'period', description: 'none today' });
      return;
    }
    // the list of protocols: off and on under its own ⚙, at once; the head keeps its size
    const head = await box('.list-head');
    expect(await line('.list-head')).toContain('gradient');
    await page.locator('#page-prefs').click();
    await page.locator('[data-preference="season"][data-value="off"]').click();
    await expect(page.locator('.list-head[class*="season-line-"], #list-title .season-pic')).toHaveCount(0);
    expect(await box('.list-head')).toEqual(head);
    await page.locator('[data-preference="season"][data-value="on"]').click();
    await expect(page.locator('#list-title .season-pic')).toHaveCount(1);
    await page.keyboard.press('Escape');
    await page.emulateMedia({ media: 'print' });
    expect(await line('.list-head')).toBe('none');
    await expect(page.locator('#list-title .season-pic')).toBeHidden();
    await page.emulateMedia({ media: 'screen' });
    await seasons('list', { x: 0, y: 0, width: 1920, height: 520 });

    await openInbox(page);
    await post(page, 'envelope', 'airmail');
    await post(page, 'inboxMail', 'beside');
    await openInbox(page);
    const parts = ['.inbox-sidebar > :first-child', '.inbox-pane-head'];
    const sizes = [];
    for (const part of parts) {
      expect(await line(part), part).toContain('gradient');
      sizes.push(await box(part));
    }
    await expect(page.locator('.inbox-pane-head .season-pic').first()).toBeVisible();
    await seasons('inbox', { x: 0, y: 0, width: 1920, height: 520 });
    await post(page, 'season', 'off');
    await openInbox(page);
    await expect(page.locator('[class*="season-line-"]')).toHaveCount(0);
    for (const [i, part] of parts.entries()) expect(await box(part), part).toEqual(sizes[i]);
  } finally {
    await setSetting(page, 'inboxSeasonal', previousSeasonal ?? '1');
    await post(page, 'season', 'on');
    await post(page, 'envelope', null);
    await post(page, 'inboxMail', 'below');
  }
});

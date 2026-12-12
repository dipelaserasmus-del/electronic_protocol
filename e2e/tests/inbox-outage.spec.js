// R5zj (owner, 2026-12-12): the mail server is silent for hours about once a week. The mock mail server is really frozen
// here (docker pause: it accepts connections and never answers), as the organisation's is on such a day.
// Runs where the tests can reach Docker: CI, E2E_HOST_NODE=1. On another stack: E2E_APP_CONTAINER, E2E_MAIL_CONTAINER,
// E2E_APP_USER. It leaves both the settings and the mail server as they were.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const { login, evidence, setSetting, openInbox } = require('./helpers');

const APP = process.env.E2E_APP_CONTAINER || 'ep-dev-app';
const MAIL = process.env.E2E_MAIL_CONTAINER || 'ep-dev-imap';
const USER = process.env.E2E_APP_USER || 'www-data';

const docker = (...args) => execFileSync('docker', args, { encoding: 'utf8', timeout: 120000 });
/** one run of the background download now, as the scheduler does every minute */
const sync = () => docker('exec', '-u', USER, APP, 'php', 'artisan', 'inbox:sync', '--now');

/** a part of the page that may be taller than the window */
const whole = (part) => part.evaluate((el) => {
  const r = el.getBoundingClientRect();
  return { fullPage: true, clip: { x: r.x + window.scrollX, y: r.y + window.scrollY, width: r.width, height: r.height } };
});

let reachable = true;
try {
  docker('inspect', APP, MAIL);
} catch {
  reachable = false;
}

test.describe('the mail server does not answer', () => {
  test.skip(!reachable, 'needs Docker, to freeze the mock mail server (CI has it)');
  let frozen = false;
  const freeze = () => { docker('pause', MAIL); frozen = true; };
  const thaw = () => { if (frozen) docker('unpause', MAIL); frozen = false; };
  test.afterEach(() => thaw());

  test('every page of the inbox opens at once from the background download (R5zj)', async ({ page, browser }) => {
    test.setTimeout(240000);
    await login(page, 'admin');
    const before = {};
    for (const [name, value] of [['emailNumFetch', '3'], ['imapTimeout', '30'], ['inboxPreload', '1']]) before[name] = await setSetting(page, name, value);
    try {
      await expect(page.locator('#part-offline-notice')).toContainText('κλειστή από προεπιλογή');
      expect(sync()).toContain('ok');
      await page.goto('/settings?section=inbox');
      await expect(page.locator('#inbox-sync-facts')).toContainText('έχουν κατέβει όλα');
      await evidence(page, 'r5zj-settings', await whole(page.locator('#part-offline-notice')));
      await evidence(page, 'r5zj-status', await whole(page.locator('#inbox-sync-status')));

      freeze();
      expect(sync()).toContain('failed');   // the next check finds out (30 s)

      const writer = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
      await login(writer, 'writer');
      const started = Date.now();
      await writer.goto('/inbox');
      await expect(writer.locator('article.inbox-message')).toHaveCount(3);
      await expect(writer.locator('#inbox-connecting')).toHaveCount(0);
      await expect(writer.locator('#inbox-silent')).toContainText('δεν απαντά από τις');
      const first = await writer.locator('article.inbox-message').first().getAttribute('id');
      await evidence(writer, 'r5zj-outage');
      await writer.locator('[data-pager="side-next"]').click();
      await expect(writer.locator('.inbox-sidebar-pager')).toContainText('Σελίδα 2 από');
      await expect(writer.locator('article.inbox-message').first()).not.toHaveAttribute('id', first);
      await expect(writer.locator('article.inbox-message')).toHaveCount(3);
      expect(Date.now() - started).toBeLessThan(15000);   // the mail server would have taken 30 s for each
      await evidence(writer, 'r5zj-outage-page-2');

      thaw();
      await expect.poll(() => sync(), { timeout: 60000 }).toContain('ok');
      await writer.reload();
      await expect(writer.locator('#inbox-silent')).toHaveCount(0);
      await writer.context().close();
    } finally {
      thaw();
      for (const name of ['inboxPreload', 'imapTimeout', 'emailNumFetch']) await setSetting(page, name, before[name]);
    }
    await openInbox(page);   // off again: the page asks the server, as before
    await expect(page.locator('[data-inbox-state]')).toHaveAttribute('data-inbox-state', 'ready');
  });
});

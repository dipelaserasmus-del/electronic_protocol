// R5zj (owner, 2026-12-12): the mail server is silent for hours about once a week. The mock mail server is really frozen
// here (docker pause: it accepts connections and never answers), as the organisation's is on such a day.
// Runs where the tests can reach Docker: CI, E2E_HOST_NODE=1. On another stack: E2E_APP_CONTAINER, E2E_MAIL_CONTAINER,
// E2E_APP_USER. It leaves both the settings and the mail server as they were.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const { login, evidence, setSetting, openInbox } = require('./helpers');

// R5zk: and a whole such day: two users register and read e-mails with the server frozen; it comes back, all are moved

const APP = process.env.E2E_APP_CONTAINER || 'ep-dev-app';
const MAIL = process.env.E2E_MAIL_CONTAINER || 'ep-dev-imap';
const USER = process.env.E2E_APP_USER || 'www-data';

const docker = (...args) => execFileSync('docker', args, { encoding: 'utf8', timeout: 120000 });
/** one run of the background download now, as the scheduler does every minute */
const sync = () => docker('exec', '-u', USER, APP, 'php', 'artisan', 'inbox:sync', '--now');

/** a part of the page that may be taller than the window */
const whole = (part) => part.evaluate((el) => {
  window.scrollTo({ top: 0, behavior: 'instant' });   // the top bar stays at the top of the page, not over the part
  const r = el.getBoundingClientRect();
  return { fullPage: true, clip: { x: r.x + window.scrollX, y: r.y + window.scrollY, width: r.width, height: r.height } };
});

/** an e-mail of this test's own, through the mock server's SMTP: the other tests' e-mails stay where they are */
const deliver = (subject) => docker('exec', APP, 'php', '-r', `
  $s = fsockopen($argv[1], 3025, $n, $e, 10) ?: exit(1);
  $say = function (?string $line) use ($s) { if ($line !== null) fwrite($s, $line."\r\n"); do { $a = fgets($s); } while ($a !== false && ($a[3] ?? "") === "-"); };
  $say(null);
  foreach (["EHLO test", "MAIL FROM:<sender@school.example.test>", "RCPT TO:<protocol@school.test>", "DATA"] as $c) $say($c);
  $say("From: Sender <sender@school.example.test>\r\nTo: protocol@school.test\r\nSubject: ".$argv[2]."\r\nDate: ".date("r")."\r\nMessage-ID: <".uniqid()."@school.example.test>\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nText of ".$argv[2]."\r\n.");
  $say("QUIT");`, MAIL, subject);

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
      await expect(page.locator('#part-offline-notice')).toContainText('κλειστές από προεπιλογή');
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

  test('a day without the mail server: registered once, moved when it answers (R5zk)', async ({ page, browser }) => {
    test.setTimeout(300000);
    const mark = `R5zk ${Date.now()}`;
    const names = [`${mark} A`, `${mark} B`, `${mark} C`];
    for (const name of names) deliver(name);
    await login(page, 'admin');
    const before = {};
    for (const [name, value] of [['emailNumFetch', '4'], ['emailFetchOrderDesc', '1'], ['imapTimeout', '30'], ['inboxPreload', '1'], ['inboxMoveLater', '1']]) before[name] = await setSetting(page, name, value);
    const user = async (name) => {
      const p = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
      await login(p, name);
      await p.goto('/inbox');
      for (const n of names) await expect(card(p, n)).toHaveCount(1);
      return p;
    };
    const card = (p, name) => p.locator('article.inbox-message', { hasText: name });
    const register = async (p, name, folder = 0) => {
      const message = card(p, name);
      const uid = await message.getAttribute('data-uid');
      await message.locator(`#f-${uid}-fakelos`).click();
      await message.locator(`#folder-list-${uid} li[role=option]`).nth(folder).click();
      await message.locator('[data-action="register"]').click();
      const done = message.locator('.inbox-done');
      const anyway = message.locator('[data-action="register-anyway"]');   // sent in the same second: «similar» (R5d)
      await expect(done.or(anyway)).toBeVisible();
      if (await anyway.isVisible()) await anyway.click();
      await expect(done).toBeVisible();
      return message;
    };
    let one, two;
    try {
      await evidence(page, 'r5zk-settings', await whole(page.locator('#part-offline-notice')));
      expect(sync()).toContain('inbox:sync: ok');
      freeze();
      one = await user('writer');
      two = await user('anathetis');   // the same page, open before anything is registered

      const started = Date.now();
      const first = await register(one, names[0]);
      await expect(first).toContainText('Καταχωρίστηκε με αριθμό');
      await expect(first.locator('.inbox-move-pending')).toBeVisible();
      await first.scrollIntoViewIfNeeded();
      await evidence(one, 'r5zk-registered');
      // the same e-mail, from the other user's older page, with another folder (owner, 2026-12-16: Φ10 against Φ1)
      const same = await register(two, names[0], 1);
      // R5zm: amber, by whom, and the folder they had chosen, which was not saved
      await expect(same).toContainText('Η φόρμα σας ΔΕΝ καταχωρίστηκε');
      await expect(same.locator('.inbox-done-lost')).toContainText('από τον χρήστη');
      await expect(same.locator('.inbox-lost-fields')).toContainText('Φάκελος');
      await same.scrollIntoViewIfNeeded();
      await evidence(two, 'r5zm-not-saved');   // R5zk's picture was «r5zk-second-user»
      await register(two, names[1]);
      await card(one, names[2]).locator('[data-action="mark-read"]').click();
      await expect(card(one, names[2]).locator('.inbox-done')).toContainText('Σημειώθηκε ως αναγνωσμένο');
      expect(Date.now() - started).toBeLessThan(28000);   // nobody waited for the mail server (30 s each time)

      // opened again, still without the server: done, not new
      await one.reload();
      for (const name of names) await expect(card(one, name).locator('.inbox-move-pending')).toBeVisible();
      expect(sync()).toContain('moves: failed');
      await page.goto('/settings?section=inbox');
      await expect(page.locator('#inbox-moves li', { hasText: mark })).toHaveCount(3);
      await expect(page.locator('#inbox-moves-silent')).toBeVisible();
      await evidence(page, 'r5zk-waiting', await whole(page.locator('#inbox-sync-status')));

      thaw();
      await expect.poll(() => sync(), { timeout: 90000, intervals: [2000] }).toContain('moves: ok');
      await one.reload();
      await expect(one.locator('article.inbox-message').first()).toBeVisible();
      for (const name of names) await expect(card(one, name)).toHaveCount(0);
      await page.reload();
      await expect(page.locator('#inbox-moves')).toHaveCount(0);
      await page.goto('/home/list');
      await expect(page.locator('main')).toContainText(names[1]);
    } finally {
      thaw();
      await one?.context().close();
      await two?.context().close();
      for (const name of ['inboxMoveLater', 'inboxPreload', 'imapTimeout', 'emailFetchOrderDesc', 'emailNumFetch']) await setSetting(page, name, before[name]);
    }
  });
});

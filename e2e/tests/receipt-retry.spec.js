// R5zl (owner, 2026-12-12): the outgoing mail server does not answer: the receipts are sent later by the scheduler. The
// mock server (Mailpit) is really frozen here (docker pause: it accepts connections and never answers).
// Runs where the tests can reach Docker, as inbox-outage.spec.js. It leaves the setting and the server as they were.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const { login, evidence, setSetting, fillProtocol, saveProtocol, notice } = require('./helpers');

const APP = process.env.E2E_APP_CONTAINER || 'ep-dev-app';
const SMTP = process.env.E2E_SMTP_CONTAINER || 'ep-dev-mailpit';
const USER = process.env.E2E_APP_USER || 'www-data';
const docker = (...args) => execFileSync('docker', args, { encoding: 'utf8', timeout: 150000 });
const artisan = (...args) => docker('exec', '-u', USER, APP, 'php', 'artisan', ...args);

let reachable = true;
try {
  docker('inspect', APP, SMTP);
} catch {
  reachable = false;
}

test.describe('the outgoing mail server does not answer', () => {
  test.skip(!reachable, 'needs Docker, to freeze the mock mail server (CI has it)');
  let frozen = false;
  const thaw = () => { if (frozen) docker('unpause', SMTP); frozen = false; };
  test.afterEach(() => thaw());

  test('receipts wait and are sent once when it answers (R5zl)', async ({ page, baseURL, request }) => {
    test.setTimeout(240000);
    const stamp = Date.now();
    const to = ['a', 'b'].map((x) => `r5zl-${x}-${stamp}@example.test`);
    const url = new URL(process.env.MAILPIT_URL || baseURL);
    if (! process.env.MAILPIT_URL) url.port = '8025';
    const received = async (address) => (await (await request.get(`${url.origin}/api/v1/search?query=${encodeURIComponent(`to:${address}`)}`)).json()).messages.length;
    const register = async (address, name) => {
      await page.goto('/home');
      await fillProtocol(page, { fakelos: 'first', thema: `R5zl ${name} ${stamp}`, in_num: `Φ.${name}${stamp % 10000}`, in_date: '03/01/2025',
        in_topos_ekdosis: 'Δοκιμή', in_arxi_ekdosis: 'Διεύθυνση Δοκιμής', in_paraliptis: 'Διευθυντής' });
      if (await page.locator('#f-reply_to_email').isHidden()) await page.locator('legend .section-toggle', { hasText: 'Απόδειξη παραλαβής' }).click();
      await page.locator('#f-reply_to_email').fill(address);
      await page.locator('#f-reply_to_email').press('Tab');
      const started = Date.now();
      await saveProtocol(page);
      return Date.now() - started;
    };

    await login(page, 'admin');
    const before = await setSetting(page, 'receiptRetry', '1');
    try {
      await evidence(page, 'r5zl-settings', { fullPage: true });
      artisan('tinker', '--execute', 'App\\Support\\SchedulerHeartbeat::beat();');   // CI's scheduler does; a bare stack has none
      docker('pause', SMTP);
      frozen = true;

      await register(to[0], 'A');
      expect(await notice(page)).toContain('Θα σταλεί αυτόματα');
      await evidence(page, 'r5zl-saved');
      const first = page.url();
      expect(await register(to[1], 'B')).toBeLessThan(9000);   // the silent server is not asked again (10 s)
      expect(await notice(page)).toContain('Θα σταλεί αυτόματα');
      await expect(page.locator('.receipt-waiting')).toContainText(to[1]);

      await page.goto('/settings?section=notifications');
      await expect(page.locator('#receipt-retries li', { hasText: `${stamp}` })).toHaveCount(2);
      await evidence(page, 'r5zl-waiting', { fullPage: true });

      thaw();
      await expect.poll(async () => {
        artisan('receipts:retry', '--now');
        return [await received(to[0]), await received(to[1])];
      }, { timeout: 120000, intervals: [2000] }).toEqual([1, 1]);
      artisan('receipts:retry', '--now');
      expect([await received(to[0]), await received(to[1])]).toEqual([1, 1]);   // once

      await page.reload();
      await expect(page.locator('#receipt-retries li', { hasText: `${stamp}` })).toHaveCount(0);
      await page.goto(first);
      await expect(page.locator('#f-paratiriseis')).toHaveValue(new RegExp(`απόδειξη παραλαβής σε ${to[0]}`));
      await expect(page.locator('.receipt-waiting')).toHaveCount(0);
    } finally {
      thaw();
      await setSetting(page, 'receiptRetry', before);
    }
  });
});

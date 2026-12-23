// FR04: the outbox of forwarded e-mails: its settings only while forwarding is on; one taken back with «Αναίρεση», one sent by the
// scheduler to three people who do not see each other, with one copy in the (mock) mailbox's sent folder; turned off with one waiting,
// the administrator is asked. Runs where the tests can reach Docker (as receipt-retry.spec.js): the outbox is filled there. Invented addresses.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const { login, evidence } = require('./helpers');

const APP = process.env.E2E_APP_CONTAINER || 'ep-dev-app';
const USER = process.env.E2E_APP_USER || 'www-data';
const docker = (...args) => execFileSync('docker', args, { encoding: 'utf8', timeout: 150000 });
const artisan = (...args) => docker('exec', '-u', USER, '-e', 'HOME=/tmp', APP, 'php', 'artisan', ...args);
const php = (code) => artisan('tinker', `--execute=${code}`);

let reachable = true;
try {
  docker('inspect', APP);
} catch {
  reachable = false;
}

async function mode(page, value) {
  await page.goto('/settings?section=contacts');
  await page.locator('#s-contactsMode').selectOption(value);
  await page.locator('#settings-save').click();
}

const saved = (page) => expect(page.locator('.toast', { hasText: /Αποθηκεύτηκαν|Καμία αλλαγή/ }).first()).toBeVisible();

test('the settings of forwarding are shown only while it is chosen (FR04)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/settings?section=contacts');
  await page.locator('#s-contactsMode').selectOption('contacts');
  await expect(page.locator('#s-forwardPerHour')).toBeHidden();
  await page.locator('#s-contactsMode').selectOption('forwarding');
  await expect(page.locator('#s-forwardPerHour')).toBeVisible();
  await expect(page.locator('#s-forwardUndoSeconds')).toHaveValue('60');
  await evidence(page, 'fr04-settings', { fullPage: true });
  // nothing was saved: still off
  await page.goto('/home/list');
  await expect(page.locator('a[href$="/forwards"]')).toHaveCount(0);
});

test.describe('the outbox', () => {
  test.skip(!reachable, 'needs Docker, to fill the outbox (CI has it)');

  test('taken back, sent in the background, and asked about when turned off (FR04)', async ({ page, baseURL, request }) => {
    test.setTimeout(240000);
    const stamp = Date.now();
    const url = new URL(process.env.MAILPIT_URL || baseURL);
    if (!process.env.MAILPIT_URL) url.port = '8025';
    const add = (subject, to) => php(`$raw = "From: Sxoleio <s@example.test>\\r\\nSubject: ${subject}\\r\\nMessage-ID: <${subject}-${stamp}@example.test>\\r\\nContent-Type: text/plain; charset=utf-8\\r\\n\\r\\nKeimeno\\r\\n";`
      + `App\\Services\\Forwarding\\Outbox::add(App\\Models\\User::where('username', 'admin')->first(), $raw, '${subject} ${stamp}', [${to.map((a) => `['address' => '${a}', 'name' => 'Σχολείο ${a.slice(5, 6)}']`).join(',')}], ['groups' => ['Όλα τα σχολεία']]);`);

    await login(page, 'admin');
    await mode(page, 'forwarding');
    await saved(page);
    try {
      artisan('schedule:test', '--name=scheduler-heartbeat');   // CI's scheduler does; a bare stack has none
      php("$c = Webklex\\IMAP\\Facades\\Client::account('default'); $c->connect(); if (! $c->getFolderByPath('INBOX.Sent', true, true)) { $c->createFolder('INBOX.Sent', false); }");
      add('Λάθος', [`fr04-x-${stamp}@example.test`]);
      const people = ['a', 'b', 'c'].map((x) => `fr04-${x}-${stamp}@example.test`);
      add('Εγκύκλιος', people);

      await page.goto('/forwards');
      const row = (subject) => page.locator('li[data-forward]', { hasText: `${subject} ${stamp}` });
      await expect(row('Εγκύκλιος')).toContainText('Όλα τα σχολεία · 3 παραλήπτες');
      await evidence(page, 'fr04-waiting');
      await row('Λάθος').locator('.forward-cancel').click();
      await expect(row('Λάθος')).toContainText('ακυρώθηκε για 1');
      php("App\\Models\\Forward::query()->update(['send_after' => now()]);");   // not a minute of waiting here (ForwardOutboxTest checks it)

      const received = async (to) => (await (await request.get(`${url.origin}/api/v1/search?query=${encodeURIComponent(`subject:"${stamp}" ${to}`)}`)).json()).messages;
      await expect(async () => {
        artisan('forwards:send');
        await page.reload();
        await expect(row('Εγκύκλιος')).toContainText('στάλθηκε σε 3', { timeout: 1000 });
      }).toPass({ timeout: 150000, intervals: [5000] });
      const mails = await received('');
      expect(mails.map((m) => m.Subject)).toEqual([`Εγκύκλιος ${stamp}`]);
      expect(mails[0].To.map((t) => t.Address)).toEqual(['protocol@school.test']);   // they do not see each other
      expect(php(`$m = app(App\\Services\\Mail\\MailboxConnector::class)->open('default', 'INBOX.Sent'); $f = App\\Models\\Forward::where('subject', 'Εγκύκλιος ${stamp}')->first(); echo 'copies:'.count($m->findByMessageId(App\\Services\\Forwarding\\ForwardMessage::messageId($f->token))).':'.$f->copy;`)).toContain('copies:1:done');
      await row('Εγκύκλιος').locator('.forward-people').click();
      await expect(row('Εγκύκλιος').locator('.forward-recipients li')).toHaveCount(3);
      await evidence(page, 'fr04-sent');

      add('Τελευταίο', [`fr04-y-${stamp}@example.test`]);
      await mode(page, '0');
      await expect(page.locator('#forwards-left')).toContainText('Περιμένει να σταλεί μία προώθηση');
      await evidence(page, 'fr04-turned-off', { fullPage: true });
      await page.locator('#forwards-left-cancel').click();
      await saved(page);
      expect((await page.goto('/forwards')).status()).toBe(404);
      expect(await received('')).toHaveLength(1);
    } finally {
      await mode(page, '0');
      if (await page.locator('#forwards-left-cancel').isVisible().catch(() => false)) await page.locator('#forwards-left-cancel').click();
      await saved(page);
    }
  });
});

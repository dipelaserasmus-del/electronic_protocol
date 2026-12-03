// S06 (owner, 2026-12-03): two-step sign-in with a 6-digit code from an authenticator app. The administrator turns the
// setting on and requires it for a user; the user sets it up (QR / key) and signs in with codes; the computer may be
// remembered; the administrator resets it when the phone is lost. The codes are computed here from the page's key (TOTP).
const crypto = require('crypto');
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting } = require('./helpers');

/** RFC 6238 code of a base32 key for the 30-second step `offset` steps from now (the app accepts ±1) */
function totp(base32, offset = 0) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of base32.replace(/[\s=]/g, '').toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, '0');
  const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 1000 / 30) + offset));
  const h = crypto.createHmac('sha1', key).update(counter).digest();
  const o = h[h.length - 1] & 0xf;
  return String(((h.readUInt32BE(o) & 0x7fffffff) % 1000000)).padStart(6, '0');
}

async function signIn(page, username, password) {
  await page.goto('/login');
  await page.fill('input[name=username]', username);
  await page.fill('input[name=password]', password);
  await page.click('#login-form button[type=submit]');
}

test('two-step sign-in: required by the administrator, set up, used, remembered, reset (S06)', async ({ page, browser }) => {
  const username = `s06${Date.now()}`;
  await login(page, 'admin');
  const previous = await setSetting(page, 'twoFactor', '1');
  await evidence(page, 's06-setting', { clip: { x: 0, y: 0, width: 1440, height: 720 } });
  const other = await browser.newContext();
  try {
    // the administrator adds a user and requires the code
    await page.goto('/users');
    await page.locator('#user-new').click();
    await page.locator('#f-name').fill('Δοκιμαστικός Χρήστης S06');
    await page.locator('#f-username').fill(username);
    await page.locator('#f-email').fill(`${username}@example.org`);
    await page.locator('#f-role_id').selectOption({ label: 'Συγγραφέας' });
    await page.locator('#f-password').fill('s06-secret');
    await page.locator('#f-password_confirmation').fill('s06-secret');
    await page.locator('#f-two-factor-required').check();
    await evidence(page, 's06-user-required');
    await page.locator('#user-save').click();
    await expect(page.locator('#app-toasts .toast')).toContainText('προστέθηκε');

    // the user: the password leads to the set-up, nowhere else
    const theirs = await other.newPage();
    await signIn(theirs, username, 's06-secret');
    await expect(theirs).toHaveURL(/\/two-factor\/setup/);
    await expect(theirs.locator('#nav-user')).toHaveCount(0);
    await theirs.goto('/home/list');
    await expect(theirs).toHaveURL(/\/two-factor\/setup/);
    await expect(theirs.locator('#two-factor-qr svg')).toBeVisible();
    const key = (await theirs.locator('#two-factor-key').innerText()).trim();
    await evidence(theirs, 's06-setup');

    await theirs.fill('#code', '000000');
    await theirs.click('#two-factor-setup-form button[type=submit]');
    await expect(theirs.locator('#code')).toHaveClass(/is-invalid/);
    await theirs.fill('#code', totp(key));
    await Promise.all([theirs.waitForURL(/\/home/), theirs.click('#two-factor-setup-form button[type=submit]')]);
    await expect(theirs.locator('#nav-user')).toBeVisible();

    // next sign-in: the code page; a wrong code is refused; the right one, remembered for 5 days
    await theirs.locator('#nav-user').click();
    await theirs.getByRole('button', { name: 'Έξοδος' }).click();
    await signIn(theirs, username, 's06-secret');
    await expect(theirs).toHaveURL(/\/two-factor$/);
    await expect(theirs.locator('#two-factor-card h1')).toHaveText('Έλεγχος δύο βημάτων');
    await evidence(theirs, 's06-challenge', { clip: { x: 0, y: 0, width: 1440, height: 720 } });
    await theirs.fill('#code', '123456' === totp(key) ? '654321' : '123456');
    await theirs.click('#two-factor-form button[type=submit]');
    await expect(theirs.locator('#two-factor-form .invalid-feedback')).toContainText('δεν είναι σωστός');
    await evidence(theirs, 's06-challenge-wrong', { clip: { x: 0, y: 0, width: 1440, height: 720 } });
    await theirs.fill('#code', totp(key, 1));   // the set-up used this step's code: the next one is accepted
    await theirs.check('#remember_device');
    await Promise.all([theirs.waitForURL(/\/home/), theirs.click('#two-factor-form button[type=submit]')]);

    // the remembered computer: the password alone is enough now
    await theirs.locator('#nav-user').click();
    await expect(theirs.locator('#user-menu-two-factor')).toBeVisible();
    await theirs.getByRole('button', { name: 'Έξοδος' }).click();
    await signIn(theirs, username, 's06-secret');
    await expect(theirs).toHaveURL(/\/home/);

    // the user's own page: required, so it cannot be turned off there
    await theirs.goto('/account/two-factor');
    await expect(theirs.locator('#two-factor-settings')).toContainText('υποχρεωτικό');
    await evidence(theirs, 's06-own-page', { clip: { x: 0, y: 0, width: 1440, height: 640 } });

    // the administrator: the 2FA badge, and the reset for a lost phone
    await page.goto('/users');
    await page.locator('#user-search').fill(username);
    const row = page.locator(`.user-row[data-username="${username}"]`);
    await expect(row).toContainText('2FA');
    await row.getByRole('button', { name: 'Επεξεργασία' }).click();
    await expect(page.locator('#two-factor-status')).toBeVisible();
    await evidence(page, 's06-user-reset');
    await page.locator('#two-factor-reset').click();
    await page.locator('[data-confirm-yes]').click();
    await expect(page.locator('#app-toasts .toast').last()).toContainText('επαναφέρθηκε');

    // the remembered computer no longer counts: the next sign-in sets it up again
    await theirs.locator('#nav-user').click();
    await theirs.getByRole('button', { name: 'Έξοδος' }).click();
    await signIn(theirs, username, 's06-secret');
    await expect(theirs).toHaveURL(/\/two-factor\/setup/);
  } finally {
    await other.close();
    await setSetting(page, 'twoFactor', previous);
  }
});

test('off by default: no code is asked and the menu has no 2FA item (S06)', async ({ page }) => {
  await login(page, 'writer');
  await page.locator('#nav-user').click();
  await expect(page.locator('#user-menu-two-factor')).toHaveCount(0);
});

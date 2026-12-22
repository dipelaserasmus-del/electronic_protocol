// R5zu (owner, 2026-12-22): Περίληψη from an e-mail: up to 1,000 characters, also from an HTML-only one, with a long list of
// recipients in the forwarded message's header shortened; the list's detailed view shows a few lines of it. Invented e-mail.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol } = require('./helpers');

test('a forwarded HTML-only e-mail gives a readable summary; a few lines of it in the list (R5zu)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/home');
  const thema = `R5zu εγκύκλιος ${Date.now()}`;
  const to = Array.from({ length: 40 }, (_, i) => `${i + 1}ο Σχολείο Δοκιμών &lt;<a href="mailto:s${i + 1}@example.test">s${i + 1}@example.test</a>&gt;`).join(', ');
  const body = '<style>p { margin: 0 }</style><p>Σας προωθούμε την εγκύκλιο για τις δικές σας ενέργειες.</p><br>'
    + '<div>---------- Forwarded message ---------<br>From: <b>Διεύθυνση Δοκιμών</b> &lt;d@example.test&gt;<br>Date: Δευ 7 Δεκ 2026 στις 9:15 π.μ.<br>'
    + `Subject: Εγκύκλιος<br>To: ${to}<br></div><br><p>Καλημέρα σας,</p>` + '<p>σας ενημερώνουμε για τη διαδικασία και τις προθεσμίες της εκδρομής.</p>'.repeat(20);
  const eml = `From: Tester <tester@example.test>\r\nTo: protocol@school.test\r\nDate: Mon, 07 Dec 2026 10:00:00 +0200\r\nSubject: =?UTF-8?B?${Buffer.from(thema).toString('base64')}?=\r\n`
    + `MIME-Version: 1.0\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n${Buffer.from(body).toString('base64').replace(/.{76}/g, '$&\r\n')}\r\n`;
  await page.setInputFiles('#f-uploads', { name: 'Εγκύκλιος.eml', mimeType: 'message/rfc822', buffer: Buffer.from(eml) });
  const summary = page.locator('#f-in_perilipsi');
  await expect(summary).toHaveValue(/^Σας προωθούμε την εγκύκλιο/);
  const value = await summary.inputValue();
  expect(value).toContain('From: Διεύθυνση Δοκιμών <d@example.test>\nDate: Δευ 7 Δεκ 2026 στις 9:15 π.μ.\nSubject: Εγκύκλιος\n'
    + 'To: 1ο Σχολείο Δοκιμών <s1@example.test>, 2ο Σχολείο Δοκιμών <s2@example.test> … και άλλοι 38\n');
  expect(value).toContain('Καλημέρα σας,');
  expect(value.endsWith('…')).toBe(true);
  expect(value.length).toBeLessThanOrEqual(1000);
  await summary.evaluate((el) => { el.style.height = '24rem'; el.scrollIntoView({ block: 'center', behavior: 'instant' }); });
  await page.waitForTimeout(400);
  await evidence(page, 'r5zu-summary');

  await fillProtocol(page, { thema, fakelos: 'first' });
  await saveProtocol(page);
  await page.goto('/home/list');
  await page.locator('#list-detailed').check();
  const shown = page.locator('.protocol-row', { hasText: thema }).locator('.summary-clamp');
  await expect(shown).toContainText('Περίληψη εισ.:');
  const lines = await shown.evaluate((el) => el.clientHeight / parseFloat(getComputedStyle(el).lineHeight));
  expect(lines).toBeLessThan(4.2);
  expect(await shown.evaluate((el) => el.scrollHeight > el.clientHeight)).toBe(true);
  await evidence(page, 'r5zu-list');
});

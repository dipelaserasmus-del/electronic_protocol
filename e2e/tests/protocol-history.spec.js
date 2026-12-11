// X03 (owner, 2026-12-10): «Τελευταία αλλαγή» on the protocol page opens the protocol's history in a popover below it,
// for Διαχειριστής and Υπεύθυνος Πρωτοκόλλου only. X04 (owner, 2026-12-11): a small light timeline at 12px, closed until
// clicked, floating over the page, without a link (the «Ιστορικό» button beside it has the whole history).
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol } = require('./helpers');

async function as(page, username) {
  await page.context().clearCookies();
  await login(page, username);
}

test('the history under «Τελευταία αλλαγή»: by click, keyboard and per role (X03)', async ({ page }) => {
  const stamp = Date.now();
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { thema: `X03 ιστορικό ${stamp}`, fakelos: 'first' });
  await saveProtocol(page);
  const address = page.url();
  // one change, so the history has two entries
  await fillProtocol(page, { thema: `X03 ιστορικό ${stamp} αλλαγμένο` });
  await saveProtocol(page);

  const trigger = page.locator('.protocol-history-trigger');
  const pop = page.locator('#protocol-history-pop');
  await expect(trigger).toContainText('Τελευταία αλλαγή');
  await expect(pop).toBeHidden();   // X04: closed until the line is clicked
  const before = await page.locator('#f-thema').boundingBox();
  await trigger.click();
  await expect(pop).toBeVisible();
  expect(await page.locator('#f-thema').boundingBox()).toEqual(before);   // X04: it floats, nothing moves
  expect(await pop.evaluate((el) => getComputedStyle(el).fontSize)).toBe('12px');   // X04: small, as the owner chose
  await expect(trigger).toHaveAttribute('aria-expanded', 'true');
  const entries = pop.locator('[data-history-entry]');
  await expect(entries).toHaveCount(2);
  await expect(entries.first()).toHaveAttribute('data-action', 'updated');   // newest first
  await expect(entries.first()).toContainText(`X03 ιστορικό ${stamp} αλλαγμένο`);
  await expect(entries.first()).toContainText(/\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}/);
  await expect(entries.last()).toHaveAttribute('data-action', 'created');
  await expect(pop.locator('[data-history-all]')).toHaveCount(0);   // X04: the «Ιστορικό» button beside it has the whole history
  // review of X03: a re-render of the form (Livewire) while it is open keeps the entries
  const rendered = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
  await page.evaluate(() => window.Livewire.all().find((c) => c.el.closest('#protocol-form') || c.el.querySelector('#protocol-form')).$wire.$refresh());
  await rendered;
  await expect(entries).toHaveCount(2);
  await evidence(page, 'x04-admin-popover', { clip: { x: 640, y: 40, width: 800, height: 560 } });

  // Escape closes it and gives the focus back; Enter opens it again (the keyboard)
  await page.keyboard.press('Escape');
  await expect(pop).toBeHidden();
  await expect(trigger).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(pop).toBeVisible();
  // a click elsewhere closes it, and the form still works (Livewire): the subject field takes typing
  await page.locator('#f-thema').click();
  await expect(pop).toBeHidden();
  await expect(page.locator('#f-thema')).toBeEditable();

  // review of X03: read again at each opening (an attachment renamed or removed writes history, not the protocol)
  await page.keyboard.press('Escape');
  const again = page.waitForRequest((r) => r.url().includes('/protocol-history/'));
  await trigger.click();
  await again;
  // and a redirect (a session that expired: the sign-in page) is not shown as the history
  await page.keyboard.press('Escape');
  await page.route('**/protocol-history/**', (route) => route.fulfill({ status: 302, headers: { location: '/login' } }));
  await trigger.click();
  await expect(pop).toContainText('Το ιστορικό δεν είναι διαθέσιμο');
  await expect(pop.locator('input[name=password]')).toHaveCount(0);
  await page.keyboard.press('Escape');
  await page.unroute('**/protocol-history/**');

  // Υπεύθυνος Πρωτοκόλλου: the same window
  await as(page, 'ypeuthynos');
  await page.goto(address);
  await page.locator('.protocol-history-trigger').click();
  await expect(page.locator('#protocol-history-pop [data-history-entry]')).toHaveCount(2);
  await expect(page.locator('#protocol-history-pop [data-history-all]')).toHaveCount(0);
  await evidence(page, 'x04-manager-popover', { clip: { x: 640, y: 40, width: 800, height: 560 } });

  // a reader sees the line as plain text, and the address answers 403
  await as(page, 'reader');
  await page.goto(address);
  await expect(page.locator('.form-head-changed')).toContainText('Τελευταία αλλαγή');
  await expect(page.locator('.protocol-history-trigger')).toHaveCount(0);
  const id = address.match(/\/home\/(\d+)/)[1];
  const response = await page.request.get(`/protocol-history/${id}`);
  expect(response.status()).toBe(403);
  await evidence(page, 'x04-reader-plain', { clip: { x: 640, y: 40, width: 800, height: 200 } });
});

// R2x (owner, 2026-12-08): «Μετάβαση σε» a protocol number or a date, in the list's upper pager after a separator.
const { test, expect } = require('@playwright/test');
const { login, evidence } = require('./helpers');

// the jump scrolls smoothly (Bootstrap's scroll-behavior): wait until the page stands still before a screenshot
async function settled(page) {
  await page.waitForFunction(() => new Promise(r => { const y = scrollY; setTimeout(() => r(scrollY === y), 150); }));
}

test('go to a protocol number or a date (R2x)', async ({ page }) => {
  await login(page, 'admin');
  // a protocol on page 3 and a date on page 4, read from the list itself (other tests add protocols)
  await page.goto('/home/list?page=3');
  const onThree = page.locator('.protocol-row').nth(4);
  const id = await onThree.getAttribute('data-id');
  const num = (await onThree.locator('a.stretched-link-row').innerText()).split('/')[0].trim();
  await page.goto('/home/list?page=4');
  const day = (await page.locator('.protocol-row').nth(10).locator('td').first().locator('div.small').innerText()).trim().slice(0, 10);

  await page.goto('/home/list');
  await page.evaluate(() => localStorage.removeItem('protocolList.gotoMode'));
  await page.reload();
  const box = page.locator('#pager-top .list-goto');
  await expect(box.locator('.list-goto-separator')).toBeVisible();
  await expect(box.locator('.list-goto-mode')).toHaveText('Αρ.');
  await expect(box.locator('.list-goto-toggle')).toBeHidden();   // the phone's button only
  await expect(page.locator('#pager-bottom .list-goto')).toHaveCount(0);

  // a number: its page, the row in view, lit, its link focused
  await box.locator('#list-goto-number').fill(num);
  await box.locator('#list-goto-number').press('Enter');
  await expect(page.locator('#pager-top .page-item.active')).toHaveText('3');
  const row = page.locator(`.protocol-row[data-id="${id}"]`);
  await expect(row).toHaveClass(/goto-flash/);
  await expect(row).toBeInViewport();
  await expect(row.locator('a.stretched-link-row')).toBeFocused();
  await settled(page);
  await evidence(page, 'r2x-number');

  // a date: the most recent protocol of that day
  await page.evaluate(() => window.scrollTo(0, 0));
  await box.locator('.list-goto-mode').click();
  await box.locator('[data-goto-mode=date]').click();
  await expect(box.locator('#list-goto-date')).toBeFocused();
  await expect(box.locator('[data-date-action=calendar]')).toBeVisible();
  await box.locator('#list-goto-date').fill(day);
  await box.locator('[data-goto-submit]').click();
  await expect(page.locator('#pager-top .page-item.active')).toHaveText('4');
  const lit = page.locator('.protocol-row.goto-flash');
  await expect(lit).toHaveCount(1);
  await expect(lit.locator('td').first()).toContainText(day);
  await expect(lit).toBeInViewport();
  await settled(page);
  await evidence(page, 'r2x-date');

  // the mode stays chosen
  await page.reload();
  await expect(box.locator('.list-goto-mode')).toHaveText('Ημ/νία');
  await expect(box.locator('#list-goto-date')).toBeVisible();
  await expect(box.locator('#list-goto-number')).toBeHidden();

  // a number that doesn't exist: the nearest, said in a message
  await box.locator('.list-goto-mode').click();
  await box.locator('[data-goto-mode=number]').click();
  await box.locator('#list-goto-number').fill('999999');
  await box.locator('#list-goto-number').press('Enter');
  const toast = page.locator('#app-toasts .toast').last();
  await expect(toast).toContainText('Ο αριθμός 999999/');
  await expect(toast).toContainText('δεν υπάρχει· εμφανίζεται ο πλησιέστερος');
  await expect(page.locator('#pager-top .page-item.active')).toHaveText('1');
  await expect(page.locator('.protocol-row.goto-flash')).toHaveCount(1);
  await expect(toast).toBeVisible();
  await settled(page);
  await evidence(page, 'r2x-nearest');

  // an address with ?goto= (the message's «Εμφάνιση στα «Όλα»») jumps once, then leaves the address
  await page.goto(`/home/list?goto=${num}`);
  await expect(row).toHaveClass(/goto-flash/);
  await expect(row).toBeInViewport();
  await expect(page).not.toHaveURL(/goto=/);
});

test('on a phone a «Μετάβαση» button opens the box (R2x)', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page, 'admin');
  await page.goto('/home/list?page=2');
  const onTwo = page.locator('.protocol-row').nth(15);
  const id = await onTwo.getAttribute('data-id');
  const num = (await onTwo.locator('a.stretched-link-row').innerText()).split('/')[0].trim();
  await page.goto('/home/list');
  await page.evaluate(() => localStorage.removeItem('protocolList.gotoMode'));
  await page.reload();

  const box = page.locator('#pager-top .list-goto');
  await expect(box.locator('.list-goto-separator')).toBeHidden();
  await expect(box.locator('#list-goto-form')).toBeHidden();
  await box.locator('.list-goto-toggle').click();
  await expect(box.locator('#list-goto-number')).toBeFocused();
  await box.locator('#list-goto-number').fill(num);
  await evidence(page, 'r2x-phone');
  await box.locator('#list-goto-number').press('Enter');
  await expect(page.locator('#pager-top [data-pager=select]')).toHaveValue('2');
  await expect(page.locator(`.protocol-row[data-id="${id}"]`)).toBeInViewport();
});

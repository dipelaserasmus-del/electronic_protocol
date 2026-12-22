// R7: Εκτύπωση: choose the range, see how many protocols, open the printout (book or attachments), download Excel;
// the receipt of one protocol.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol } = require('./helpers');

test('print page: count, protocol book, Excel, attachments (R7)', async ({ page, context }) => {
  const year = String(new Date().getFullYear());
  await login(page, 'admin');
  await page.goto('/print');
  await expect(page.locator('#p-year')).toHaveValue(year);
  await expect(page.locator('#print-summary')).toContainText('πρωτόκολλ');
  await evidence(page, 'r7-print-page');

  const [book] = await Promise.all([context.waitForEvent('page'), page.locator('#print-open').click()]);
  await book.waitForLoadState();
  await expect(book.locator('.print-head h1')).toContainText(`Πρωτόκολλο έτους ${year}`);
  await expect(book.locator('#protocol-book thead')).toContainText('13, 12');
  await expect(book.locator('#protocol-book .book-row').first()).toBeVisible();
  await book.emulateMedia({ media: 'print' });
  await expect(book.locator('.toolbar')).toBeHidden();
  await evidence(book, 'r7-protocol-book');
  await book.close();

  const [download] = await Promise.all([page.waitForEvent('download'), page.locator('#print-xls').click()]);
  expect(download.suggestedFilename()).toMatch(/πρωτόκολλο έτους \d{4} - \d{8}-\d{6}\.xlsx$/);

  // review of R7: a number typed just before the click is in the printout (the link is built at the click)
  await page.locator('#p-to').fill('3');
  const [quick] = await Promise.all([context.waitForEvent('page'), page.locator('#print-open').click()]);
  expect(quick.url()).toContain('eosnum=3');
  await quick.waitForLoadState();
  await expect(quick.locator('#protocol-book')).toBeVisible();
  expect(await quick.locator('#protocol-book .book-row').count()).toBeLessThanOrEqual(3);   // numbers 1–3 only
  await quick.close();
  await page.locator('#p-to').fill('');

  // a wrong number is said, not guessed
  await page.locator('#p-from').fill('12α');
  await expect(page.locator('#print-summary')).toContainText('Από αριθμό «12α»');
  await page.locator('#p-from').fill('');

  await page.locator('#mode-attachments').click();
  await expect(page.locator('#print-summary')).toContainText('με συνημμένα');
  const [files] = await Promise.all([context.waitForEvent('page'), page.locator('#print-open').click()]);
  await files.waitForLoadState();
  await expect(files.locator('#attachments-print thead')).toContainText('Διατήρηση');
  await evidence(files, 'r7-attachments-print');
});

// R7j (owner, 2026-12-22): how many protocols and how much of each Περίληψη, chosen just before this print and not saved
test('the number of protocols and the length of the summaries are chosen for this print (R7j)', async ({ page, context }) => {
  await login(page, 'admin');
  await page.goto('/home');
  const text = 'Κείμενο της περίληψης. '.repeat(30).trim();
  await fillProtocol(page, { thema: `R7j περίληψη ${Date.now()}`, fakelos: 'first' });
  await page.fill('#f-in_perilipsi', text);
  await saveProtocol(page);
  const [, num] = (await page.title()).match(/Πρωτόκολλο (\d+)\//);
  await page.goto('/print');
  await expect(page.locator('#p-max')).toHaveValue('5000');
  await expect(page.locator('#p-summary')).toHaveValue('500');
  await page.fill('#p-from', num);
  await expect(page.locator('#print-summary')).toContainText('1 πρωτόκολλο');
  // chosen and printed at once: the address is built at the click
  const print = async () => {
    const [tab] = await Promise.all([context.waitForEvent('page'), page.locator('#print-open').click()]);
    await tab.waitForLoadState();
    const cell = await tab.locator('#protocol-book .book-row').last().locator('td').nth(2).innerText();
    await tab.close();
    return cell.replace(/\s+/g, ' ');
  };
  expect(await print()).toContain('…');
  await page.selectOption('#p-summary', 'all');
  expect(await print()).toContain(text);
  await page.selectOption('#p-summary', '250');
  expect((await print()).length).toBeLessThan(320);
  await page.fill('#p-from', '');
  await page.fill('#p-max', '3');
  await expect(page.locator('#print-summary')).toContainText('Εκτυπώνονται τα πρώτα 3: αλλάξτε το «Έως πόσα πρωτόκολλα»');
  await evidence(page, 'r7j-print-page');
  const [tab] = await Promise.all([context.waitForEvent('page'), page.locator('#print-open').click()]);
  await expect(tab.locator('#protocol-book .book-row')).toHaveCount(3);
  await expect(tab.locator('body')).toContainText('τα υπόλοιπα δεν χωρούν στο όριο της εκτύπωσης');
  await tab.close();
  await page.goto('/print');   // not saved
  await expect(page.locator('#p-max')).toHaveValue('5000');
  await expect(page.locator('#p-summary')).toHaveValue('500');
});

test('receipt of a protocol on the print layout (R7)', async ({ page, context }) => {
  const subject = `R7 απόδειξη ${Date.now()}`;
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { fakelos: 'first', thema: subject });
  await saveProtocol(page);
  const [receipt] = await Promise.all([context.waitForEvent('page'), page.getByRole('link', { name: 'Απόδειξη' }).click()]);
  await receipt.waitForLoadState();
  await expect(receipt.locator('#receipt')).toContainText(subject);
  await evidence(receipt, 'r7-receipt');
  // R2v (owner, 2026-11-27): restyled as the protocol book: a sheet on screen, the number and date in a box
  await expect(receipt.locator('main.sheet.portrait')).toBeVisible();
  await expect(receipt.locator('#receipt-number')).toHaveText(/^\d+\/\d{4}$/);
  await expect(receipt.locator('#receipt-date')).toHaveText(/^\d\d\/\d\d\/\d{4}$/);
  await receipt.setViewportSize({ width: 1000, height: 1100 });
  await evidence(receipt, 'r2v-receipt');
  await receipt.emulateMedia({ media: 'print' });
  await expect(receipt.locator('.toolbar')).toBeHidden();   // on paper: the sheet alone
  await evidence(receipt, 'r2v-receipt-print');
});

// R2s (owner, 2026-11-26): the protocol book restyled for paper: a sheet on screen, the print view without buttons
test('the protocol book looks like a printed page (R2s)', async ({ page }) => {
  const year = String(new Date().getFullYear());
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto(`/printed?etosForMany=${year}&aponum=1&eosnum=12`);
  await expect(page.locator('main.sheet.landscape')).toBeVisible();
  await expect(page.locator('#print-now')).toBeVisible();
  await expect(page.locator('#protocol-book thead tr.groups')).toContainText('ΕΙΣΕΡΧΟΜΕΝΑ');
  await expect(page.locator('#book-total')).toContainText('Σύνολο:');
  await evidence(page, 'r2s-book-screen');

  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('.toolbar')).toBeHidden();
  await evidence(page, 'r2s-book-print');
  // A4 landscape with the page numbers at the foot (rendered by the browser's PDF printer)
  const pdf = await page.pdf({ preferCSSPageSize: true });
  expect(pdf.subarray(0, 5).toString()).toBe('%PDF-');
  if (process.env.EVIDENCE) require('fs').writeFileSync('test-results/r2s-book.pdf', pdf);   // looked at by hand (page numbers)
});

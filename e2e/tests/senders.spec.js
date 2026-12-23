// FR03: Ρυθμίσεις → «Ονομασίες αποστολέων»: a protocol registered under the name a sender's e-mail carries is found by the
// sender's own name once the administrator has listed it, and the sender's next e-mail fills Αρχή έκδοσης in with it.
// The synthetic e-mail 03 (invented: school2@sch.example.test; only looked at, other tests read it). Cleaned up.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol, openInbox } = require('./helpers');

const letters = 'αβγδεζηθικλμνξοπρστυφχψω';
const word = 'Παρα' + Array.from({ length: 6 }, () => letters[Math.floor(Math.random() * letters.length)]).join('');
const NAME = `2ο Δημοτικό Σχολείο ${word}`;
const SENT_AS = '2o DHMOTIKO SCHOLEIO DOKI';
const CSV_1253 = 'z+3v7OHz3+E7RS1tYWlsO6Lr6+XyIO/t7+zh89/l8g0KM+8gxOfs7/Tp6vwg0/fv6+Xf7yDQ4fHh5OXf4+zh9O/yO2ZyMDMtc2Nob29sM0BzY2guZXhhbXBsZS50ZXN0OzNvIERITU9USUtPIFBBUkFERUlHTUENCg==';

async function removeAll(page) {
  await page.goto('/settings?section=senders');
  const rows = page.locator('#senders-table tbody tr', { hasText: /school2@sch|fr03-school/ });
  while (await rows.count()) {
    const left = (await rows.count()) - 1;
    page.once('dialog', (d) => d.accept());
    await rows.first().locator('.sender-delete').click();
    await expect(rows).toHaveCount(left);
  }
}

test('a sender is found by its own name whatever its e-mails say, and its next e-mail gets that name (FR03)', async ({ page }) => {
  await login(page, 'admin');
  await removeAll(page);
  await page.goto('/home');
  await fillProtocol(page, { thema: `Διαβιβαστικό ${Date.now()}`, in_arxi_ekdosis: `${SENT_AS} <school2@sch.example.test>`, in_date: '01/12/2026', in_topos_ekdosis: 'Δοκιμή', fakelos: 'Φ.1' });
  await saveProtocol(page);
  await page.goto(`/search?q=${encodeURIComponent(NAME)}`);
  await expect(page.locator('main')).not.toContainText(SENT_AS);

  try {
    // one by one: refused without anything to recognise it by, then saved
    await page.goto('/settings?section=senders');
    await page.locator('#sender-new').click();
    await page.locator('#sender-name').fill(NAME);
    await page.locator('#sender-save').click();
    await expect(page.locator('#sender-form')).toContainText('Γράψτε τουλάχιστον μία διεύθυνση e-mail');
    await page.locator('#sender-addresses').fill('school2@sch.example.test');
    await page.locator('#sender-aliases').fill(SENT_AS);
    await evidence(page, 'fr03-sender-form', { fullPage: true });
    await page.locator('#sender-save').click();
    await expect(page.locator('#senders-table')).toContainText(NAME);

    // many at once: a wrong line saves nothing; a CSV as Excel saves it in Greek (windows-1253) is read into the box
    await page.locator('#senders-many').click();
    await page.locator('#senders-many-text').fill('4ο Δημοτικό\tλάθος');
    await page.locator('#senders-many-save').click();
    await expect(page.locator('#senders-many-errors')).toContainText('Γραμμή 1:');
    await page.locator('#senders-many-file').setInputFiles({ name: 'sxoleia.csv', mimeType: 'text/csv', buffer: Buffer.from(CSV_1253, 'base64') });
    await expect(page.locator('#senders-many-text')).toHaveValue(/3ο Δημοτικό Σχολείο Παραδείγματος;fr03-school3/);
    await evidence(page, 'fr03-many', { fullPage: true });
    await page.locator('#senders-many-save').click();
    await expect(page.locator('#senders-table')).toContainText('3ο Δημοτικό Σχολείο Παραδείγματος');
    // a name cut short that fits another sender too
    await page.locator('#senders-many').click();
    await page.locator('#senders-many-text').fill(`2ο Δημοτικό Σχολείο Δοκιμαστικό\tfr03-school4@sch.example.test\t2o DHMOTIKO SCHOLEIO`);
    await page.locator('#senders-many-save').click();
    await expect(page.locator('.sender-unsure')).toContainText(`Ταιριάζει και σε: ${NAME}`);
    await evidence(page, 'fr03-list', { fullPage: true });
    const download = page.waitForEvent('download');
    await page.locator('#senders-csv').click();
    expect((await download).suggestedFilename()).toMatch(/^onomasies-apostoleon-.*\.csv$/);

    // the old protocol, by the name it does not have
    await page.goto(`/search?q=${encodeURIComponent(NAME)}`);
    const cell = page.locator('main', { hasText: SENT_AS });
    await expect(cell.locator('.sender-name').first()).toContainText(word);
    await evidence(page, 'fr03-search');

    // the next e-mail
    let message;
    for (const p of [1, 2, 3, 4, 5, 6, 7, 8]) {
      await openInbox(page, `/inbox?page=${p}`);
      message = page.locator('article.inbox-message', { hasText: 'Διαβιβαστικό εγγράφων μαθητή' });
      if (await message.count()) break;
    }
    const field = message.locator('[id^="i-in_arxi_ekdosis"], [wire\\:model\\.live\\.blur$=".in_arxi_ekdosis"]').first();
    await expect(field).toHaveValue(`${NAME} <school2@sch.example.test>`);
    // FR11: one click puts back what the e-mail had, another corrects it again
    const note = message.locator('.sender-corrected');
    await expect(note).toHaveText(/^\s*Αυτόματα διορθωμένο\. Επαναφορά;\s*2ο Δημοτικό Σχολείο Δοκιμής\s*$/);
    await field.scrollIntoViewIfNeeded();
    await evidence(page, 'fr11-corrected');
    await note.getByRole('button').click();
    await expect(field).toHaveValue('2ο Δημοτικό Σχολείο Δοκιμής <school2@sch.example.test>');
    await expect(note).toContainText('Όπως ήρθε στο e-mail. Διόρθωση;');
    await evidence(page, 'fr11-put-back');
    await note.getByRole('button').click();
    await expect(field).toHaveValue(`${NAME} <school2@sch.example.test>`);
  } finally {
    await removeAll(page);
  }
});

test('only administrators open «Ονομασίες αποστολέων» (FR03)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/settings?section=senders');
  await expect(page).not.toHaveURL(/settings/);
});

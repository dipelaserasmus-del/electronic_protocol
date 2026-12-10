// F08: a file with a long Greek name (over Linux's 255 bytes once the "number-date_" prefix is added) is stored
// and can be downloaded; before, the file was not written.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol } = require('./helpers');

test('upload a file with a long Greek name: stored, listed with its whole name, downloadable (F08)', async ({ page }) => {
  const name = 'Αίτηση'.repeat(25) + '.pdf';   // 154 characters, 304 bytes
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { thema: `F08 μακρύ όνομα ${Date.now()}`, fakelos: 'first' });
  await page.setInputFiles('#f-uploads', { name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 F08\n%%EOF\n') });
  await expect(page.locator('#attachments')).toContainText('Αίτηση');   // uploaded, listed before saving
  await saveProtocol(page);

  const link = page.locator('a[href*="/download/"]', { hasText: 'Αίτηση' }).first();
  await expect(link).toBeVisible();
  const file = await page.request.get(await link.getAttribute('href'));
  expect(file.status()).toBe(200);
  expect((await file.body()).toString()).toContain('%PDF-1.4 F08');
  await link.scrollIntoViewIfNeeded();
  await evidence(page, 'f08-long-greek-name', { clip: { x: 0, y: 0, width: 1440, height: 900 } });
});

// Z41 (owner, 2026-12-10): a name is kept the same on any file system and OS. A Mac's name (decomposed letters, NFD)
// is stored as the same name typed on Windows or Linux (NFC), and a dot or space at the end (which Windows drops) goes.
test('a name from a Mac and a name ending in a dot are stored as Windows and Linux keep them (Z41)', async ({ page }) => {
  const shown = `Βεβαίωση υπηρεσίας Z41 ${Date.now() % 100000}.pdf`;
  const sent = shown.normalize('NFD') + '. ';
  expect(sent).not.toBe(shown);
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { thema: `Z41 όνομα αρχείου ${Date.now()}`, fakelos: 'first' });
  await page.setInputFiles('#f-uploads', { name: sent, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 Z41\n%%EOF\n') });
  await expect(page.locator('#attachments')).toContainText('Βεβαίωση'.normalize('NFD'));   // as sent, until saved
  // the keyword suggestions from its name keep their accents (they were «βεβαιωση», «υπηρεσιας»)
  await expect(page.locator('[data-suggest="βεβαίωση"]')).toBeVisible();
  await expect(page.locator('[data-suggest="υπηρεσίας"]')).toBeVisible();
  await saveProtocol(page);

  const link = page.locator('a[href*="/download/"]', { hasText: 'Βεβαίωση υπηρεσίας Z41' }).first();
  await expect(link).toBeVisible();
  expect((await link.innerText()).trim().normalize('NFC')).toBe((await link.innerText()).trim());   // stored NFC
  await expect(link).toContainText(shown);
  const file = await page.request.get(await link.getAttribute('href'));
  expect(file.status()).toBe(200);
  const disposition = decodeURIComponent(file.headers()['content-disposition']);
  expect(disposition).toContain(shown);
  expect(disposition).not.toContain(shown + '.');
  await link.scrollIntoViewIfNeeded();
  await evidence(page, 'z41-name-from-a-mac', { clip: { x: 0, y: 0, width: 1440, height: 900 } });
});

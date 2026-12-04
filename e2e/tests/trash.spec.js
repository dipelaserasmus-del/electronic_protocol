// R4b: an attachment moved to the trash from the protocol form waits in "Κάδος", with its protocol, who deleted it and
// when it goes for good; "Επαναφορά" puts it back on the protocol. R4s: writers see there the files they deleted.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol } = require('./helpers');

test('to the trash from the form, back from the trash page (R4b)', async ({ page }) => {
  const name = `R4b-${Date.now()}.pdf`;
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { thema: `R4b κάδος ${Date.now()}`, fakelos: 'first' });
  await page.setInputFiles('#f-uploads', { name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 R4b\n') });
  await expect(page.locator('#attachments .upload-row')).toHaveCount(1);
  await saveProtocol(page);
  const protocolUrl = page.url();

  // to the trash (with the form's confirmation)
  const row = page.locator('#attachments .attachment-row', { hasText: name });
  await row.locator('button[title="Στον κάδο"]').click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(row).toHaveCount(0);

  // the trash page shows it with its protocol
  await page.goto('/trash');
  const trashed = page.locator('.trash-row', { hasText: name });
  await expect(trashed).toBeVisible();
  await expect(trashed).toContainText('Διαχειριστής Δοκιμών');
  await expect(page.locator('#trash-retention')).toContainText('ημέρες');
  await evidence(page, 'r4b-trash-page');

  await trashed.getByRole('button', { name: 'Επαναφορά' }).click();
  await expect(trashed).toHaveCount(0);
  // R1e: the notice links to the protocol
  const back = page.locator('#app-toasts .toast a', { hasText: 'Άνοιγμα πρωτοκόλλου' });
  await expect(back).toHaveAttribute('href', protocolUrl);
  await expect(page.locator('#app-toasts .toast')).toHaveCSS('opacity', '1');   // after the fade-in
  await evidence(page, 'r1e-restore-notice', { clip: { x: 0, y: 0, width: 1440, height: 300 } });
  await back.click();
  await expect(page).toHaveURL(protocolUrl);
  await expect(page.locator('#attachments .attachment-row', { hasText: name })).toBeVisible();
  const link = page.locator('#attachments a[href*="/download/"]', { hasText: name });
  expect((await (await page.request.get(await link.getAttribute('href'))).body()).toString()).toContain('%PDF-1.4 R4b');
});

test('a writer finds the file they deleted in the trash and restores it (R4s, R4t)', async ({ page }) => {
  // before R4s the notice said «μεταφέρθηκε στον κάδο» but the trash's files were for administrators only
  const name = `R4s-${Date.now()}.pdf`;
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { thema: `R4s κάδος ${Date.now()}`, fakelos: 'first' });
  await page.setInputFiles('#f-uploads', { name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 R4s\n') });
  await expect(page.locator('#attachments .upload-row')).toHaveCount(1);
  await saveProtocol(page);
  const protocolUrl = page.url();

  const row = page.locator('#attachments .attachment-row', { hasText: name });
  await row.locator('button[title="Στον κάδο"]').click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(row).toHaveCount(0);
  const open = page.locator('#app-toasts .toast a', { hasText: 'Άνοιγμα κάδου' });
  await expect(open).toBeVisible();
  await expect(page.locator('#app-toasts .toast')).toHaveCSS('opacity', '1');
  await evidence(page, 'r4s-notice', { clip: { x: 0, y: 0, width: 1440, height: 300 } });
  await open.click();

  // the trash's «Συνημμένα»: only what they deleted; restore yes, delete for good no
  await expect(page).toHaveURL(/\/trash\?tab=files/);
  await expect(page.locator('#trash-tab-files')).toHaveClass(/active/);
  const trashed = page.locator('.trash-row', { hasText: name });
  await expect(trashed).toBeVisible();
  await expect(page.locator('#trash-retention')).toContainText('Εμφανίζονται μόνο όσα διαγράψατε εσείς.');
  await expect(page.locator('[data-action="purge-file"]')).toHaveCount(0);
  await expect(page.getByText('Άδειασμα κάδου')).toHaveCount(0);
  await evidence(page, 'r4s-writer-trash');

  // R4t: without ?tab=, the trash opens on «Συνημμένα» when the writer has no deleted protocols there
  await page.goto('/trash');
  await expect(page.locator('#trash-tab-files')).toHaveClass(/active/);
  await expect(trashed).toBeVisible();
  await evidence(page, 'r4t-opens-on-files');

  await trashed.locator('[data-action="restore-file"]').click();
  await expect(trashed).toHaveCount(0);
  await page.locator('#app-toasts .toast a', { hasText: 'Άνοιγμα πρωτοκόλλου' }).click();
  await expect(page).toHaveURL(protocolUrl);
  await expect(page.locator('#attachments .attachment-row', { hasText: name })).toBeVisible();
});

test('readers never open the trash (R4b, R4h)', async ({ page }) => {
  await login(page, 'reader');
  expect((await page.goto('/trash')).status()).toBe(403);
});

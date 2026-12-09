// P09 (owner, 2026-12-09): Ρυθμίσεις → Αντίγραφα ασφαλείας → «Ωράριο λειτουργίας»: what it is for (a note above it),
// the working days as a button per day (default Monday to Friday) and the hours (default 07:00–17:00). No scheduled job
// starts during them; a missed one waits for their end (tested in tests/Feature/WorkingHoursTest.php).
const { test, expect } = require('@playwright/test');
const { login, evidence } = require('./helpers');

async function save(page) {
  const saved = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
  await page.locator('#settings-save').click();
  await saved;
  await page.locator('#app-toasts .toast', { hasText: /Αποθηκεύτηκαν|Καμία αλλαγή/ }).first().waitFor();
}

test('working hours: explained, Monday to Friday 07:00–17:00 by default, the administrator changes them (P09)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/settings?section=backups');
  const part = page.locator('#part-hours');
  await expect(part).toHaveText(/Ωράριο λειτουργίας/);
  const note = page.locator('#part-hours-notice');
  await expect(note).toContainText('Τι είναι το ωράριο λειτουργίας.');
  await expect(note).toContainText('Προεπιλογή: Δευτέρα έως Παρασκευή, 07:00–17:00.');
  await expect(page.locator('#s-workStart')).toHaveValue('07:00');
  await expect(page.locator('#s-workEnd')).toHaveValue('17:00');
  for (const n of [1, 2, 3, 4, 5]) await expect(page.locator(`#s-workDays-${n}`)).toBeChecked();
  for (const n of [6, 7]) await expect(page.locator(`#s-workDays-${n}`)).not.toBeChecked();
  await part.scrollIntoViewIfNeeded();
  await evidence(page, 'p09-working-hours', { fullPage: true });

  // Saturday added and an earlier end, saved and read back; then the defaults again
  try {
    await page.locator('label[for="s-workDays-6"]').click();
    await page.locator('#s-workEnd').selectOption('15:00');
    await save(page);
    await page.reload();
    await expect(page.locator('#s-workDays-6')).toBeChecked();
    await expect(page.locator('#s-workEnd')).toHaveValue('15:00');

    // the same start and end is refused, with the field marked
    await page.locator('#s-workEnd').selectOption('07:00');
    await page.locator('#settings-save').click();
    await expect(page.locator('#settings-errors')).toBeVisible();
    await expect(page.locator('#s-workEnd')).toHaveClass(/is-invalid/);
  } finally {
    await page.goto('/settings?section=backups');
    if (await page.locator('#s-workDays-6').isChecked()) await page.locator('label[for="s-workDays-6"]').click();
    await page.locator('#s-workEnd').selectOption('17:00');
    await save(page);
  }
  await page.reload();
  await expect(page.locator('#s-workDays-6')).not.toBeChecked();
  await expect(page.locator('#s-workEnd')).toHaveValue('17:00');
});

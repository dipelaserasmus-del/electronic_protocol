// R1z (owner, 2026-12-04): «Χρονικό όριο που επιτρέπεται η τροποποίηση πρωτοκόλλου» as the checks' period (A13): a
// number and its unit (λεπτά / ώρες / ημέρες), beside each other in Ρυθμίσεις → Δικαιώματα. A writer's form counts
// the time left in that unit.
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol } = require('./helpers');

test('the edit time limit: number and unit in Ρυθμίσεις, the form counts it (R1z)', async ({ browser }) => {
  const admin = await browser.newPage();
  await login(admin, 'admin');
  const before = {
    amount: await setSetting(admin, 'allowWriterUpdateProtocolTimeInMinutes', '2'),
    unit: await setSetting(admin, 'allowWriterUpdateProtocolTimeUnit', 'days'),
  };
  try {
    await admin.goto('/settings?section=rights');
    const field = admin.locator('[data-setting=allowWriterUpdateProtocolTimeInMinutes]');
    const group = field.locator('.setting-with-unit');
    await expect(group.locator('#s-allowWriterUpdateProtocolTimeInMinutes')).toHaveValue('2');
    await expect(group.locator('#s-allowWriterUpdateProtocolTimeUnit')).toHaveValue('days');
    await expect(group.locator('#s-allowWriterUpdateProtocolTimeUnit option')).toHaveText(['λεπτά', 'ώρες', 'ημέρες']);
    await expect(field.locator('label[for=s-allowWriterUpdateProtocolTimeInMinutes]')).toHaveText('Χρονικό όριο που επιτρέπεται η τροποποίηση πρωτοκόλλου');
    await field.scrollIntoViewIfNeeded();
    await evidence(admin, 'r1z-settings', { clip: await field.boundingBox() });

    // over the unit's limit: refused, in Greek
    await admin.locator('#s-allowWriterUpdateProtocolTimeInMinutes').fill('366');
    await admin.locator('#settings-save').click();
    await expect(field.locator('.invalid-feedback')).toHaveText('Έως 365 ημέρες.');
    await evidence(admin, 'r1z-refused', { clip: await field.boundingBox() });

    // a writer's new protocol: 2 days to change it
    const page = await browser.newPage();
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, 'writer');
    await page.goto('/home');
    await fillProtocol(page, { thema: `R1z χρόνος ${Date.now()}`, fakelos: 'first' });
    await saveProtocol(page);
    const left = page.locator('.alert', { hasText: 'Μπορείτε να αλλάξετε το πρωτόκολλο για ακόμη' });
    await expect(left).toContainText(/για ακόμη (2 μέρες|1 μέρα, 23 ώρες)/);
    await left.scrollIntoViewIfNeeded();
    await evidence(page, 'r1z-time-left', { clip: await left.boundingBox() });
    await page.close();
  } finally {
    await setSetting(admin, 'allowWriterUpdateProtocolTimeUnit', before.unit || 'minutes');
    await setSetting(admin, 'allowWriterUpdateProtocolTimeInMinutes', before.amount);
    await admin.close();
  }
});

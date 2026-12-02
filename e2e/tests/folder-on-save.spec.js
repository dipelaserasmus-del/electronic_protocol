// R1t (owner, 2026-12-02): a new protocol is normally filed in a folder. Saved without one, the form asks first: a
// warning under «Φάκελος», next to the suggestion, and «Καταχώριση χωρίς φάκελο». With «Διεκπεραιώθηκε την» a folder is
// a must: no save, and a note says why. The suggestion follows Θέμα as it is typed (no Tab), while no folder is chosen.
// A word made up for this run, so the suggestion is Φ.1 whatever earlier runs left.
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol } = require('./helpers');

test('no folder: a warning with the suggestion first, saved without one only on request (R1t)', async ({ page }) => {
  await login(page, 'admin');
  const letters = 'αβγδεζηθικλμνξοπρστυφχψω';
  const word = 'φακ' + Array.from({ length: 6 }, () => letters[Math.floor(Math.random() * letters.length)]).join('');
  for (let i = 0; i < 2; i++) {
    await page.goto('/home');
    await fillProtocol(page, { thema: `Σεμινάριο ${word} ${i + 1}`, fakelos: 'Φ.1' });
    await saveProtocol(page);
  }
  const mode = await setSetting(page, 'folderSuggestMode', 'learn');
  const min = await setSetting(page, 'folderSuggestMinConfidence', '0');
  try {
    await page.goto('/settings?section=suggestions');
    await page.locator('#suggest-period-all').check();
    await page.locator('#suggest-learn-now').click();
    await expect(page.locator('#suggest-done')).toContainText('Η εκμάθηση ολοκληρώθηκε');

    // typing the subject brings the suggestion, without leaving the field
    await page.goto('/home');
    await page.locator('#f-thema').pressSequentially(`Σεμινάριο ${word} νέο`, { delay: 20 });
    await expect(page.locator('#folder-suggestion')).toContainText('Πρόταση: Φ.1');
    await expect(page.locator('#f-thema')).toBeFocused();   // the user is still typing there

    // Αποθήκευση without a folder: not saved, the warning under «Φάκελος» in view
    await saveProtocol(page, { expectSaved: false });
    const warning = page.locator('#notice-no-folder');
    await expect(warning).toContainText('Δεν ορίσατε φάκελο.');
    await expect(warning).toContainText('δείτε την πρόταση παραπάνω');
    await expect(warning).toBeInViewport();
    await expect(page).toHaveURL(/\/home$/);
    await evidence(page, 'r1t-no-folder-warning', { clip: await page.locator('fieldset', { has: page.locator('#f-fakelos') }).boundingBox() });

    // the suggestion taken: the warning goes, the save goes through
    await page.locator('#folder-suggestion .folder-suggestion-take').click();
    await expect(page.locator('#f-fakelos')).toHaveValue(/^Φ\.1 · /);
    await expect(warning).toHaveCount(0);
    await saveProtocol(page);
    await expect(page.locator('#f-fakelos')).toHaveValue(/^Φ\.1 · /);

    // another one kept without a folder, on request
    await page.goto('/home');
    await fillProtocol(page, { thema: `Χωρίς φάκελο ${word}` });
    await saveProtocol(page, { expectSaved: false });
    await expect(warning).toBeVisible();
    await Promise.all([page.waitForURL(/\/home\/\d+$/), page.locator('#save-without-folder').click()]);
    await expect(page.locator('main > .alert')).toContainText('Καταχωρίστηκε με αριθμό');
    await expect(page.locator('#f-fakelos')).toHaveValue('');
  } finally {
    await setSetting(page, 'folderSuggestMinConfidence', min);
    await setSetting(page, 'folderSuggestMode', mode);
  }
});

test('a completed protocol is not saved without a folder, and the page says why (R1t)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { thema: 'Διεκπεραιωμένο χωρίς φάκελο (R1t)', diekp_date: '02/12/2026' });
  await expect(page.locator('#done-needs-folder')).toContainText('Χρειάζεται φάκελος');

  await saveProtocol(page, { expectSaved: false });
  await expect(page.locator('#f-fakelos')).toHaveClass(/is-invalid/);
  await expect(page.locator('main')).toContainText('δεν μπορεί να αποθηκευτεί χωρίς φάκελο, γιατί έχει ημερομηνία στο «Διεκπεραιώθηκε την»');
  await expect(page.locator('#save-without-folder')).toHaveCount(0);   // no way around it
  await expect(page).toHaveURL(/\/home$/);
  await evidence(page, 'r1t-done-needs-folder', { fullPage: true });

  await fillProtocol(page, { fakelos: 'first' });
  await saveProtocol(page);
  await expect(page.locator('#f-diekp_date')).toHaveValue('02/12/2026');
});

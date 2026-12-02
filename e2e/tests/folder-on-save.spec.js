// R1t (owner, 2026-12-02): a new protocol is normally filed in a folder. Saved without one, the form asks first: a
// warning under «Φάκελος», next to the suggestion, and «Καταχώριση χωρίς φάκελο»; R1u: only when it has attachments
// (without, it is saved as it is), and never without a subject. With «Διεκπεραιώθηκε την» a folder is a must: no save,
// and a note says why. The suggestion follows Θέμα as it is typed (no Tab), while no folder is chosen.
// A word made up for this run, so the suggestion is Φ.1 whatever earlier runs left.
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol } = require('./helpers');

/** R1u: a file in the new protocol (the folder question is about where its files go) */
async function attach(page, name) {
  await page.setInputFiles('#f-uploads', { name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n') });
  await expect(page.locator('.upload-row')).toHaveCount(1);
}

test('no folder: a warning with the suggestion first, saved without one only on request (R1t, R1u)', async ({ page }) => {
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
    await attach(page, `Πρόσκληση ${word}.pdf`);

    // Αποθήκευση without a folder: not saved, the warning under «Φάκελος» in view
    await saveProtocol(page, { expectSaved: false });
    const warning = page.locator('#notice-no-folder');
    await expect(warning).toContainText('Δεν ορίσατε φάκελο.');
    await expect(warning).toContainText('δείτε την πρόταση παραπάνω');
    await expect(warning).toBeInViewport();
    await expect(page).toHaveURL(/\/home$/);
    await evidence(page, 'r1u-no-folder-warning', { clip: await page.locator('fieldset', { has: page.locator('#f-fakelos') }).boundingBox() });

    // the suggestion taken: the warning goes, the save goes through
    await page.locator('#folder-suggestion .folder-suggestion-take').click();
    await expect(page.locator('#f-fakelos')).toHaveValue(/^Φ\.1 · /);
    await expect(warning).toHaveCount(0);
    await saveProtocol(page);
    await expect(page.locator('#f-fakelos')).toHaveValue(/^Φ\.1 · /);

    // another one kept without a folder, on request
    await page.goto('/home');
    await fillProtocol(page, { thema: `Χωρίς φάκελο ${word}` });
    await attach(page, 'Έγγραφο.pdf');
    await saveProtocol(page, { expectSaved: false });
    await expect(warning).toBeVisible();
    await Promise.all([page.waitForURL(/\/home\/\d+$/), page.locator('#save-without-folder').click()]);
    await expect(page.locator('main > .alert')).toContainText('Καταχωρίστηκε με αριθμό');
    await expect(page.locator('#f-fakelos')).toHaveValue('');

    // R1u: no attachments, no question: saved without a folder at once
    await page.goto('/home');
    await fillProtocol(page, { thema: `Χωρίς αρχείο ${word}` });
    await saveProtocol(page);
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
  await evidence(page, 'r1u-done-needs-folder', { fullPage: true });

  await fillProtocol(page, { fakelos: 'first' });
  await saveProtocol(page);
  await expect(page.locator('#f-diekp_date')).toHaveValue('02/12/2026');
});

test('a completed protocol saved again unchanged keeps saving without a folder (R1w)', async ({ page }) => {
  // owner, 2026-12-02 (question 7b): only a done date entered or changed needs the folder
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { thema: 'Παλιό διεκπεραιωμένο (R1w)', fakelos: 'first', diekp_date: '01/12/2026' });
  await saveProtocol(page);
  // as an old one, completed before the rule: «— Χωρίς φάκελο»
  await page.locator('#f-fakelos').click();
  const cleared = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
  await page.locator('#folder-list li[role=option]').nth(0).click();
  await cleared;
  await expect(page.locator('#done-needs-folder')).toHaveCount(0);
  await saveProtocol(page);
  // the URL was already /home/N: wait for the reloaded page (and its Livewire) before typing again
  await expect(page.locator('main > .alert')).toContainText('Οι αλλαγές αποθηκεύτηκαν');
  await page.waitForLoadState('networkidle');
  await expect(page.locator('#f-fakelos')).toHaveValue('');
  await expect(page.locator('#f-diekp_date')).toHaveValue('01/12/2026');
  await evidence(page, 'r1w-old-completed-saved', { fullPage: true });

  // a changed date is a new completion: the folder is needed
  const changed = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().method() === 'POST');
  await fillProtocol(page, { diekp_date: '02/12/2026' });   // typed, then Tab: sent at once (R1w: .live.change)
  await changed;
  await expect(page.locator('#f-diekp_date')).toHaveValue('02/12/2026');
  await expect(page.locator('#done-needs-folder')).toContainText('Χρειάζεται φάκελος');
  await saveProtocol(page, { expectSaved: false });
  await expect(page.locator('#f-fakelos')).toHaveClass(/is-invalid/);
});

test('a new protocol is never saved without a subject (R1u)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { fakelos: 'first' });
  await saveProtocol(page, { expectSaved: false });
  await expect(page.locator('#f-thema')).toHaveClass(/is-invalid/);
  await expect(page.locator('main')).toContainText('χωρίς θέμα δεν καταχωρίζεται νέο πρωτόκολλο');
  await expect(page).toHaveURL(/\/home$/);
  await evidence(page, 'r1u-subject-required', { clip: await page.locator('fieldset', { has: page.locator('#f-fakelos') }).boundingBox() });

  await fillProtocol(page, { thema: 'Με θέμα (R1u)' });
  await saveProtocol(page);
});

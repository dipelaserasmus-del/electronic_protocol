// FS02: «Προτεινόμενος φάκελος» (R6n: Ρυθμίσεις → «Προτεινόμενος φάκελος», under its settings; /folder-suggestions
// redirects there): the state, «Εκμάθηση τώρα» for the last 360 days, every year or a range. Others cannot open it.
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol, openInbox } = require('./helpers');

test('the administrator learns from the protocols and sees what was learned (FS02)', async ({ page }) => {
  await login(page, 'admin');
  // R6n: in Ρυθμίσεις, the section of the same name: its settings first, then the page
  await page.goto('/settings');
  await page.locator('.settings-nav-item[data-section="suggestions"]').click();
  await expect(page).toHaveURL(/section=suggestions/);
  await expect(page.locator('h2').first()).toHaveText('Προτεινόμενος φάκελος');
  await expect(page.locator('#set-suggestions')).toContainText('Προτεινόμενος φάκελος κατά την καταχώριση');
  await expect(page.locator('#suggest-state')).toContainText('Προτάσεις:');

  // every year
  await page.locator('#suggest-period-all').check();
  await page.locator('#suggest-learn-now').click();
  await expect(page.locator('#suggest-done')).toContainText('Η εκμάθηση ολοκληρώθηκε');
  await expect(page.locator('#suggest-learned')).toContainText('περίοδος: όλα τα έτη');

  // a range: two date fields; a reversed range is refused at «έως»
  await page.locator('#suggest-period-range').check();
  await page.locator('#suggest-from').fill('31/12/2026');
  await page.locator('#suggest-to').fill('01/01/2026');
  await page.locator('#suggest-learn-now').click();
  await expect(page.locator('#suggest-learn')).toContainText('πριν από την «από»');
  await page.locator('#suggest-from').fill('01/01/2026');
  await page.locator('#suggest-to').fill('31/12/2026');
  await page.locator('#suggest-learn-now').click();
  await expect(page.locator('#suggest-learned')).toContainText('περίοδος: από 01/01/2026 έως 31/12/2026');

  // the default: the last 360 days
  await page.locator('#suggest-period-days').check();
  await expect(page.locator('#suggest-from')).toHaveCount(0);   // the dates go with «Από – έως»
  await page.locator('#suggest-learn-now').click();
  await expect(page.locator('#suggest-learned')).not.toContainText('έως 31/12/2026');
  await expect(page.locator('#suggest-learned')).toContainText('περίοδος: από ');
  await expect(page.locator('#suggest-learn-now')).toBeEnabled();
  await evidence(page, 'fs02-learning', { fullPage: true });

  // the settings are on the same page, above
  await expect(page.locator('main')).toContainText('Ελάχιστη βεβαιότητα της εκμάθησης (%)');
});

test('only administrators open «Προτεινόμενος φάκελος» (FS02)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/folder-suggestions');
  await expect(page).not.toHaveURL(/settings/);   // /settings sends the others home
  await expect(page.locator('#suggest-state')).toHaveCount(0);
});

// FS03: the suggestion under «Φάκελος» in the inbox and the new protocol form: one folder, no percentage, a click
// selects it, the words in a tooltip. The form: two protocols saved here with a word made up for this run, so it is
// suggested whatever earlier runs left. The inbox: the synthetic e-mail 01 (invented; not registered, other tests read
// it), whose words earlier runs put in random folders, so any folder may be suggested: the minimum confidence is 0 here.
test('a suggested folder under «Φάκελος» in the inbox and the form, chosen with a click (FS03)', async ({ page }) => {
  await login(page, 'admin');
  const letters = 'αβγδεζηθικλμνξοπρστυφχψω';
  const word = 'εργο' + Array.from({ length: 6 }, () => letters[Math.floor(Math.random() * letters.length)]).join('');
  for (let i = 0; i < 2; i++) {
    await page.goto('/home');
    await fillProtocol(page, { thema: `Εργαστήριο ${word} ${i + 1}`, fakelos: 'Φ.1' });
    await saveProtocol(page);
  }
  const mode = await setSetting(page, 'folderSuggestMode', 'learn');
  const min = await setSetting(page, 'folderSuggestMinConfidence', '0');
  try {
    await page.goto('/settings?section=suggestions');
    await page.locator('#suggest-period-all').check();
    await page.locator('#suggest-learn-now').click();
    await expect(page.locator('#suggest-done')).toContainText('Η εκμάθηση ολοκληρώθηκε');

    // the new protocol form
    await page.goto('/home');
    await fillProtocol(page, { thema: `Εργαστήριο ${word} για το νέο έτος` });
    const formLine = page.locator('#folder-suggestion');
    await expect(formLine).toContainText('Πρόταση: Φ.1');
    await expect(formLine).not.toContainText('%');
    await formLine.locator('.folder-suggestion-take').hover();
    await expect(page.locator('.tooltip')).toContainText(word);
    await evidence(page, 'fs03-form', { clip: await page.locator('fieldset', { has: page.locator('#f-fakelos') }).boundingBox() });
    await formLine.locator('.folder-suggestion-take').click();
    await expect(page.locator('#f-fakelos')).toHaveValue(/^Φ\.1 · /);
    await expect(formLine).toHaveCount(0);   // chosen: the line goes

    // the inbox: under the e-mail's «Φάκελος»
    let message;
    for (const p of [1, 2, 3, 4, 5, 6, 7, 8]) {
      await openInbox(page, `/inbox?page=${p}`);
      message = page.locator('article.inbox-message', { hasText: 'Πρόσκληση σε επιμορφωτική ημερίδα' });
      if (await message.count()) break;
    }
    const line = message.locator('.folder-suggestion');
    await expect(line).toContainText('Πρόταση:');
    const code = (await line.locator('.folder-suggestion-take .fw-semibold').innerText()).trim();
    const form = message.locator('form.inbox-form');
    await form.scrollIntoViewIfNeeded();
    const box = await form.boundingBox();
    await evidence(page, 'fs03-inbox', { clip: { x: box.x, y: box.y, width: box.width, height: 160 } });
    await line.locator('.folder-suggestion-take').click();
    await expect(form.locator('.folder-input')).toHaveValue(new RegExp('^' + code.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')));
    await expect(line).toHaveCount(0);
  } finally {
    await setSetting(page, 'folderSuggestMinConfidence', min);
    await setSetting(page, 'folderSuggestMode', mode);
  }
});

// FS04: the administrator's rules: a rule on a word made up for this run (subject contains it → Φ.1.1), «Δοκιμή» on the
// last protocols, saved; with «Μόνο από κανόνες» the form suggests its folder, the tooltip names the rule. Cleaned up.
test('the administrator writes a rule, tries it, and the form suggests its folder (FS04)', async ({ page }) => {
  await login(page, 'admin');
  const letters = 'αβγδεζηθικλμνξοπρστυφχψω';
  const word = 'κανον' + Array.from({ length: 6 }, () => letters[Math.floor(Math.random() * letters.length)]).join('');
  await page.goto('/home');
  await fillProtocol(page, { thema: `Αίτηση ${word}`, fakelos: 'Φ.1.1' });
  await saveProtocol(page);

  await page.goto('/settings?section=suggestions');
  await page.locator('#rule-new').click();
  await page.locator('#rule-save').click();
  await expect(page.locator('#rule-form')).toContainText('Δώστε ένα όνομα στον κανόνα.');   // refused at its fields

  await page.locator('#rule-name').fill(`Κανόνας ${word}`);
  await page.locator('#rule-folder').click();
  await page.locator('#rule-folder').fill('Φ.1.1');
  await page.locator('#rule-folder').press('Enter');
  await page.locator('#rule-value-0').fill(word);
  // a second condition, a regular expression that does not compile: refused when saved
  await page.locator('#rule-add-condition').click();
  await page.locator('#rule-op-1').selectOption('regex');
  await page.locator('#rule-value-1').fill('(άδεια');
  await page.locator('#rule-match-any').check();
  await page.locator('#rule-save').click();
  await expect(page.locator('#rule-form')).toContainText('Η κανονική έκφραση δεν είναι σωστή');
  await page.locator('#rule-value-1').fill('(άδεια|μετάθεση)');

  await page.locator('#rule-try').click();
  await expect(page.locator('#rule-tried')).toContainText('ταιριάζει με');
  await expect(page.locator('#rule-tried')).toContainText(`Αίτηση ${word}`);
  await evidence(page, 'fs04-rule-form', { fullPage: true, clip: await page.locator('#suggest-rules').evaluate((el) => {
    const r = el.getBoundingClientRect();
    return { x: r.x + window.scrollX, y: r.y + window.scrollY, width: r.width, height: r.height };
  }) });
  await page.locator('#rule-save').click();
  const row = page.locator('#rules-table tr', { hasText: `Κανόνας ${word}` });
  await expect(row).toContainText('Θέμα περιέχει');
  await expect(row).toContainText('Φ.1.1');

  const mode = await setSetting(page, 'folderSuggestMode', 'rules');
  try {
    await page.goto('/home');
    await fillProtocol(page, { thema: `Νέα αίτηση ${word}` });
    const line = page.locator('#folder-suggestion');
    await expect(line).toContainText('Πρόταση: Φ.1.1');
    await line.locator('.folder-suggestion-take').hover();
    await expect(page.locator('.tooltip')).toContainText(`Από τον κανόνα «Κανόνας ${word}» του διαχειριστή`);
    await evidence(page, 'fs04-form', { clip: await page.locator('fieldset', { has: page.locator('#f-fakelos') }).boundingBox() });
  } finally {
    await setSetting(page, 'folderSuggestMode', mode);
    await page.goto('/settings?section=suggestions');
    page.once('dialog', (d) => d.accept());
    await page.locator('#rules-table tr', { hasText: `Κανόνας ${word}` }).locator('.rule-delete').click();
    await expect(page.locator('#rules-table tr', { hasText: `Κανόνας ${word}` })).toHaveCount(0);
  }
});

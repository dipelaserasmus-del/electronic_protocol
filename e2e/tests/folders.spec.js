// R6b: "Φάκελοι και διατήρηση" (/keep): administrators add a folder with automatic assignments and import a pasted
// list; every role sees the folders.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol } = require('./helpers');

test('add a folder with automatic assignment, then import a list (R6b)', async ({ page }) => {
  const n = String(Date.now()).slice(-6);
  const code = `Φ.R6b.${n}`;
  await login(page, 'admin');
  await page.goto('/keep');
  await page.locator('#folder-new').click();
  await page.locator('#f-fakelos').fill(code);
  await page.locator('#f-keep').fill('5');
  await page.locator('#f-describe').fill('Φάκελος δοκιμής με αυτόματη ανάθεση');
  await page.locator('#folder-rules').getByLabel('Συγγραφέας Δοκιμών').first().check();
  await evidence(page, 'r6b-folder-form');
  await page.locator('#folder-save').click();
  await expect(page.locator('#app-toasts .toast')).toContainText('προστέθηκε');

  await page.locator('#folder-search').fill(code);
  const row = page.locator(`.folder-row[data-code="${code}"]`);
  await expect(row).toContainText('5 έτη');
  await expect(row).toContainText('Δ: Συγγραφέας Δοκιμών');
  await evidence(page, 'r6b-folder-list');

  // import: a heading row, one new folder, one change to the folder above, one wrong code
  await page.locator('#folder-search').fill('');
  await page.locator('#folder-import-open').click();
  await page.locator('#import-text').fill(
    `Κωδικός\tΠεριγραφή\tΔιατήρηση\n${code}\tΑλλαγμένη περιγραφή\t\nΦ.R6b.${n}.1\tΝέος από τη λίστα\tΜόνιμα\nX.1\tΛάθος\n`);
  await page.locator('#import-check').click();
  await expect(page.locator('#import-summary')).toContainText('1 νέοι, 1 αλλαγές, 0 ίδιοι, 1 με λάθος');
  await evidence(page, 'r6b-import-preview');
  await page.locator('#import-run').click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await expect(page.locator('#app-toasts .toast').last()).toContainText('1 νέοι φάκελοι, 1 ενημερώθηκαν');
  await page.locator('#folder-search').fill(`Φ.R6b.${n}`);
  await expect(page.locator(`.folder-row[data-code="Φ.R6b.${n}.1"]`)).toContainText('Μόνιμα');
  await expect(row).toContainText('Αλλαγμένη περιγραφή');
  await expect(row).toContainText('5 έτη');   // empty cell: kept
});

test('readers see the folders without the buttons (R6b)', async ({ page }) => {
  await login(page, 'reader');
  await page.goto('/keep');
  await expect(page.locator('#folders-table .folder-row').first()).toBeVisible();
  await expect(page.locator('#folder-new')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Επεξεργασία' })).toHaveCount(0);
});

// R6g (owner, 2026-11-25): Κωδικός and Πρωτ. sort the table; a folder's code shows the protocols of that folder at once
test('folders sort by code or count; a code opens its protocols (R6g)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin');
  await page.goto('/keep');
  const codes = () => page.locator('#folders-table .folder-row').evaluateAll((rows) => rows.map((r) => r.dataset.code));
  const counts = () => page.locator('#folders-table .folder-row td:nth-last-child(2)').evaluateAll((tds) => tds.map((td) => Number(td.textContent.trim() || 0)));

  // Πρωτ.: the most used first, then the other way
  await page.locator('#folders-table [data-sort="count"]').click();
  await expect(page.locator('#folders-table [data-sort="count"]')).toHaveText('Πρωτ. ▼');
  await expect(page).toHaveURL(/sort=count/);
  let n = await counts();
  expect(n.length).toBeGreaterThan(2);
  expect([...n].sort((a, b) => b - a)).toEqual(n);
  await evidence(page, 'r6g-by-count', { clip: { x: 0, y: 0, width: 1440, height: 560 } });
  await page.locator('#folders-table [data-sort="count"]').click();
  await expect(page.locator('#folders-table [data-sort="count"]')).toHaveText('Πρωτ. ▲');
  n = await counts();
  expect([...n].sort((a, b) => a - b)).toEqual(n);

  // Κωδικός: the folders' order, and reversed
  await page.locator('#folders-table [data-sort="code"]').click();
  await expect(page.locator('#folders-table [data-sort="code"]')).toHaveText('Κωδικός ▲');
  const asc = await codes();
  await page.locator('#folders-table [data-sort="code"]').click();
  await expect(page.locator('#folders-table [data-sort="code"]')).toHaveText('Κωδικός ▼');
  expect(await codes()).toEqual([...asc].reverse());

  // the most used folder's code: its protocols, at once
  await page.locator('#folders-table [data-sort="count"]').click();
  await expect(page.locator('#folders-table [data-sort="count"]')).toHaveText('Πρωτ. ▼');
  const first = page.locator('#folders-table .folder-row').first();
  const code = await first.getAttribute('data-code');
  await first.locator('.folder-search-link').click();
  await expect(page).toHaveURL(/\/search\?q=/);   // the top bar's search: only the results
  await expect(page.locator('#search-count')).toContainText('Βρέθηκ');
  await expect(page.locator('#search-results')).toContainText(code);
  await evidence(page, 'r6g-folder-search', { clip: { x: 0, y: 0, width: 1440, height: 620 } });
});

// R6i (owner, 2026-11-25): a folder's automatic assignment applied to the protocols already in it, as the administrator
// chooses each time (not completed / all / the year in use); no e-mails
test('a folder\'s automatic assignment applied to its existing protocols (R6i)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  const n = String(Date.now()).slice(-6);
  const code = `Φ.R6i.${n}`;
  await login(page, 'admin');
  // a folder without rules, and a protocol in it
  await page.goto('/keep');
  await page.locator('#folder-new').click();
  await page.locator('#f-fakelos').fill(code);
  await page.locator('#folder-save').click();
  await expect(page.locator('#app-toasts .toast').last()).toContainText('προστέθηκε');
  await page.goto('/home');
  await fillProtocol(page, { thema: `R6i υπάρχον πρωτόκολλο ${n}`, fakelos: code });
  await saveProtocol(page);
  const protocolUrl = page.url();

  // then a rule: the existing protocol is not assigned by it…
  await page.goto(`/keep?q=${encodeURIComponent(code)}`);
  const row = page.locator(`.folder-row[data-code="${code}"]`);
  await row.getByRole('button', { name: 'Επεξεργασία' }).click();
  await page.locator('#folder-rules').getByLabel('Συγγραφέας Δοκιμών').first().check();
  await page.locator('#folder-save').click();
  await expect(page.locator('#app-toasts .toast').last()).toContainText('ενημερώθηκε');

  // …until applied to it. R6za (owner, 2026-12-18): the save keeps the form open with the question already asked
  // (before, «Αποθήκευση» closed the form and the folder had to be opened again)
  const box = page.locator('#folder-apply');
  await expect(page.locator('#folder-apply-saved')).toContainText('στο 1 υπάρχον πρωτόκολλο του φακέλου;');
  await expect(page.locator('#folder-apply-close')).toHaveText('Όχι τώρα');
  await box.scrollIntoViewIfNeeded();
  await evidence(page, 'r6za-after-save', { clip: await page.locator('#folder-form').boundingBox() });
  // «Όχι τώρα» closes the form; opened again, the button asks as before (R6i)
  await page.locator('#folder-apply-close').click();
  await expect(page.locator('#folder-form')).toHaveCount(0);
  await row.getByRole('button', { name: 'Επεξεργασία' }).click();
  await expect(page.locator('#folder-apply-open')).toContainText('Εφαρμογή και στο 1 υπάρχον πρωτόκολλο του φακέλου');
  await page.locator('#folder-apply-open').click();
  await expect(box).toContainText('Σε ποια υπάρχοντα πρωτόκολλα');
  await expect(box.locator('label[for="apply-open"]')).toContainText('(1 πρωτόκολλο αλλάζει)');
  await expect(box.locator('#apply-open')).toBeChecked();
  await box.scrollIntoViewIfNeeded();
  await evidence(page, 'r6i-apply-choice', { clip: await page.locator('#folder-form').boundingBox() });
  await page.locator('#folder-apply-run').click();
  await expect(page.locator('#app-toasts .toast').last()).toContainText('εφαρμόστηκε σε 1 πρωτόκολλο (χωρίς e-mail)');

  // the protocol is now hers
  await page.goto(protocolUrl);
  const handlers = await page.locator('#f-handle option').evaluateAll((os) => os.filter((o) => o.selected).map((o) => o.textContent.trim()));
  expect(handlers).toContain('Συγγραφέας Δοκιμών');
});

// R6zb (owner, 2026-12-22): users taken out of a folder's settings can be taken out of its existing protocols too; the
// completed ones («Διεκπεραιώθηκε») stay as they are unless asked
test('users removed from a folder are removed from its existing protocols, when asked (R6zb)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1200 });
  const n = String(Date.now()).slice(-6);
  const code = `Φ.R6zb.${n}`;
  await login(page, 'admin');
  await page.goto('/keep');
  await page.locator('#folder-new').click();
  await page.locator('#f-fakelos').fill(code);
  await page.locator('#folder-rules').getByLabel('Συγγραφέας Δοκιμών').first().check();
  await page.locator('#folder-save').click();
  await expect(page.locator('#app-toasts .toast').last()).toContainText('προστέθηκε');
  // two protocols that the folder assigns to her; the second is completed
  const urls = [];
  for (const completed of [false, true]) {
    await page.goto('/home');
    await fillProtocol(page, { thema: `R6zb πρωτόκολλο ${completed ? 'διεκπεραιωμένο' : 'ανοιχτό'} ${n}`, fakelos: code, ...(completed ? { diekp_date: '22/12/2026' } : {}) });
    await saveProtocol(page);
    urls.push(page.url());
  }

  await page.goto(`/keep?q=${encodeURIComponent(code)}`);
  const row = page.locator(`.folder-row[data-code="${code}"]`);
  await row.getByRole('button', { name: 'Επεξεργασία' }).click();
  await page.locator('#folder-rules').getByLabel('Συγγραφέας Δοκιμών').first().uncheck();
  await page.locator('#folder-save').click();
  const box = page.locator('#folder-remove');
  await expect(box).toContainText('Αφαιρέσατε χρήστες από την αυτόματη ανάθεση');
  await expect(box.getByLabel(/Συγγραφέας Δοκιμών · Διεκπεραίωση/)).toBeChecked();
  await expect(page.locator('#remove-completed')).not.toBeChecked();
  await expect(page.locator('#remove-completed-note')).toContainText('Το 1 διεκπεραιωμένο δεν αλλάζει');
  await expect(page.locator('#folder-remove-run')).toHaveText('Αφαίρεση από 1 πρωτόκολλο');
  await box.scrollIntoViewIfNeeded();
  await evidence(page, 'r6zb-after-save', { clip: await page.locator('#folder-form').boundingBox() });
  await page.locator('#remove-completed').check();
  await expect(page.locator('#folder-remove-run')).toHaveText('Αφαίρεση από 2 πρωτόκολλα');
  await expect(page.locator('#remove-completed-note')).toContainText('δεν θα φαίνεται πια');
  await evidence(page, 'r6zb-with-completed', { clip: await box.boundingBox() });
  await page.locator('#remove-completed').uncheck();
  await expect(page.locator('#folder-remove-run')).toHaveText('Αφαίρεση από 1 πρωτόκολλο');
  await page.locator('#folder-remove-run').click();
  await expect(page.locator('#app-toasts .toast').last()).toContainText('αφαιρέθηκαν από 1 πρωτόκολλο');
  await expect(page.locator('#folder-form')).toHaveCount(0);

  const handlers = async (url) => {
    await page.goto(url);
    return page.locator('#f-handle option').evaluateAll((os) => os.filter((o) => o.selected).map((o) => o.textContent.trim()));
  };
  expect(await handlers(urls[0])).not.toContain('Συγγραφέας Δοκιμών');
  expect(await handlers(urls[1])).toContain('Συγγραφέας Δοκιμών');

  // later: the button in the folder's form
  await page.goto(`/keep?q=${encodeURIComponent(code)}`);
  await row.getByRole('button', { name: 'Επεξεργασία' }).click();
  await page.locator('#folder-remove-open').click();
  await expect(box.getByLabel(/Συγγραφέας Δοκιμών · Διεκπεραίωση/)).not.toBeChecked();
  await expect(page.locator('#folder-remove-run')).toBeDisabled();
});

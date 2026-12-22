// R6n (owner, 2026-12-02): three pages of the administrator's user menu are sections of Ρυθμίσεις now:
// «Λογότυπο και banner» after Υπηρεσία/Οργανισμός, the page «Προτεινόμενος φάκελος» under the settings of the same name,
// «Έντυπη σφραγίδα» after Συνημμένα. The old addresses lead there; the menu no longer lists them.
const { test, expect } = require('@playwright/test');
const { login, evidence } = require('./helpers');

test('the three pages are sections of Ρυθμίσεις, no longer in the user menu (R6n)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'admin');
  await page.goto('/home/list');
  await page.locator('nav.app-topbar #nav-user').click();
  const menu = page.locator('.user-menu');
  await expect(menu.getByRole('link', { name: 'Ρυθμίσεις' })).toBeVisible();
  for (const gone of ['Λογότυπο και banner', 'Προτεινόμενος φάκελος', 'Έντυπη Σφραγίδα']) {
    await expect(menu.getByRole('link', { name: gone })).toHaveCount(0);
  }
  await evidence(page, 'r6n-user-menu', { clip: { x: 840, y: 0, width: 600, height: 620 } });
  await page.keyboard.press('Escape');

  await page.goto('/settings');
  const nav = page.locator('.settings-nav');
  // S06 (owner, 2026-12-03): «Ασφάλεια σύνδεσης» (two-step sign-in) after «Λογότυπο και banner»; R6p: «Αντίγραφα ασφαλείας» after «Κάδος»
  await expect(nav.locator('.settings-nav-item')).toHaveText(['Υπηρεσία/Οργανισμός', 'Λογότυπο και banner', 'Ασφάλεια σύνδεσης', 'Αρίθμηση και έλεγχοι',
    'Λίστες και αναζήτηση', 'Καταχώριση', 'Προτεινόμενος φάκελος', 'Ονομασίες αποστολέων', 'Δικαιώματα', 'Συνημμένα', 'Έντυπη σφραγίδα', 'Κάδος',
    'Αντίγραφα ασφαλείας', 'Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)', 'Λογαριασμός εισερχομένων', 'Εισερχόμενα', 'Ειδοποιήσεις', 'Επαφές και προώθηση']);   // AR01c: after the backups

  // Λογότυπο και banner: its page, no settings form of its own
  await nav.locator('[data-section="branding"]').click();
  await expect(page).toHaveURL(/section=branding/);
  await expect(page.locator('#branding-logo-needs')).toContainText('512 × 512');
  await expect(page.locator('#settings-save')).toHaveCount(0);
  await expect(page.locator('h1')).toHaveCount(1);
  await evidence(page, 'r6n-branding', { fullPage: true });

  // Έντυπη σφραγίδα: the designer, its buttons on top; a change shows in the preview and is saved
  await nav.locator('[data-section="stamp"]').click();
  await expect(page).toHaveURL(/section=stamp/);
  await expect(page.locator('#stamp-preview')).toBeVisible();
  await expect(page.locator('#stamp-save')).toBeVisible();
  await expect(page.locator('#settings-save')).toHaveCount(0);
  await page.locator('#stamp-save').click();
  await expect(page.locator('#app-toasts .toast', { hasText: 'Η σφραγίδα αποθηκεύτηκε' })).toBeVisible();
  await page.evaluate(() => document.querySelectorAll('#app-toasts .toast').forEach((t) => t.remove()));
  await evidence(page, 'r6n-stamp', { fullPage: true });

  // Προτεινόμενος φάκελος: the settings first, then the state, learning and rules; saving the settings updates the state
  await nav.locator('[data-section="suggestions"]').click();
  await expect(page).toHaveURL(/section=suggestions/);
  const mode = page.locator('#s-folderSuggestMode');
  const before = await mode.inputValue();
  const other = before === 'rules' ? 'learn' : 'rules';
  const label = { rules: 'Μόνο από κανόνες', learn: 'Από κανόνες και από εκμάθηση' }[other];
  try {
    await mode.selectOption(other);
    await page.locator('#settings-save').click();
    await expect(page.locator('#suggest-state')).toContainText(label);
    await expect(page.locator('#suggest-learn')).toBeVisible();
    await expect(page.locator('#rules-table, #rule-new').first()).toBeVisible();
    await page.evaluate(() => document.querySelectorAll('#app-toasts .toast').forEach((t) => t.remove()));   // the picture: no toast over the title
    await evidence(page, 'r6n-suggestions', { fullPage: true });
  } finally {
    await page.locator('#s-folderSuggestMode').selectOption(before);
    await page.locator('#settings-save').click();
    await expect(page.locator('#s-folderSuggestMode')).toHaveValue(before);
  }

  // the old addresses (bookmarks, links in old notes) open the sections
  for (const [old, section] of [['/branding', 'branding'], ['/stamp', 'stamp'], ['/folder-suggestions', 'suggestions']]) {
    await page.goto(old);
    await expect(page).toHaveURL(new RegExp(`/settings\\?section=${section}$`));
    await expect(page.locator(`.settings-nav-item.active[data-section="${section}"]`)).toBeVisible();
  }
});

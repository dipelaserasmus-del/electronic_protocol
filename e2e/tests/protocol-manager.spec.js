// S08 (owner, 2026-12-05): the fifth role «Υπεύθυνος Πρωτοκόλλου» (DevSeeder user «ypeuthynos»): the administrator's
// powers over protocols, under the same switch («Έλεγχοι καταχώρισης» off: number, date, delete), the missing numbers,
// the whole trash; no administration. The missing numbers are no longer shown to assigners.
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol } = require('./helpers');

async function as(page, username) {
  await page.context().clearCookies();
  await login(page, username);
}

test('the users page offers the role and says what it does (S08)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/users');
  const card = page.locator('.card', { hasText: 'Υπεύθυνος Πρωτοκόλλου' }).filter({ hasText: 'όπως ο Διαχειριστής' });
  await expect(card.first()).toBeVisible();
  await page.locator('#user-new').click();
  const role = page.locator('#f-role_id');
  await role.selectOption({ label: 'Υπεύθυνος Πρωτοκόλλου' });
  await expect(page.locator('#role-help')).toContainText('Δεν έχει πρόσβαση στη Διαχείριση');
  const labels = await role.locator('option').allTextContents();
  expect(labels.filter((l) => l.trim() && !l.includes('—')).map((l) => l.trim()))
    .toEqual(['Διαχειριστής', 'Υπεύθυνος Πρωτοκόλλου', 'Αναθέτων', 'Συγγραφέας', 'Αναγνώστης']);
  await evidence(page, 's08-users-role', { fullPage: true });
});

test('a protocol manager fills a missing number, deletes and restores, with the checks off (S08)', async ({ page }) => {
  const stamp = Date.now();
  const year = new Date().getFullYear();
  await login(page, 'admin');
  const previous = await setSetting(page, 'protocolValidate', 0);
  try {
    await as(page, 'ypeuthynos');
    // no administration in the user menu
    await page.goto('/home/list');
    await page.locator('nav.app-topbar #nav-user').click();
    const menu = page.locator('.user-menu-manage');
    await expect(menu.getByRole('link', { name: 'Κάδος' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Χρήστες' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Ρυθμίσεις' })).toHaveCount(0);
    await evidence(page, 's08-manager-menu', { clip: { x: 840, y: 0, width: 600, height: 520 } });
    await page.keyboard.press('Escape');

    // leave one number out: the manager chooses the number, as the administrator does
    await page.goto('/home');
    const free = Number(await page.locator('#f-protocolnum').getAttribute('placeholder'));
    await page.locator('#f-protocolnum').fill(String(free + 1));
    await fillProtocol(page, { thema: `S08 μετά το κενό ${stamp}`, fakelos: 'first' });
    await saveProtocol(page);

    await page.goto('/home/list');
    await expect(page.locator('#numberGaps')).toBeVisible();
    const gap = page.locator('.gap-row', { hasText: `${free}/${year} ΚΕΝΟ` });
    await expect(gap).toBeVisible();
    await evidence(page, 's08-manager-gap', { clip: { x: 0, y: 0, width: 1440, height: 560 } });
    await gap.getByRole('link', { name: `Καταχώριση με αριθμό ${free}` }).click();
    await expect(page.locator('#f-protocolnum')).toHaveValue(String(free));
    await fillProtocol(page, { thema: `S08 στο κενό ${stamp}`, fakelos: 'first' });
    await saveProtocol(page);
    await expect(page).toHaveTitle(new RegExp(`Πρωτόκολλο ${free}/${year}`));
    await page.goto('/home/list');
    await expect(page.locator('.gap-row', { hasText: `${free}/${year} ΚΕΝΟ` })).toHaveCount(0);

    // delete the one after the gap: to the trash
    await page.goto(`/protocol/${free + 1}/${year}`);
    await page.getByRole('button', { name: 'Διαγραφή' }).click();
    await Promise.all([page.waitForURL(/\/home\/list/), page.locator('#app-confirm [data-confirm-yes]').click()]);
    await expect(page.locator('main > .alert')).toHaveText(`Το πρωτόκολλο ${free + 1}/${year} μεταφέρθηκε στον κάδο.`);

    // the trash: everything, restore yes, delete for good no
    await page.goto('/trash?tab=protocols');
    await expect(page.locator('#trash-protocols-info')).not.toContainText('μόνο όσα καταχωρίσατε');
    const row = page.locator('.trash-protocol-row', { hasText: `S08 μετά το κενό ${stamp}` });
    await expect(row.getByRole('button', { name: 'Επαναφορά' })).toBeVisible();
    await expect(page.locator('[data-action="purge-protocol"]')).toHaveCount(0);
    await evidence(page, 's08-manager-trash', { clip: { x: 0, y: 0, width: 1440, height: 520 } });
    await row.getByRole('button', { name: 'Επαναφορά' }).click();
    await page.locator('#app-confirm [data-confirm-yes]').click();
    await expect(page.locator('#app-toasts .toast').last()).toContainText(`${free + 1}/${year}`);
  } finally {
    await as(page, 'admin');
    await setSetting(page, 'protocolValidate', previous);
  }
});

test('with the checks on, the manager neither chooses the number nor deletes (S08)', async ({ page }) => {
  await login(page, 'admin');
  const previous = await setSetting(page, 'protocolValidate', 1);
  try {
    await as(page, 'ypeuthynos');
    await page.goto('/home');
    await expect(page.locator('input#f-protocolnum')).toHaveCount(0);
    await expect(page.getByText(/Δίνεται κατά την αποθήκευση/)).toBeVisible();
    await page.goto('/home/list');
    await page.locator('.protocol-row a').first().click();
    await expect(page.locator('#protocol-form')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Διαγραφή' })).toHaveCount(0);
    await expect(page.locator('#form-save')).toBeEnabled();   // but saves any protocol
  } finally {
    await as(page, 'admin');
    await setSetting(page, 'protocolValidate', previous);
  }
});

test('assigners no longer see the missing numbers (S08)', async ({ page }) => {
  await login(page, 'ypeuthynos');
  await page.goto('/home/list');
  await expect(page.locator('#numberGaps')).toBeVisible();   // the demo data has missing numbers this year (A02)

  await as(page, 'anathetis');
  await page.goto('/home/list');
  await expect(page.locator('h1')).toBeVisible();
  await expect(page.locator('#numberGaps')).toHaveCount(0);
  await expect(page.locator('.gap-row')).toHaveCount(0);
  await evidence(page, 's08-assigner-no-gaps', { clip: { x: 0, y: 0, width: 1440, height: 300 } });
});

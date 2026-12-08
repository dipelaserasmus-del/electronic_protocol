// AR01b (owner, 2026-12-07): detaching an old year, step 1 in the browser: «Κλείδωμα & απόκρυψη…» with every gate
// ✓, the two confirmations, the year typed and the password; the scheduler checks the year against its package and
// hides it (gone from the search, /protocol/1/2015 points to ΑΡΙΑΔΝΗ, a related number 1/2015 is the archive tag, the
// backups page names it locked); «Επαναφορά» brings it back. Step 2 waits a day after the lock: PHPUnit proves it
// (tests/Feature/DetachYearRemovalTest.php).
//
// The fixture is an invented closed year 2015 with a checked package and a checked full backup of the last 24 hours,
// made by a seeder right before this spec (the demo has the current year only):
//
//     php artisan db:seed --force --class=OldYearSeeder      (./dev.sh artisan … on the dev stack)
//
// Without it (CI, a stack where it was not run) the test is skipped with that message. It needs the «scheduler».
const { test, expect } = require('@playwright/test');
const { login, evidence, search, setSetting } = require('./helpers');

const YEAR = 2015;
const ARIADNE = 'https://ariadne.example.test';

test('old years: a year locked and hidden after its check, then back with «Επαναφορά» (AR01b)', async ({ page }) => {
  test.setTimeout(420000);   // the scheduler looks once a minute
  await login(page, 'admin');
  await page.goto('/old-years');
  const row = page.locator(`.old-year-row[data-year="${YEAR}"]`);
  test.skip((await row.count()) === 0, `no invented year ${YEAR}: run «php artisan db:seed --force --class=OldYearSeeder» first`);
  // a run cut short left it locked: back first
  if ((await row.getAttribute('data-detach')) === 'locked') {
    await row.locator('.detach-unlock').click();
    await page.locator('#app-confirm [data-confirm-yes]').click();
    await expect(row).toHaveAttribute('data-detach', 'open');
  }
  test.skip((await row.locator('.detach-lock').count()) === 0, `the year ${YEAR} has no checked package: run the OldYearSeeder first`);

  const previous = await setSetting(page, 'ariadneUrl', ARIADNE);
  try {
    await page.goto('/old-years');
    await row.locator('.detach-lock').click();
    const card = page.locator('#lock-confirm');
    await expect(card).toBeVisible();
    // every gate ✓ (a backup older than 24 hours: run the seeder again)
    await expect(card.locator('.lock-gate[data-ok="0"]'), 'every gate passes (run the OldYearSeeder again)').toHaveCount(0);
    await expect(card.locator('.lock-gate[data-ok="1"]')).toHaveCount(6);
    await card.locator('#lock-ariadne').check();
    await card.locator('#lock-second-copy').check();
    await card.locator('#lock-year').fill(String(YEAR));
    await card.locator('#lock-password').fill('password');
    await evidence(page, 'ar01b-lock-confirm', { fullPage: true });
    await card.locator('#lock-go').click();
    await expect(page.locator('#archive-message')).toContainText('Ελέγχεται στο παρασκήνιο· το έτος δεν αλλάζει πια.');
    await expect(row).toHaveAttribute('data-detach', /lock_requested|locking|locked/);
    await evidence(page, 'ar01b-locking', { fullPage: true });

    // the scheduler checks it and hides it (the page follows it with wire:poll)
    await expect(row).toHaveAttribute('data-detach', 'locked', { timeout: 300000 });
    await expect(row.locator('.detach-state')).toContainText('Κλειδωμένο');
    await expect(row.locator('.detach-remove')).toBeDisabled();
    await expect(row.locator('.detach-remove-after')).toContainText('από ');
    await expect(row.locator('.detach-ariadne')).toHaveAttribute('href', `${ARIADNE}/${YEAR}`);
    await evidence(page, 'ar01b-locked', { fullPage: true });

    // gone from the search; the list says where it is
    const results = await search(page, { year: String(YEAR), thema: 'Ανεμόμυλου' });
    await expect(results).not.toContainText('Φάρος Ανεμόμυλου');
    await page.goto('/home/list');
    await expect(page.locator('#list-detached-note')).toContainText(`Το έτος ${YEAR} βρίσκεται στο αρχείο ΑΡΙΑΔΝΗ`);
    // a related number 1/2015 of a current protocol is the archive tag, linked to ΑΡΙΑΔΝΗ
    const related = await search(page, { year: '', sxetiko: `1/${YEAR}` });
    await related.locator('#search-results a[href*="/home/"]').first().click();
    const tag = page.locator(`#related-box .related-pill.tag-archive[data-tag="1/${YEAR}"]`);
    await expect(tag).toBeVisible();
    await expect(tag).toHaveAttribute('title', 'Στο αρχείο ΑΡΙΑΔΝΗ (το έτος αποσπάστηκε)');
    await expect(tag.locator('.related-ariadne')).toHaveAttribute('href', `${ARIADNE}/${YEAR}/protocol/1`);
    await evidence(page, 'ar01b-related-archive-tag', { fullPage: false });

    // its address points to ΑΡΙΑΔΝΗ
    const response = await page.goto(`/protocol/1/${YEAR}`);
    expect(response.status()).toBe(404);
    await expect(page.getByRole('link', { name: 'Άνοιγμα στην ΑΡΙΑΔΝΗ' })).toHaveAttribute('href', `${ARIADNE}/${YEAR}/protocol/1`);
    await evidence(page, 'ar01b-protocol-in-ariadne', { fullPage: true });

    // the backups page names it locked
    await page.goto('/backups');
    await expect(page.locator('#detached-years')).toContainText(`Κλειδωμένα, ακόμη μέσα στα αντίγραφα: ${YEAR}`);
    await evidence(page, 'ar01b-backups-note', { fullPage: false });

    // «Επαναφορά»: back in the application, as it was
    await page.goto('/old-years');
    await row.locator('.detach-unlock').click();
    await expect(page.locator('#app-confirm')).toContainText(`Να επιστρέψει το ${YEAR} στην εφαρμογή;`);
    await page.locator('#app-confirm [data-confirm-yes]').click();
    await expect(page.locator('#archive-message')).toContainText(`Το ${YEAR} επέστρεψε στην εφαρμογή, όπως ήταν.`);
    await expect(row).toHaveAttribute('data-detach', 'open');
    await evidence(page, 'ar01b-unlocked', { fullPage: true });
    const again = await search(page, { year: String(YEAR), thema: 'Ανεμόμυλου' });
    await expect(again.locator('#search-results')).toContainText('Φάρος Ανεμόμυλου');
  } finally {
    await setSetting(page, 'ariadneUrl', previous);
  }
});

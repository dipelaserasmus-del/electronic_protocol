// AR05 (owner, 2026-12-08): the search results say how many protocols ΑΡΙΑΔΝΗ finds in the old years, with a button
// that opens the same search there; only when ΑΡΙΑΔΝΗ finds something, and only with «Αναζήτηση και στην ΑΡΙΑΔΝΗ» on
// (Ρυθμίσεις → Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)). The server asks ΑΡΙΑΔΝΗ (/search/ariadne → its /search/count), so the
// results never wait for it.
//
// 1. Always (CI too): ΑΡΙΑΔΝΗ unreachable → the search works as before, no box.
// 2. The box's wiring, with /search/ariadne answered by the test (needs a year detached, e.g. the OldYearSeeder's 2015
//    locked; skipped otherwise, as in CI).
// 3. Against a real ΑΡΙΑΔΝΗ with invented data (the evidence of AR05): only with ARIADNE_E2E=<ΑΡΙΑΔΝΗ's address as the
//    browser reaches it>, the app started with ARIADNE_INTERNAL_URL=<the same as the server reaches it> and 2015 locked:
//
//      php artisan db:seed --force --class=OldYearSeeder   (then lock 2015: Παλαιά έτη (ΑΡΙΑΔΝΗ), or YearDetach)
//      ARIADNE_E2E=http://localhost:8093 APP_URL=http://localhost:8091 EVIDENCE=AR05 ./dev.sh e2e ariadne-search
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting } = require('./helpers');

const REAL = process.env.ARIADNE_E2E || '';

async function withSettings(page, values, fn) {
  const previous = {};
  for (const [k, v] of Object.entries(values)) previous[k] = await setSetting(page, k, v);
  try {
    await fn();
  } finally {
    for (const [k, v] of Object.entries(previous).reverse()) await setSetting(page, k, v);
  }
}

test('ΑΡΙΑΔΝΗ unreachable: the search works as before, no box (AR05)', async ({ page }) => {
  test.skip(REAL !== '', 'with a real ΑΡΙΑΔΝΗ the server asks its own address (ARIADNE_INTERNAL_URL)');
  await login(page, 'admin');
  await withSettings(page, { ariadneUrl: 'http://127.0.0.1:9', ariadneSearch: '1' }, async () => {
    await page.goto('/search?q=' + encodeURIComponent('αίτηση'));
    await expect(page.locator('#search-count')).toBeVisible();
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#search-ariadne .alert')).toHaveCount(0);
    await expect(page.locator('#search-ariadne:visible')).toHaveCount(0);
  });
});

test('the box from ΑΡΙΑΔΝΗ\'s answer: the count, «επίσης», the button (AR05)', async ({ page }) => {
  test.skip(REAL !== '', 'the real ΑΡΙΑΔΝΗ is used by the next test');
  await login(page, 'admin');
  await withSettings(page, { ariadneUrl: 'http://archive.example.test', ariadneSearch: '1' }, async () => {
    const asked = [];
    await page.route('**/search/ariadne**', async (route) => {
      asked.push(route.request().url());
      const found = Number(new URL(route.request().url()).searchParams.get('found'));
      await route.fulfill({ status: 200, contentType: 'text/html', body:
        '<div class="alert alert-light border d-flex flex-wrap align-items-center gap-2 py-2" role="status">'
        + `<div class="me-auto">Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν${found > 0 ? ' επίσης' : ''} 12 πρωτόκολλα (2015: 12).</div>`
        + '<a id="search-ariadne-open" class="btn btn-sm btn-outline-primary" href="http://archive.example.test/search?q=x" target="_blank" rel="noopener">Αναζήτηση στην ΑΡΙΑΔΝΗ</a></div>' });
    });
    await page.goto('/search?q=' + encodeURIComponent('αίτηση'));
    await expect(page.locator('#search-count')).toBeVisible();
    const slot = page.locator('#search-ariadne');
    test.skip((await slot.count()) === 0, 'no year detached on this stack (run the OldYearSeeder and lock 2015)');
    await expect(slot).toBeVisible();
    await expect(slot).toContainText('βρέθηκαν επίσης 12 πρωτόκολλα (2015: 12)');
    const open = page.locator('#search-ariadne-open');
    await expect(open).toHaveAttribute('target', '_blank');
    await expect(open).toHaveAttribute('href', /^http:\/\/archive\.example\.test\/search\?/);
    expect(asked).toHaveLength(1);
    expect(asked[0]).toMatch(/[?&]years=\d{4}/);
    expect(asked[0]).toMatch(/[?&]found=[1-9]/);
  });
});

test('evidence against a real ΑΡΙΑΔΝΗ (AR05)', async ({ page, context }) => {
  test.skip(REAL === '', 'set ARIADNE_E2E to a local ΑΡΙΑΔΝΗ with invented data (see the top of this file)');
  test.setTimeout(120000);
  await login(page, 'admin');
  await withSettings(page, { ariadneUrl: REAL, ariadneSearch: '1' }, async () => {
    // the setting, as an administrator sees it
    await page.goto('/settings?section=archive');
    await expect(page.locator('#s-ariadneSearch')).toBeChecked();
    await evidence(page, 'ar05-settings');

    // found here and in ΑΡΙΑΔΝΗ
    await page.goto('/search?q=' + encodeURIComponent('Δοκιμής'));
    const box = page.locator('#search-ariadne .alert');
    await expect(box).toContainText(/βρέθηκαν επίσης \d+ πρωτόκολλα \(2015: \d+\)/);
    await evidence(page, 'ar05-quick-search-both');

    // found only in ΑΡΙΑΔΝΗ
    await page.goto('/search?q=' + encodeURIComponent('αρχειακό'));
    await expect(page.locator('#search-count')).toHaveText(/Δεν βρέθηκε κανένα πρωτόκολλο/);
    await expect(box).toContainText('Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν 12 πρωτόκολλα (2015: 12).');
    await evidence(page, 'ar05-quick-search-only-ariadne');

    // the button opens the same search in ΑΡΙΑΔΝΗ, in a new tab
    const [tab] = await Promise.all([context.waitForEvent('page'), page.locator('#search-ariadne-open').click()]);
    await tab.waitForLoadState();
    await expect(tab).toHaveURL(/\/search\?.*q=/);
    await expect(tab.locator('body')).toContainText('αρχειακό θέμα');
    await evidence(tab, 'ar05-ariadne-opened');
    await tab.close();

    // a search ΑΡΙΑΔΝΗ cannot run (only the pending ones): no box
    await page.goto('/search?q=' + encodeURIComponent('Δοκιμής είναι:εκκρεμές'));
    await expect(page.locator('#search-count')).toBeVisible();
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#search-ariadne')).toHaveCount(0);

    // the advanced search: the year it fills in is in ΘΗΣΕΑΣ (no box); cleared, the old years are asked too
    await page.goto('/find');
    await page.fill('#s-year', '');
    await page.fill('#s-thema', 'αρχειακό');
    await page.click('#search-submit');
    await expect(box).toContainText('βρέθηκαν 12 πρωτόκολλα (2015: 12)');
    await page.evaluate(() => window.scrollTo(0, document.querySelector('#search-form').getBoundingClientRect().bottom + window.scrollY - 140));
    await evidence(page, 'ar05-advanced-search');
  });
});

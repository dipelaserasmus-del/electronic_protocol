// AR01a (owner, 2026-12-07): «Παλαιά έτη (ΑΡΙΑΔΝΗ)»: an administrator asks for a closed year's package, the scheduler
// writes it into the archive folder and checks it there, and the package opens with no application at all (its
// index.html from the disk, file://): search, a protocol's page, its files.
// The demo has protocols of the current year only: the test makes the year in use the next one (so the current year
// is closed) and puts it back.
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { login, evidence, setSetting } = require('./helpers');

// the archive folder of the dev stack and of CI: ARCHIVE_DIR empty = storage/archive of the code folder
const ARCHIVE = process.env.ARCHIVE_HOST_DIR || path.join(__dirname, '..', '..', 'storage', 'archive');

test('old years: a closed year written as a package, checked, and readable with no application (AR01a)', async ({ page }) => {
  test.setTimeout(420000);   // the scheduler checks once a minute
  await login(page, 'admin');

  // the menu has the page, for administrators
  await page.goto('/home/list');
  await page.locator('nav.app-topbar #nav-user').click();
  await expect(page.getByRole('link', { name: 'Παλαιά έτη (ΑΡΙΑΔΝΗ)' })).toBeVisible();

  const year = new Date().getFullYear();
  const previous = await setSetting(page, 'yearInUse', String(year + 1));
  try {
    await page.goto('/old-years');
    await expect(page.getByRole('heading', { name: 'Παλαιά έτη (ΑΡΙΑΔΝΗ)' })).toBeVisible();
    await expect(page.locator('#archive-folder')).toContainText('διαθέσιμος');
    const row = page.locator(`.old-year-row[data-year="${year}"]`);
    const make = row.locator('.package-make');
    const again = (await make.textContent()).includes('Νέο πακέτο');   // a package from an earlier run is there
    await make.click();
    if (again) await page.locator('#app-confirm [data-confirm-yes]').click();   // «Νέο πακέτο» asks first
    await expect(page.locator('#archive-message')).toContainText(`Ζητήθηκε το πακέτο του ${year}`);
    await expect(row).toHaveAttribute('data-status', /queued|running/);   // this request, not a package of an earlier run
    await expect(row.locator('.package-state')).toContainText(/Σε αναμονή|Γράφεται/);
    await evidence(page, 'ar01a-requested', { fullPage: true });

    // the page follows it (wire:poll) until the scheduler has written and checked it
    await expect(row).toHaveAttribute('data-status', 'ok', { timeout: 360000 });
    await expect(row.locator('.package-ok')).toBeVisible();
    await expect(row.locator('.package-ok')).toContainText('Πακέτο ✓');
    await expect(row.locator('.package-checked')).toContainText('ελέγχθηκε');
    await evidence(page, 'ar01a-written', { fullPage: true });

    // the package with no application: index.html from the disk
    const index = path.join(ARCHIVE, String(year), 'index.html');
    test.skip(!fs.existsSync(index), `the archive folder is not on this computer (${ARCHIVE})`);
    await page.goto('file://' + index);
    await expect(page.locator('h1')).toHaveText(`Αρχείο πρωτοκόλλου ${year}`);
    await expect(page.locator('header .what')).toContainText('μόνο για ανάγνωση');
    // a word of a demo subject, typed in capitals and without accents, finds it
    const register = fs.readFileSync(path.join(ARCHIVE, String(year), 'assets', 'register.js'), 'utf8');
    const data = JSON.parse(register.replace(/^window\.ARIADNE_REGISTER = /, '').replace(/;\s*$/, ''));
    const subject = data.rows.find((r) => (r[3] || '').split(/\s+/).some((w) => w.length >= 6))[3];
    const word = subject.split(/\s+/).find((w) => w.length >= 6);
    const typed = word.normalize('NFD').replace(/\p{Mn}/gu, '').toUpperCase();
    await page.locator('#q').fill(typed);
    await expect(page.locator('#results')).toBeVisible();
    await expect(page.locator('#results tbody tr').first()).toContainText(word.replace(/[.,;:]+$/, ''));
    await evidence(page, 'ar01a-package-search', { fullPage: false });
    await page.locator('#results tbody tr a').first().click();
    await expect(page.locator('h1')).toContainText(`/${year}`);
    await expect(page.locator('table.fields')).toContainText('Θέμα');
    await evidence(page, 'ar01a-package-protocol', { fullPage: true });
    // every file link of a protocol's page leads to its file on the disk (review of AR01a: links URL-encoded)
    const { fileURLToPath } = require('url');
    await page.goto('file://' + path.join(ARCHIVE, String(year), 'index.html'));
    for (const href of await page.evaluate(() => [...document.querySelectorAll('nav.months a')].map((a) => a.href))) {
      if (!href.includes('/register/')) continue;
      await page.goto(href);
      for (const p of await page.evaluate(() => [...document.querySelectorAll('table a')].map((a) => a.href))) {
        await page.goto(p);
        for (const f of await page.evaluate(() => [...document.querySelectorAll('ul.files a')].map((a) => a.href))) {
          expect(fs.existsSync(fileURLToPath(f)), f).toBe(true);
        }
      }
    }
    // the register of a month, printable, no JavaScript needed
    await page.goto('file://' + path.join(ARCHIVE, String(year), 'index.html'));
    await page.locator('nav.months a').first().click();
    await expect(page.locator('h1')).toContainText(`Βιβλίο πρωτοκόλλου ${year}`);
  } finally {
    await setSetting(page, 'yearInUse', previous);
  }
});

test('old years: not for other roles (AR01a)', async ({ page }) => {
  await login(page, 'writer');
  const response = await page.goto('/old-years');
  expect(response.status()).toBe(403);
});

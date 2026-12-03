// A01: «Έλεγχοι» (/checks): the integrity checks over a date range, opened from the user menu and from the list's
// gaps notice. The demo data has deliberate gaps (A02), so this year has at least one missing number.
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol, setSetting } = require('./helpers');

// A09: each check's box is closed on load; open it before clicking in it or taking its picture
async function openCheck(page, key) {
  const toggle = page.locator(`#check-${key} .checks-toggle`);
  if ((await toggle.getAttribute('aria-expanded')) !== 'true') await toggle.click();
  await expect(page.locator(`#check-${key}-body`)).toHaveAttribute('class', 'collapse show');   // open, not «collapsing»
}

test('the checks page: a date range, the gaps with their neighbours (A01)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/home/list');
  await page.locator('nav.app-topbar #nav-user').click();
  await page.locator('.user-menu-manage').getByRole('link', { name: 'Έλεγχοι πρωτοκόλλου' }).click();
  await expect(page).toHaveURL(/\/checks/);
  await expect(page.locator('h1')).toHaveText('Έλεγχοι πρωτοκόλλου');
  await expect(page.locator('#checks-summary')).toBeVisible();

  // the checks' period by default (A13: the setting, 6 months); «Φέτος» checks from 1 January
  const year = new Date().getFullYear();
  await page.locator('#checks-year').click();
  await expect(page.locator('#checks-from')).toHaveValue(`01/01/${year}`);
  const gaps = page.locator('#check-gaps');
  await expect(gaps).not.toHaveAttribute('data-count', '0');
  await openCheck(page, 'gaps');
  await expect(page.locator('#checks-summary')).toContainText('ευρήμα');
  const first = gaps.locator('.checks-finding').first();
  await expect(first.locator('.checks-ref')).toContainText(`/${year}`);
  await expect(first.locator('.checks-message')).toContainText(/Λείπ(ει|ουν)/);
  await evidence(page, 'a01-checks', { fullPage: true });

  // a typed range is kept in the address
  await page.locator('#checks-from').fill(`1/1/${year}`);
  await page.locator('#checks-to').fill(`31/1/${year}`);
  await page.locator('#checks-run').click();
  await expect(page).toHaveURL(new RegExp(`from=01%2F01%2F${year}`));
  await expect(page.locator('#checks-to')).toHaveValue(`31/01/${year}`);

  // a wrong range is refused
  await page.locator('#checks-from').fill(`31/1/${year}`);
  await page.locator('#checks-to').fill(`1/1/${year}`);
  await page.locator('#checks-run').click();
  await expect(page.locator('#checks-range .invalid-feedback').filter({ hasText: 'πριν από την αρχική' })).toBeVisible();
});

test('a date out of order on the checks page and in the list\'s line (A03)', async ({ page }) => {
  await login(page, 'admin');
  const previous = await setSetting(page, 'allowWriterChangeDate', 1);
  const pad = (n) => String(n).padStart(2, '0');
  const ddmmyyyy = (d) => `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
  const early = new Date();
  early.setDate(early.getDate() - 20);   // earlier than the last protocol of the demo
  try {
    await page.goto('/home');
    await fillProtocol(page, { thema: `A03 λάθος ημερομηνία ${Date.now()}`, fakelos: 'first', protocoldate: ddmmyyyy(early) });
    await saveProtocol(page);
    const id = page.url().match(/\/home\/(\d+)$/)[1];

    // the list counts it and links to the page: in the gaps band when there are missing numbers (R2w, the dev data
    // has some), else in a band of its own
    await page.goto('/home/list');
    await expect(page.locator('#checks-count, #checks-notice')).toContainText(/\d+ ευρήμα/);
    await evidence(page, 'r2w-one-band', { clip: { x: 0, y: 50, width: 1440, height: 160 } });
    await page.locator('#numberGaps a.alert-link, #checks-notice a.alert-link').first().click();
    await expect(page).toHaveURL(/\/checks/);

    const dates = page.locator('#check-dates');
    await openCheck(page, 'dates');
    await expect(dates.locator('h2, .card-header').first()).toContainText('Ημερομηνίες εκτός σειράς');
    const finding = dates.locator('.checks-finding').filter({ has: page.locator(`a[href$="/home/${id}"]`) });
    await expect(finding.locator('.checks-message')).toContainText('δεν ταιριάζει με τη σειρά των αριθμών');
    await expect(finding.locator('.checks-message')).toContainText('ο προηγούμενος');
    await evidence(page, 'a03-dates', { fullPage: true, clip: await dates.evaluate((el) => {
      const r = el.getBoundingClientRect();   // page coordinates (the card may be below the fold)
      return { x: r.x, y: Math.max(0, r.y + window.scrollY - 10), width: r.width, height: Math.min(r.height + 20, 600) };
    }) });

    // the finding opens the protocol, where the date is corrected; then the check has it no more
    await finding.locator(`a[href$="/home/${id}"]`).click();
    await expect(page).toHaveURL(new RegExp(`/home/${id}$`));
    await page.locator('#f-protocoldate').fill(ddmmyyyy(new Date()));
    await page.locator('#f-protocoldate').press('Tab');
    await page.locator('#protocol-form button[type=submit]').first().click();
    await expect(page.locator('main > .alert', { hasText: 'Οι αλλαγές αποθηκεύτηκαν' })).toBeVisible();
    await page.goto('/checks');
    await expect(page.locator('#check-dates')).toBeVisible();
    await expect(page.locator(`#check-dates a[href$="/home/${id}"]`)).toHaveCount(0);
  } finally {
    await setSetting(page, 'allowWriterChangeDate', previous);
  }
});

test('the same incoming document registered twice (A05)', async ({ page }) => {
  await login(page, 'writer');
  const stamp = Date.now();   // unique per run: an earlier run's protocols must not be alike by subject (A06)
  const inNum = `Φ.5/${stamp}/Δ2`;
  const ids = [];
  for (const thema of [`A05 Πρόσκληση σε ενημέρωση ${stamp}`, `A05 Πρόσκληση σε ενημέρωση ${stamp} (ξανά)`]) {
    await page.goto('/home');
    await fillProtocol(page, {
      thema, fakelos: 'first', in_num: inNum, in_date: '02/01/2025',
      in_topos_ekdosis: 'Δοκιμή', in_arxi_ekdosis: 'Διεύθυνση Δοκιμής', in_paraliptis: 'Διευθυντής',
    });
    await saveProtocol(page);
    ids.push(page.url().match(/\/home\/(\d+)$/)[1]);
  }

  await page.goto('/checks');
  const duplicates = page.locator('#check-duplicates');
  await expect(duplicates.locator('.checks-title')).toHaveText('Πιθανές διπλές καταχωρίσεις');
  await openCheck(page, 'duplicates');
  const finding = duplicates.locator('.checks-finding').filter({ has: page.locator(`a[href$="/home/${ids[1]}"]`) });
  await expect(finding.locator('.checks-message')).toContainText(/^Μοιάζει με το \d+\/\d{4} \(\d\d\/\d\d\/\d{4}\): ίδιος αριθμός εισερχομένου\.$/);
  await evidence(page, 'a05-duplicates-card', { fullPage: true, clip: await duplicates.evaluate((el) => {
    const r = el.getBoundingClientRect();   // page coordinates (the card may be below the fold)
    return { x: r.x, y: Math.max(0, r.y + window.scrollY - 10), width: r.width, height: Math.min(r.height + 20, 400) };
  }) });
});

test('a protocol without an attachment, then with one (A06)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { thema: `A06 χωρίς συνημμένο ${Date.now()}`, fakelos: 'first' });
  await saveProtocol(page);
  const id = page.url().match(/\/home\/(\d+)$/)[1];

  await page.goto('/checks');
  const missing = page.locator('#check-attachments');
  await expect(missing.locator('.checks-title')).toHaveText('Χωρίς συνημμένο');
  await openCheck(page, 'attachments');
  const finding = missing.locator('.checks-finding').filter({ has: page.locator(`a[href$="/home/${id}"]`) });
  await expect(finding.locator('.checks-message')).toHaveText('Δεν έχει συνημμένο αρχείο ούτε ΑΔΑ.');
  await evidence(page, 'a06-missing-card', { fullPage: true, clip: await missing.evaluate((el) => {
    const r = el.getBoundingClientRect();   // page coordinates (the card may be below the fold)
    return { x: r.x, y: Math.max(0, r.y + window.scrollY - 10), width: r.width, height: 160 };
  }) });
  await evidence(page, 'a06-missing-finding', { fullPage: true, clip: await finding.evaluate((el) => {
    const r = el.getBoundingClientRect();   // the dev data has many: the new one's line
    return { x: r.x, y: r.y + window.scrollY - 6, width: r.width, height: r.height + 12 };
  }) });

  // a file added: it leaves the check
  await finding.locator(`a[href$="/home/${id}"]`).click();
  await expect(page).toHaveURL(new RegExp(`/home/${id}$`));
  await page.setInputFiles('#f-uploads', { name: 'a06.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 A06\n') });
  await page.locator('#protocol-form button[type=submit]').first().click();   // same address: wait for the message
  await expect(page.locator('main > .alert', { hasText: 'Οι αλλαγές αποθηκεύτηκαν' })).toBeVisible();
  await page.goto('/checks');
  await expect(page.locator('#check-attachments')).toBeVisible();
  await expect(page.locator(`#check-attachments a[href$="/home/${id}"]`)).toHaveCount(0);
});

test('a pending protocol on the checks page (A04)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  const thema = `A04 Εκκρεμότητα: αναμένεται το έγγραφο ${Date.now()}`;
  await fillProtocol(page, { thema, fakelos: 'first' });
  await saveProtocol(page);
  const id = page.url().match(/\/home\/(\d+)$/)[1];

  await page.goto('/checks');
  const pending = page.locator('#check-pending');
  await expect(pending.locator('.checks-title')).toHaveText('Εκκρεμότητες');
  await openCheck(page, 'pending');
  const finding = pending.locator('.checks-finding').filter({ has: page.locator(`a[href$="/home/${id}"]`) });
  await expect(finding.locator('.checks-message')).toHaveText('Εκκρεμότητα στο θέμα.');
  await expect(finding.locator('.checks-subject')).toHaveText(thema);
  await evidence(page, 'a04-pending-card', { fullPage: true, clip: await pending.evaluate((el) => {
    const r = el.getBoundingClientRect();   // page coordinates (the card may be below the fold)
    return { x: r.x, y: Math.max(0, r.y + window.scrollY - 10), width: r.width, height: 160 };
  }) });
  await evidence(page, 'a04-pending-finding', { fullPage: true, clip: await finding.evaluate((el) => {
    const r = el.getBoundingClientRect();   // the dev data has many protocols without a folder: the new one's line
    return { x: r.x, y: r.y + window.scrollY - 6, width: r.width, height: r.height + 12 };
  }) });
});

test('the list\'s gaps notice links to the checks; readers have no checks (A01)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/home/list');
  const notice = page.locator('#numberGaps');
  if (await notice.count()) {
    await notice.getByRole('link', { name: 'Έλεγχοι' }).click();
    await expect(page).toHaveURL(/\/checks/);
  }

  await page.context().clearCookies();
  await login(page, 'reader');
  const response = await page.goto('/checks');
  expect(response.status()).toBe(403);
});

test('the checks page\'s table: a row per protocol and per missing number, tooltips, sorting, a new window (A07, A08)', async ({ page, context }) => {
  await login(page, 'admin');
  const previous = await setSetting(page, 'protocolValidate', 0);   // the administrator may register a missing number
  try {
    await page.goto('/checks');
    await page.locator('#checks-year').click();   // the demo data has missing numbers this year (A02)
    await expect(page.locator('#checks-from')).toHaveValue(`01/01/${new Date().getFullYear()}`);
    const table = page.locator('#checks-table');
    await expect(table).toBeVisible();
    await expect(table.locator('table')).toHaveClass(/table-striped/);
    await expect(table.locator('thead th')).toHaveText([
      'Αριθμός πρωτοκόλλου ▲', 'Ημ/νία', 'Θέμα', 'Κενά στην αρίθμηση', 'Ημερομηνίες εκτός σειράς', 'Πιθανές διπλές καταχωρίσεις',
      'Χωρίς συνημμένο', 'Εκκρεμότητες', 'Χωρίς φάκελο',
    ]);

    // a check's heading explains it
    await table.locator('button[data-sort="gaps"]').hover();
    await expect(page.getByRole('tooltip', { name: /Αριθμοί που λείπουν/ })).toBeVisible();
    await page.mouse.move(0, 0);
    await expect(page.getByRole('tooltip', { name: /Αριθμοί που λείπουν/ })).toHaveCount(0);
    // A08: a tooltip open when Livewire replaces the table (*Έλεγχος* again, the mouse not moved) goes with it
    await table.locator('button[data-sort="gaps"]').hover();
    await expect(page.getByRole('tooltip', { name: /Αριθμοί που λείπουν/ })).toBeVisible();
    const orphans = () => page.evaluate(() => [...document.querySelectorAll('.tooltip')]
      .filter((t) => !document.querySelector(`[aria-describedby="${t.id}"]`)).length);
    await page.locator('#checks-run').evaluate((b) => b.click());
    await expect.poll(orphans).toBe(0);   // (the new heading, still under the mouse, may show its own)
    await page.mouse.move(0, 0);

    // A08: a missing number is a row of its own, with «Καταχώριση με το N» (in a new window)
    const gap = table.locator('tr.checks-row[data-gap]').first();
    const missing = (await gap.getAttribute('data-gap')).split(/[–/]/)[0];
    await expect(gap.locator('td').nth(2)).toHaveText(/Λείπ(ει|ουν) από την αρίθμηση/);
    const register = gap.locator('td[data-check="gaps"] a.checks-action');
    await expect(register).toHaveText(`Καταχώριση με το ${missing}`);
    await expect(register).toHaveAttribute('target', '_blank');
    await expect(register).toHaveAttribute('href', new RegExp(`/home\\?num=${missing}$`));

    // a protocol's mark says what was found (the A05 test above leaves a possible duplicate in the demo data)
    const row = table.locator('tr.checks-row[data-id][data-duplicates="1"]').first();
    const mark = row.locator('td[data-check="duplicates"] a.checks-mark');
    await mark.hover();
    await expect(page.getByRole('tooltip', { name: /Μοιάζει με/ })).toBeVisible();
    await evidence(page, 'a08-checks-table', { clip: await table.evaluate((el) => {
      const r = el.getBoundingClientRect();   // the table and the tooltip above it
      return { x: r.x, y: Math.max(0, r.y + window.scrollY - 60), width: r.width, height: Math.min(r.height + 70, 700) };
    }) });
    await page.mouse.move(0, 0);

    // sorting in the browser: by number both ways, by a check with the marked rows first
    const numbers = () => table.locator('tr.checks-row').evaluateAll(rows => rows.map(r => Number(r.dataset.num)));
    const up = await numbers();
    expect(up).toEqual([...up].sort((a, b) => a - b));
    await table.locator('button[data-sort="num"]').click();
    await expect(table.locator('th').first()).toHaveAttribute('aria-sort', 'descending');
    expect(await numbers()).toEqual([...up].sort((a, b) => b - a));
    await table.locator('button[data-sort="gaps"]').click();
    const gaps = await table.locator('tr.checks-row').evaluateAll(rows => rows.map(r => Number(r.dataset.gaps)));
    expect(gaps).toEqual([...gaps].sort((a, b) => b - a));
    await table.locator('button[data-sort="subject"]').click();
    await expect(table.locator('button[data-sort="subject"]')).toHaveText('Θέμα ▲');

    // a mark opens its protocol in a new window
    const id = await row.getAttribute('data-id');
    const [popup] = await Promise.all([context.waitForEvent('page'), mark.click()]);
    await expect(popup).toHaveURL(new RegExp(`/home/${id}$`));
    await expect(page).toHaveURL(/\/checks/);
  } finally {
    await setSetting(page, 'protocolValidate', previous);
  }
});

test('the checks page: a quick range runs at once, the boxes open and close, «Χωρίς φάκελο» (A09)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  const thema = `A09 χωρίς φάκελο ${Date.now()}`;
  await fillProtocol(page, { thema });   // no folder: on hold until its content arrives
  await saveProtocol(page);   // R1u: no attachments, so no folder question
  const id = page.url().match(/\/home\/(\d+)$/)[1];

  await page.goto('/checks');
  const table = page.locator('#checks-table');
  await expect(page.locator('#checks-table-body')).toHaveClass(/\bshow\b/);   // the table open on load
  for (const key of ['dates', 'duplicates', 'attachments', 'pending', 'nofolder']) {   // A11: writers have no gaps box
    await expect(page.locator(`#check-${key}-body`)).not.toHaveClass(/\bshow\b/);   // every box closed
  }

  // «10 ημέρες»: the checks run at once (no «Έλεγχος»); a spinner while they run
  const today = new Date();
  const pad = (n) => String(n).padStart(2, '0');
  const ago = new Date(today); ago.setDate(today.getDate() - 9);
  await page.route('**/livewire*/update', async (route) => { await new Promise((r) => setTimeout(r, 600)); await route.continue(); });
  await page.locator('#checks-short').click();
  await expect(page.locator('#checks-loading')).toBeVisible();
  await expect(page.locator('#checks-loading')).toBeHidden();
  await page.unroute('**/livewire*/update');
  await expect(page.locator('#checks-from')).toHaveValue(`${pad(ago.getDate())}/${pad(ago.getMonth() + 1)}/${ago.getFullYear()}`);
  await expect(page.locator('#checks-summary')).toContainText(`από ${pad(ago.getDate())}/${pad(ago.getMonth() + 1)}/${ago.getFullYear()}`);

  // the new protocol: a row with ✓ in «Χωρίς φάκελο», not in «Χωρίς συνημμένο» (on hold) nor, since A10, in
  // «Εκκρεμότητες» (only the word in the subject)
  const row = table.locator(`tr.checks-row[data-id="${id}"]`);
  await expect(row.locator('td[data-check="nofolder"] a.checks-mark')).toHaveCount(1);
  await expect(row.locator('td[data-check="pending"] a.checks-mark')).toHaveCount(0);
  await expect(row.locator('td[data-check="attachments"] a.checks-mark')).toHaveCount(0);

  // its box: closed, opened by its heading; it stays open when the checks run again
  const box = page.locator('#check-nofolder');
  await expect(box.locator('.checks-title')).toHaveText('Χωρίς φάκελο');
  await openCheck(page, 'nofolder');
  const finding = box.locator('.checks-finding').filter({ has: page.locator(`a[href$="/home/${id}"]`) });
  await expect(finding.locator('.checks-message')).toHaveText('Δεν έχει φάκελο.');
  await page.locator('#checks-days').click();
  await expect(page.locator('#checks-summary')).not.toContainText(`από ${pad(ago.getDate())}/`);
  await expect(page.locator('#check-nofolder-body')).toHaveClass(/\bshow\b/);
  await expect(finding).toBeVisible();
  // and the table closes too
  await page.locator('#checks-table .checks-toggle').click();
  await expect(page.locator('#checks-table-body')).toHaveAttribute('class', 'collapse');   // closed, not «collapsing»
  await page.locator('#checks-table .checks-toggle').click();
  await expect(page.locator('#checks-table-body')).toHaveClass(/\bshow\b/);
  await page.mouse.move(0, 0);
  await evidence(page, 'a09-checks', { fullPage: true });
});

test('writers do not see the missing numbers (A11)', async ({ page }) => {
  // the demo data has missing numbers this year (A02): the administrator's list and page show them
  await login(page, 'admin');
  await page.goto('/home/list');
  await expect(page.locator('#numberGaps')).toBeVisible();

  await page.context().clearCookies();
  await login(page, 'writer');
  await page.goto('/home');
  const thema = `A11 χωρίς φάκελο ${Date.now()}`;
  await fillProtocol(page, { thema });   // a protocol of the writer with a finding: «Χωρίς φάκελο»
  await saveProtocol(page);
  const id = page.url().match(/\/home\/(\d+)$/)[1];

  await page.goto('/home/list');
  await expect(page.locator('h1')).toBeVisible();
  await expect(page.locator('#numberGaps')).toHaveCount(0);   // no «Κενά στην αρίθμηση» band
  await expect(page.locator('.gap-row')).toHaveCount(0);
  await expect(page.locator('#checks-notice')).toContainText(/\d+ ευρήμα/);   // the other checks' line instead
  await evidence(page, 'a11-writer-list', { clip: { x: 0, y: 0, width: 1280, height: 260 } });

  await page.locator('#checks-notice a.alert-link').click();
  await expect(page).toHaveURL(/\/checks/);
  await expect(page.locator('#check-gaps')).toHaveCount(0);
  await expect(page.locator('#checks-table thead th')).not.toContainText(['Κενά στην αρίθμηση']);
  await expect(page.locator('#checks-table tr.checks-row[data-gap]')).toHaveCount(0);
  await expect(page.locator(`#checks-table tr.checks-row[data-id="${id}"]`)).toHaveCount(1);
  await page.mouse.move(0, 0);
  await evidence(page, 'a11-writer-checks', { fullPage: true });
});

test('the checks page: «Όλα» and «Δικά μου», as in the list (A12)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  const thema = `A12 χωρίς φάκελο ${Date.now()}`;
  await fillProtocol(page, { thema });   // the writer's own protocol with a finding: «Χωρίς φάκελο»
  await saveProtocol(page);
  const id = page.url().match(/\/home\/(\d+)$/)[1];

  await page.goto('/checks');
  const filters = page.locator('#checks-filters');
  await expect(filters.locator('button')).toHaveText(['Όλα', 'Δικά μου']);
  await expect(filters.locator('[data-filter="all"]')).toHaveAttribute('aria-pressed', 'true');
  const rows = page.locator('#checks-table tr.checks-row');
  const all = await rows.count();
  await expect(page.locator(`#checks-table tr.checks-row[data-id="${id}"]`)).toHaveCount(1);

  await filters.locator('[data-filter="m"]').click();
  await expect(filters.locator('[data-filter="m"]')).toHaveAttribute('aria-pressed', 'true');
  await expect(page).toHaveURL(/filter=m/);
  await expect(page.locator('#checks-summary')).toContainText('στα δικά σας πρωτόκολλα');
  await expect(page.locator(`#checks-table tr.checks-row[data-id="${id}"]`)).toHaveCount(1);
  expect(await rows.count()).toBeLessThan(all);   // the demo data's other protocols are not the writer's
  await page.mouse.move(0, 0);
  await evidence(page, 'a12-checks-mine', { fullPage: true });

  // the address keeps the choice
  await page.reload();
  await expect(filters.locator('[data-filter="m"]')).toHaveAttribute('aria-pressed', 'true');
  await filters.locator('[data-filter="all"]').click();
  await expect(page.locator('#checks-summary')).not.toContainText('δικά σας');
  expect(await rows.count()).toBe(all);
});

// Z04: the screenshots of the manual (docs/manual/img), taken from the running dev stack with its demo data.
// Runs only when asked:   ./dev.sh reset && MANUAL=1 ./dev.sh e2e manual-screens.spec.js
// (a fresh demo database, so the pictures show tidy demo protocols, not the leftovers of other browser tests).
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { login, openInbox, setSetting, fillProtocol, saveProtocol } = require('./helpers');

test.skip(!process.env.MANUAL, 'only with MANUAL=1 (the manual\'s screenshots)');

const DIR = path.join(__dirname, '..', '..', 'docs', 'manual', 'img');

// HD01 / HD02: the manual shows the pages as they are all year, not a holiday's touch
let seasonal = null;
const setSeasonal = async (browser, value) => {
  const page = await browser.newPage();
  await login(page, 'admin');
  const before = await setSetting(page, 'inboxSeasonal', value);
  await page.close();
  return before;
};
test.beforeAll(async ({ browser }) => { seasonal = await setSeasonal(browser, '0'); });
test.afterAll(async ({ browser }) => { await setSeasonal(browser, seasonal ?? '1'); });

/** the page as a user sees it in production: no «(DEV)» in the name */
async function asInProduction(page) {
  await page.evaluate(() => {
    document.querySelectorAll('.app-brand .brand-text > span, .welcome-app-name, title').forEach((el) => { el.textContent = el.textContent.replace(' (DEV)', ''); });
  });
}

async function shot(page, name, options = {}) {
  fs.mkdirSync(DIR, { recursive: true });
  await page.waitForLoadState('networkidle');
  await asInProduction(page);
  await page.screenshot({ path: path.join(DIR, `${name}.png`), ...options });
}

/** a protocol of the demo with an attachment that can be previewed, opened from the list */
async function openProtocolWithFile(page) {
  await page.goto('/home/list');
  const id = await page.locator('.protocol-row:has(.preview-button)').first().getAttribute('data-id');
  await page.goto(`/home/${id}`);
}

// --- the office staff (user manual) ---
test('user: sign in', async ({ page }) => {
  await page.goto('/login');
  await shot(page, 'user-sign-in');
});

test('user: the list', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home/list');
  await shot(page, 'user-list');
});

test('user: an e-mail dropped on the list', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home/list');
  // R7f: an invented e-mail, dropped as from the mail program
  const raw = fs.readFileSync(path.join(__dirname, '..', '..', 'tests', 'fixtures', 'emails', 'synthetic', '04-multiple-attachments.eml')).toString('base64');
  await page.evaluate((b64) => {
    const data = new DataTransfer();
    data.items.add(new File([Uint8Array.from(atob(b64), (c) => c.charCodeAt(0))], 'Αποστολή στοιχείων.eml', { type: 'message/rfc822' }));
    for (const type of ['dragenter', 'dragover', 'drop']) {
      document.body.dispatchEvent(new DragEvent(type, { bubbles: true, cancelable: true, dataTransfer: data }));
    }
  }, raw);
  await expect(page.locator('#list-email-create')).toBeFocused();   // opened in full
  await shot(page, 'user-list-email-drop');
});

test('user: go to a number (R2x)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home/list?page=2');
  const num = (await page.locator('.protocol-row').nth(8).locator('a.stretched-link-row').innerText()).split('/')[0].trim();
  await page.goto('/home/list');
  await page.evaluate(() => localStorage.removeItem('protocolList.gotoMode'));
  await page.reload();
  await page.locator('#list-goto-number').fill(num);
  await page.locator('#list-goto-number').press('Enter');
  await page.locator('.protocol-row.goto-flash').waitFor();
  // the jump scrolls smoothly: wait until the page stands still
  await page.waitForFunction(() => new Promise(r => { const y = scrollY; setTimeout(() => r(scrollY === y), 150); }));
  await shot(page, 'user-list-goto');
});

test('user: a new protocol', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  await shot(page, 'user-new-protocol');
  // R1za: the sections' layout under ⚙ of the protocol page
  await page.locator('#page-prefs').click();
  await page.locator('.page-prefs-menu #layout-reset').waitFor();
  await shot(page, 'user-protocol-layout');
});

test('user: a protocol and its attachments', async ({ page }) => {
  await login(page, 'writer');
  await openProtocolWithFile(page);
  await shot(page, 'user-protocol');
  await shot(page, 'user-protocol-full', { fullPage: true });
  // (no picture of the 👁 preview: the browser of the tests draws no PDF)
});

test('user: the inbox', async ({ page }) => {
  await login(page, 'admin');
  await openInbox(page);
  await shot(page, 'user-inbox');
});

// R5zb: the e-mail beside its form (⚙ «Περιεχόμενο των email»), on a 1920 screen
test('user: the inbox with the e-mail beside the form', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'admin');
  const prefer = (value) => page.evaluate(async (value) => {
    const r = await fetch('/preferences', { method: 'POST', credentials: 'same-origin', body: JSON.stringify({ key: 'inboxMail', value }),
      headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json', 'Content-Type': 'application/json' } });
    return r.ok;
  }, value);
  try {
    expect(await prefer('beside')).toBe(true);
    await openInbox(page);
    const message = page.locator('article.inbox-message:has(.inbox-attachment)').first();
    await message.locator('textarea[id$="-thema"]').click();   // its form worked on: its e-mail beside it
    await message.evaluate((el) => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
    await expect(page.locator(`#pane-${await message.getAttribute('data-uid')}`)).toBeVisible();
    await shot(page, 'user-inbox-beside');
  } finally {
    await prefer('below').catch(() => {});
  }
});

test('user: search', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/find');
  await shot(page, 'user-search');
  await page.goto('/search?q=' + encodeURIComponent('πρόσκληση'));
  await shot(page, 'user-search-results');
});

test('user: printing and the receipt', async ({ page, context }) => {
  await login(page, 'writer');
  await page.goto('/print');
  await shot(page, 'user-print');
  await openProtocolWithFile(page);
  const [receipt] = await Promise.all([context.waitForEvent('page'), page.getByRole('link', { name: 'Απόδειξη' }).click()]);
  await receipt.setViewportSize({ width: 1440, height: 900 });
  await receipt.waitForLoadState('networkidle');
  await asInProduction(receipt);
  await receipt.screenshot({ path: path.join(DIR, 'user-receipt.png') });
});

// R7a: the receipt e-mail, as the dev stack's Mailpit (port 8025) shows it, with the stamp
test('user: the receipt e-mail', async ({ page, baseURL, request }) => {
  const to = `manual-receipt-${Date.now()}@example.test`;
  await login(page, 'admin');
  const previous = await setSetting(page, 'putStamp', '1');
  try {
    await openProtocolWithFile(page);
    if (await page.locator('#f-receipt').isHidden()) await page.locator('#receipt-title .section-toggle').click();
    await page.locator('#f-receipt').fill(to);
    await page.getByRole('button', { name: 'Αποστολή', exact: true }).click();
    await expect(page.locator('#app-toasts .toast').filter({ hasText: 'απόδειξη παραλαβής' }).first()).toBeVisible();
    const box = new URL(baseURL);
    box.port = '8025';
    let id;
    await expect.poll(async () => {
      id = (await (await request.get(`${box.origin}/api/v1/search?query=${encodeURIComponent(`to:${to}`)}`)).json()).messages?.[0]?.ID;
      return id;
    }).toBeTruthy();
    const mail = await page.context().newPage();
    await mail.setViewportSize({ width: 760, height: 900 });
    await mail.goto(`${box.origin}/view/${id}.html`);
    await expect.poll(() => mail.locator('img[alt^="Σφραγίδα:"]').evaluate((el) => el.complete && el.naturalWidth)).toBeGreaterThan(100);
    await mail.screenshot({ path: path.join(DIR, 'user-receipt-email.png'), fullPage: true });
    await mail.close();
  } finally {
    await setSetting(page, 'putStamp', previous);
  }
});

test('user: the notepad', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home/list');
  // N07: a short note, so the picture shows the formatting (emptied afterwards)
  const note = (body) => page.evaluate(async (text) => {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const headers = { 'X-CSRF-TOKEN': token, 'Content-Type': 'application/json', Accept: 'application/json' };
    await fetch('/notes', { method: 'POST', headers, body: JSON.stringify({ body: text, version: 0, force: true }) });
  }, body);
  await note(['# Αυτή την εβδομάδα', '- [ ] Απάντηση στη Διεύθυνση', '- [x] Πρωτόκολλο της εγκυκλίου',
    '**Προθεσμία:** την _Παρασκευή_.', '## Χρήσιμα', '- [Διαύγεια](https://diavgeia.gov.gr)'].join('\n'));
  await page.reload();
  await page.locator('#notepad-tab').click();
  await expect(page.locator('#notepad-editor h1')).toBeVisible();
  await shot(page, 'user-notepad');
  await note('');
});

test('user: the checks and the trash', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/checks');
  await shot(page, 'user-checks');
  await page.goto('/trash');
  await shot(page, 'user-trash');
  // R4s: a file the writer removed, in the tab «Συνημμένα»
  await page.goto('/home');
  await fillProtocol(page, { thema: 'Αίτηση βεβαίωσης σπουδών', fakelos: 'first' });
  await page.setInputFiles('#f-uploads', { name: 'Αίτηση.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n') });
  await expect(page.locator('#attachments .upload-row')).toHaveCount(1);
  await saveProtocol(page);
  await page.locator('#attachments .attachment-row', { hasText: 'Αίτηση.pdf' }).locator('button[title="Στον κάδο"]').click();
  await page.locator('#app-confirm [data-confirm-yes]').click();
  await page.locator('#app-toasts .toast a', { hasText: 'Άνοιγμα κάδου' }).click();
  await expect(page.locator('.trash-row', { hasText: 'Αίτηση.pdf' })).toBeVisible();
  await shot(page, 'user-trash-files');
});

test('user: the user menu', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home/list');
  await page.locator('nav.app-topbar #nav-user').click();
  await shot(page, 'user-menu');
  // R3l: the page's own choices under ⚙ (the list: Πλάτος σελίδας and Αρχική σελίδα)
  await page.keyboard.press('Escape');
  await page.locator('#page-prefs').click();
  await shot(page, 'user-preferences');
});

// --- the administrator ---
// P21: the drives' free space on «Αντίγραφα ασφαλείας», from a report as ./ops.sh disk-report writes it on the server
// (an invented layout: the database on the SSD, the data on a second drive, the backups on a third); the report that was
// there before is put back
test('admin: the drives\' free space (P21)', async ({ page }) => {
  const report = path.join(__dirname, '..', '..', 'storage', 'conf', 'host-disks.json');
  const before = fs.existsSync(report) ? fs.readFileSync(report) : null;
  const GB = 1024 ** 3;
  fs.mkdirSync(path.dirname(report), { recursive: true });
  fs.writeFileSync(report, JSON.stringify({ format: 1, measured_at: new Date().toISOString().replace(/\.\d+Z$/, 'Z'), host: 'wsl',
    drives: [['C:', 477, 301, ['database']], ['D:', 1863, 1640, ['files', 'archive']], ['E:', 931, 140, ['offsite']]]
      .map(([name, size, free, holds]) => ({ name, mount: `/mnt/${name[0].toLowerCase()}`, size: size * GB, free: free * GB, holds })) }));
  try {
    await login(page, 'admin');
    await page.goto('/backups');
    await expect(page.locator('#disk-table tbody tr')).toHaveCount(3);
    await page.waitForLoadState('networkidle');
    await asInProduction(page);
    await page.locator('#backup-space').screenshot({ path: path.join(DIR, 'admin-backups-disk-space.png') });
  } finally {
    if (before !== null) fs.writeFileSync(report, before); else fs.rmSync(report, { force: true });
  }
});

const ADMIN_PAGES = [
  ['admin-menu', '/home/list', async (page) => page.locator('nav.app-topbar #nav-user').click()],
  ['admin-users', '/users'],
  ['admin-settings', '/settings'],
  ['admin-folders', '/keep'],
  ['admin-stamp', '/settings?section=stamp'],   // R6n: sections of Ρυθμίσεις
  ['admin-branding', '/settings?section=branding'],
  // R6p: a daily backup made first, so the list shows a fresh row; its settings section.
  // R6q: a full backup too, made by the scheduler container (it checks once a minute)
  ['admin-backups', '/backups', async (page) => {
    test.setTimeout(300000);
    const before = await page.locator('.full-row').count();
    await page.locator('#full-run').click();
    await expect(page.locator('.full-row')).toHaveCount(before + 1);   // the new one, first in the list
    await expect(page.locator('.full-row').first()).toHaveAttribute('data-status', 'ok', { timeout: 240000 });
    await page.locator('#daily-run').click();
    await expect(page.locator('#app-toasts .toast', { hasText: 'ημερήσιο αντίγραφο' })).toBeVisible({ timeout: 60000 });
    for (const toast of await page.locator('#app-toasts .toast').all()) await toast.click();   // a click closes each (out of the picture)
    await expect(page.locator('#app-toasts .toast.show')).toHaveCount(0);
    await page.evaluate(() => window.scrollTo(0, 0));   // P06: a longer page scrolls to «Αντίγραφο τώρα»: the top in the picture
  }],
  ['admin-settings-backups', '/settings?section=backups'],
  // Z26: the last part, Ωράριο λειτουργίας, with its note (scrolled to, under the sticky top bar)
  ['admin-settings-working-hours', '/settings?section=backups', async (page) => {
    await page.locator('#part-hours').evaluate((el) => window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY - 90));
  }],
  ['admin-settings-archive', '/settings?section=archive'],   // AR01c / AR05; R7e: retaken here (was taken by hand)
  ['admin-cleanup', '/arxeio'],
  ['admin-trash', '/trash'],
  // no picture of Αρχεία καταγραφής: a development computer's log may hold entries of the real-data copy
  ['admin-history', '/history'],
  ['admin-checks', '/checks'],
  // FS02: learning of the suggested folder (after a run of «Εκμάθηση τώρα»), and its settings; R6n: one section of
  // Ρυθμίσεις, the settings at the top (admin-settings-suggestions), the page under them (admin-folder-suggestions)
  ['admin-folder-suggestions', '/settings?section=suggestions', async (page) => {
    await page.locator('#suggest-learn-now').click();
    await expect(page.locator('#suggest-done')).toBeVisible();
    await page.evaluate(() => document.querySelector('#set-suggestions-page').scrollIntoView({ block: 'start' }));
  }],
  // FR03: invented senders, listed for the picture (and left out again by senders.spec.js's names: none is an e-mail of the demo)
  ['admin-sender-names', '/settings?section=senders', async (page) => {
    if (!(await page.locator('#senders-table').count())) {
      await page.locator('#senders-many').click();
      await page.locator('#senders-many-text').fill(['1ο Δημοτικό Σχολείο Αγίου Νικολάου\tdim1@sch.example.test\t1o DHMOTIKO SCHOLEIO AGIOU',
        '1ο Δημοτικό Σχολείο Αγίου Γεωργίου\tdim-georgiou@sch.example.test\tDIM SXOLEIO AG GEORGIOU', '2ο Νηπιαγωγείο Παραδείγματος\tnip2@sch.example.test\tNipiagogeio 2'].join('\n'));
      await page.locator('#senders-many-save').click();
      await expect(page.locator('#senders-table')).toBeVisible();
      await page.reload();
    }
  }],
  ['admin-settings-suggestions', '/settings?setting=folderSuggestMode'],
  // R7c: «Φάκελος εισερχομένων», once its list has come from the mail server
  ['admin-inbox-folder', '/settings?section=mailbox', async (page) => {
    await expect(page.locator('#s-inboxFolder option', { hasText: 'INBOX.Σχολεία' })).toHaveCount(1, { timeout: 60000 });
  }],
];
// AR01a: «Παλαιά έτη (ΑΡΙΑΔΝΗ)»: the demo's year closed for the picture (the year in use moved to the next one and put
// back), so its row shows what an administrator does with a closed year
test('admin: admin-old-years', async ({ page }) => {
  await login(page, 'admin');
  const previous = await setSetting(page, 'yearInUse', String(new Date().getFullYear() + 1));
  try {
    await page.goto('/old-years');
    await expect(page.locator('#old-years-table')).toBeVisible();
    await shot(page, 'admin-old-years');
  } finally {
    await setSetting(page, 'yearInUse', previous);
  }
});

/** «Επαφές» with invented contacts (the setting is on) */
async function demoContacts(page) {
    await page.goto('/contacts');
    if (!(await page.locator('#contacts-table').count())) {
      await page.locator('#contacts-many').click();
      await page.locator('#contacts-many-text').fill(['1ο Δημοτικό Σχολείο Παραδείγματος;dim1@sch.example.test;1ο ΔΣ;Σχολική μονάδα;9010001;Όλα τα σχολεία | Δημοτικά',
        '2ο Δημοτικό Σχολείο Παραδείγματος;dim2@sch.example.test;2ο ΔΣ;Σχολική μονάδα;9010002;Όλα τα σχολεία | Δημοτικά',
        '1ο Νηπιαγωγείο Παραδείγματος;nip1@sch.example.test;;Σχολική μονάδα;9010101;Όλα τα σχολεία | Νηπιαγωγεία',
        'Τμήμα Προσωπικού;prosopiko@office.example.test;;Τμήμα;;'].join('\n'));
      await page.locator('#contacts-check').click();
      await page.locator('#contacts-import').click();
      await expect(page.locator('#contacts-table')).toBeVisible();
      await page.reload();
    }
}

// FR02: «Επαφές»; the setting on for the picture only
test('admin: admin-contacts', async ({ page }) => {
  await login(page, 'admin');
  const previous = await setSetting(page, 'contactsMode', 'contacts');
  try {
    await demoContacts(page);
    await shot(page, 'admin-contacts');
  } finally {
    await setSetting(page, 'contactsMode', previous);
  }
});

// FR08: whom an e-mail is forwarded to; nothing is sent
test('user: user-forward', async ({ page }) => {
  await login(page, 'admin');
  const previous = await setSetting(page, 'contactsMode', 'forwarding');
  try {
    await demoContacts(page);
    await openInbox(page);
    const message = page.locator('article.inbox-message').filter({ has: page.locator('[data-action="register-forward"]') }).first();
    const uid = await message.getAttribute('data-uid');
    if (!(await message.locator(`#f-${uid}-fakelos`).inputValue())) {
      await message.locator(`#f-${uid}-fakelos`).click();
      await message.locator(`#folder-list-${uid} li[role=option]`).first().click();
    }
    const button = message.locator('[data-action="register-forward"]').first();
    if (!(await button.isVisible())) await message.locator('.pill-more > button').click();
    await button.click();
    const dialog = page.locator('#forward-dialog');
    await dialog.locator('#forward-find').fill('ολα τα σχ');
    await dialog.locator('.forward-found [role=option]').first().click();
    await dialog.locator('.forward-group').click();
    await expect(dialog.locator('#forward-send')).toContainText('σε 3 παραλήπτες');
    await dialog.locator('#forward-note').fill('Για ενημέρωσή σας.');
    await page.waitForTimeout(400);
    await shot(page, 'user-forward');
  } finally {
    await setSetting(page, 'contactsMode', previous);
  }
});

for (const [name, url, act] of ADMIN_PAGES) {
  test(`admin: ${name}`, async ({ page }) => {
    await login(page, 'admin');
    await page.goto(url);
    if (act) await act(page);
    await shot(page, name);
  });
}

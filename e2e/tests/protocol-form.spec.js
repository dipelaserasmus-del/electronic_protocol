// R1b: the rebuilt protocol form. The number says at once whether it is free; TAB from the number goes to the date
// and typing the day completes it; an existing subject is a notice next to the field (no YES/NO dialog). R5zn: a free
// number above the next one is warned in amber; «Αποθήκευση» refuses a number another user took meanwhile.
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol, notice } = require('./helpers');

test.describe('administrator with registration checks off', () => {
  let previousValidate;
  test.beforeEach(async ({ page }) => {
    await login(page, 'admin');
    previousValidate = await setSetting(page, 'protocolValidate', 0);
  });
  test.afterEach(async ({ page }) => {
    await page.context().clearCookies();
    await login(page, 'admin');
    await setSetting(page, 'protocolValidate', previousValidate);
  });

  test('number: free or "Δεσμευμένος", TAB goes to the day (R1b)', async ({ page }) => {
    await page.goto('/home');
    const number = page.locator('#f-protocolnum');
    const status = page.locator('#number-status');
    await expect(status).toHaveText('');   // R1g: nothing to say until the number is changed

    await number.fill('1');   // the demo book starts at 1
    await expect(status).toContainText('Δεσμευμένος από το');
    await evidence(page, 'r1b-number-used', { clip: { x: 0, y: 0, width: 1440, height: 420 } });

    await number.fill(String(Number(await number.getAttribute('placeholder')) + 100 + (Date.now() % 100)));   // never used
    await expect(status).toContainText('Ελεύθερος');
    await number.press('Tab');
    await expect(page.locator('#f-protocoldate')).toBeFocused();
    await page.keyboard.type('9');
    await page.keyboard.press('Tab');
    const d = new Date();
    const expected = `09/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}`;
    await expect(page.locator('#f-protocoldate')).toHaveValue(expected);
    await evidence(page, 'r1b-number-free-date', { clip: { x: 0, y: 0, width: 1440, height: 420 } });

    // ▶ (next day) changes the date without focusing the field: the saved date must be the shown one
    await page.locator('[data-date-input]:has(#f-protocoldate) [data-date-action=next]').click();
    const next = `10/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}`;
    await expect(page.locator('#f-protocoldate')).toHaveValue(next);
    await fillProtocol(page, { thema: `R1b ημερομηνία ${Date.now()}`, fakelos: 'first' });
    await saveProtocol(page);
    await expect(page.locator('#f-protocoldate')).toHaveValue(next);
  });

  // R5zn: never saved here: a jump would move the shared demo book's numbering for every other test
  test('number above the next one: free, warned in amber (R5zn)', async ({ page }) => {
    await page.goto('/home');
    const number = page.locator('#f-protocolnum');
    const status = page.locator('#number-status');
    const next = Number(await number.getAttribute('placeholder'));

    await number.fill(String(next));
    await expect(status).toContainText('Ελεύθερος');
    await expect(page.locator('#number-ahead')).toHaveCount(0);

    await number.fill(`${next}0`);   // a key pressed twice
    const ahead = page.locator('#number-ahead');
    await expect(ahead).toContainText(`Μεγαλύτερος από τον επόμενο (${next})`);
    await expect(ahead).toContainText(`θα συνεχίσει από το ${next * 10 + 1}`);
    await expect(status).toContainText('Ελεύθερος');
    await expect(number).toHaveClass(/border-warning/);
    await expect(number).not.toHaveClass(/is-valid/);
    expect(await ahead.evaluate((el) => getComputedStyle(el).color)).not.toBe(await status.locator('.text-success').evaluate((el) => getComputedStyle(el).color));
    await evidence(page, 'r5zn-number-ahead', { clip: { x: 0, y: 0, width: 1440, height: 420 } });

    await number.fill('126435500');   // a copy-paste
    await expect(status).toContainText('Ο Αρ. Πρωτοκόλλου είναι έως 999.999.');
    await expect(number).toHaveClass(/is-invalid/);
    await evidence(page, 'r5zn-number-too-large', { clip: { x: 0, y: 0, width: 1440, height: 420 } });
  });

  test('a number taken by another user meanwhile is refused on save (R5zn)', async ({ page, browser }) => {
    await page.goto('/home');
    const number = page.locator('#f-protocolnum');
    const next = await number.getAttribute('placeholder');
    await number.fill(next);
    await expect(page.locator('#number-status')).toContainText('Ελεύθερος');
    await fillProtocol(page, { thema: `R5zn δικό μου ${Date.now()}`, fakelos: 'first' });

    // another user, in another browser, saves the same number first
    const other = await browser.newContext();
    const otherPage = await other.newPage();
    await login(otherPage, 'admin');
    await otherPage.goto('/home');
    await otherPage.locator('#f-protocolnum').fill(next);
    await fillProtocol(otherPage, { thema: `R5zn του άλλου ${Date.now()}`, fakelos: 'first' });
    await saveProtocol(otherPage);
    const theirs = otherPage.url();
    await other.close();

    await saveProtocol(page, { expectSaved: false });
    await expect(page.locator('#protocol-form')).toContainText(`Ο Αρ. Πρωτοκόλλου ${next} υπάρχει ήδη για το έτος`);
    await expect(page.locator('#number-status')).toContainText('Δεσμευμένος από το');
    await expect(page.locator('#number-status a')).toHaveAttribute('href', new RegExp(`${theirs.match(/\/home\/\d+$/)[0]}$`));
    await expect(page.locator('#f-thema')).toHaveValue(/R5zn δικό μου/);
    await expect(page).toHaveURL(/\/home$/);
    await evidence(page, 'r5zn-number-taken-on-save', { clip: { x: 0, y: 0, width: 1440, height: 420 } });
  });
});

test('same subject: a notice with links, saving is not blocked (R1b)', async ({ page }) => {
  const subject = `R1b ίδιο θέμα ${Date.now()}`;
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { thema: subject, fakelos: 'first' });
  await saveProtocol(page);
  const first = page.url();

  await page.goto('/home');
  await fillProtocol(page, { thema: subject, fakelos: 'first' });
  const note = page.locator('#notice-thema');
  await expect(note).toContainText('Υπάρχει ήδη πρωτόκολλο με το ίδιο θέμα');
  await expect(note.locator('a')).toHaveAttribute('href', first);
  await evidence(page, 'r1b-same-subject-notice', { clip: { x: 0, y: 0, width: 1440, height: 700 } });
  await saveProtocol(page);
  expect(await notice(page)).toContain('Καταχωρίστηκε με αριθμό');
  await evidence(page, 'r1b-saved', { fullPage: true });
});

test('reader sees the protocol read-only, without save (R1b)', async ({ page }) => {
  await login(page, 'reader');
  await page.goto('/home/list');
  await page.locator('.protocol-row a.fw-bold').first().click();
  await expect(page).toHaveURL(/\/home\/\d+$/);
  await expect(page.locator('#f-thema')).toBeDisabled();
  await expect(page.locator('#protocol-form button[type=submit]')).toHaveCount(0);
});

test('a 2 MB attachment is uploaded and saved (R1b: nginx allowed only 1 MB)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { thema: `R1b μεγάλο αρχείο ${Date.now()}`, fakelos: 'first' });
  const body = Buffer.concat([Buffer.from('%PDF-1.4 R1b\n'), Buffer.alloc(2 * 1024 * 1024, 0x20), Buffer.from('\n%%EOF\n')]);
  await page.setInputFiles('#f-uploads', { name: 'σαρωμένο.pdf', mimeType: 'application/pdf', buffer: body });
  await expect(page.locator('#attachments')).toContainText('σαρωμένο.pdf');
  await saveProtocol(page);
  const link = page.locator('#attachments a[href*="/download/"]', { hasText: 'σαρωμένο.pdf' });
  await expect(link).toBeVisible();
  const file = await page.request.get(await link.getAttribute('href'));
  expect((await file.body()).length).toBe(body.length);
  await evidence(page, 'r1b-attachment-saved', { fullPage: true });
});

test('related numbers: green ✔ when the protocol exists (↗ opens it), orange ⚠ otherwise, editable (R1e, R1f)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { thema: `R1e σχετικό ${Date.now()}`, fakelos: 'first' });
  await saveProtocol(page);
  const first = page.url();
  const [, num, year] = (await notice(page)).match(/Καταχωρίστηκε με αριθμό (\d+)\/(\d{4})/);

  await page.goto('/home');
  const box = page.locator('#f-sxetiko');
  const pills = page.locator('#related-box .related-pill');
  await box.fill(num);
  await box.press('Enter');                                   // Enter makes a pill (and does not save); the year is added
  await expect(pills.first()).toHaveClass(/tag-ok/);
  await expect(pills.first()).toContainText(`${num}/${year}`);
  await expect(pills.first().locator('svg.icon-check')).toHaveCount(1);
  const link = page.locator('#related-box a');
  await expect(link).toHaveText('↗');
  await expect(link).toHaveAttribute('href', first);
  await expect(link).toHaveAttribute('target', '_blank');
  await expect(page).toHaveURL(/\/home$/);
  await box.pressSequentially('999999,');                     // a comma too; no such protocol = orange with ⚠
  await expect(pills).toHaveCount(2);
  await expect(pills.last()).toHaveClass(/tag-missing/);
  await expect(pills.last().locator('svg.icon-warning')).toHaveCount(1);
  await expect(pills.last()).toHaveAttribute('title', `Δεν υπάρχει πρωτόκολλο 999999/${year}`);
  await expect(box).toHaveValue('');

  // a click on a tag's text edits it in place; Enter keeps it where it was
  await pills.last().locator('.tag-text').click();
  const edit = pills.last().locator('.tag-edit');
  await expect(edit).toBeVisible();
  await expect(edit).toHaveValue(`999999/${year}`);
  await edit.fill('888888');
  await edit.press('Enter');
  await expect(pills).toHaveCount(2);
  await expect(pills.last()).toContainText(`888888/${year}`);
  await expect(pills.last()).toHaveClass(/tag-missing/);
  // Escape leaves a tag unchanged
  await pills.first().locator('.tag-text').click();
  await pills.first().locator('.tag-edit').fill('1');
  await pills.first().locator('.tag-edit').press('Escape');
  await expect(pills.first()).toContainText(`${num}/${year}`);
  await box.click();
  await box.pressSequentially('5');
  await evidence(page, 'r1f-related-tags', { clip: { x: 0, y: 0, width: 1440, height: 700 } });
  await box.press('Backspace');
  await box.press('Backspace');                               // empty box: removes the last pill
  await expect(pills).toHaveCount(1);
  const [tab] = await Promise.all([page.context().waitForEvent('page'), link.click()]);
  await tab.waitForLoadState();
  expect(tab.url()).toBe(first);
});

test('keywords are tags with suggestions that ignore case and accents (R1f)', async ({ page }) => {
  const stamp = String(Date.now()).slice(-6);
  const keyword = `Ψηφιακός Φάκελος ${stamp}`;
  await login(page, 'writer');
  await page.goto('/home');
  await fillProtocol(page, { thema: `R1f λέξεις ${stamp}`, fakelos: 'first' });
  const box = page.locator('#f-keywords');
  const pills = page.locator('#keywords-box .keyword-pill');
  await box.fill(keyword);
  await box.press('Enter');
  await expect(pills).toHaveCount(1);
  await saveProtocol(page);

  await page.goto('/home');
  const suggestions = page.locator('#keywords-suggest li');
  // review of R1f: a suggestion highlighted, the list closed with Escape: Enter adds what was typed
  await box.pressSequentially(`ψηφιακ ${stamp}`);
  await expect(suggestions.first()).toBeVisible();
  await box.press('ArrowDown');
  await box.press('Escape');
  await expect(page.locator('#keywords-suggest')).toBeHidden();
  await box.press('Enter');
  await expect(pills).toHaveCount(1);
  await expect(pills.last()).toHaveAttribute('data-tag', `ψηφιακ ${stamp}`);
  await pills.last().locator('.btn-close').click();
  await expect(pills).toHaveCount(0);

  await box.pressSequentially(`ψηφιακος ${stamp}`);         // no accents, lower case, any order of words
  await expect(suggestions.first()).toContainText(keyword);
  await expect(suggestions.first().locator('mark').first()).toHaveText('Ψηφιακός');
  await evidence(page, 'r1f-keyword-suggestions', { clip: { x: 0, y: 0, width: 1440, height: 760 } });
  await box.press('ArrowDown');
  await expect(suggestions.first()).toHaveClass(/active/);
  await box.press('Enter');
  await expect(pills).toHaveCount(1);
  await expect(pills.first()).toHaveAttribute('data-tag', keyword);   // the known spelling
  await expect(page.locator('#keywords-suggest')).toBeHidden();

  // typed again without accents: the same keyword, not a second one
  await box.fill(`ψηφιακος φακελος ${stamp}`);
  await box.press('Enter');
  await expect(pills).toHaveCount(1);
  // a new keyword with a comma; then edited in place
  await box.pressSequentially('νέα λέξη,');
  await expect(pills).toHaveCount(2);
  await pills.last().locator('.tag-text').click();
  await pills.last().locator('.tag-edit').fill('άλλη λέξη');
  await pills.last().locator('.tag-edit').press('Enter');
  await expect(pills.last()).toHaveAttribute('data-tag', 'άλλη λέξη');
  await expect(pills.first()).toHaveAttribute('data-tag', keyword);
});

test('the folder picker narrows the list while typing (R1f)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  const folder = page.locator('#f-fakelos');
  const list = page.locator('#folder-list');
  await folder.click();
  await expect(list).toBeVisible();
  expect(await list.locator('li[role=option]').count()).toBeGreaterThan(20);   // everything until something is typed
  await folder.fill('αποζημιωσεις εκδρομων');                // words of the description, no accents
  await expect(list.locator('li[role=option]')).toHaveCount(1);
  await expect(list.locator('li[role=option]').first()).toContainText('Φ.14.1.4');
  await evidence(page, 'r1f-folder-filter', { clip: { x: 0, y: 0, width: 1440, height: 760 } });
  await folder.press('Enter');
  await expect(list).toBeHidden();
  await expect(folder).toHaveValue(/^Φ\.14\.1\.4 · Αποζημιώσεις εκδρομών/);
  await expect(page.locator('#folder-help')).toContainText('Αποζημιώσεις εκδρομών');

  // by code; Escape keeps the chosen folder
  await folder.click();
  await folder.fill('19.2');
  await expect(list.locator('li[role=option]').first()).toContainText('Φ.19.2');
  await folder.press('Escape');
  await expect(folder).toHaveValue(/^Φ\.14\.1\.4/);

  // review of R1f: the folder can be cleared again: "—" first in the list, or the text deleted and Enter
  await folder.click();
  await expect(list.locator('li[role=option]').first()).toContainText('Χωρίς φάκελο');
  await list.locator('li[role=option]').first().click();
  await expect(folder).toHaveValue('');
  await expect(page.locator('#folder-help')).toHaveCount(0);
  await fillProtocol(page, { fakelos: 'αποζημιωσεις εκδρομων' });
  await expect(folder).toHaveValue(/^Φ\.14\.1\.4/);
  await folder.click();
  await folder.pressSequentially('φ');
  await folder.press('Backspace');                           // typed, then deleted: no folder
  await folder.press('Enter');
  await expect(folder).toHaveValue('');
  await fillProtocol(page, { fakelos: 'αποζημιωσεις εκδρομων' });

  await fillProtocol(page, { thema: `R1f φάκελος ${Date.now()}` });
  await saveProtocol(page);
  await expect(folder).toHaveValue(/^Φ\.14\.1\.4/);
});

test('the browser ignores case and accents like the server (R1f)', async ({ page }) => {
  const fs = require('fs');
  const path = require('path');
  const cases = JSON.parse(fs.readFileSync(path.join(__dirname, '..', '..', 'tests', 'fixtures', 'fold-cases.json'), 'utf8'));
  await login(page, 'writer');
  await page.goto('/home');
  const got = await page.evaluate((cases) => cases.map(([input]) => window.appFold(input)), cases);
  expect(got).toEqual(cases.map(([, out]) => out));
});

test('folder codes in the browser follow the same rules as the server (R1h)', async ({ page }) => {
  const fs = require('fs');
  const path = require('path');
  const cases = JSON.parse(fs.readFileSync(path.join(__dirname, '..', '..', 'tests', 'fixtures', 'folder-code-cases.json'), 'utf8'));
  await login(page, 'writer');
  await page.goto('/home');
  const got = await page.evaluate((c) => ({
    keys: c.keys.map(([code]) => window.appFolderCode.key(code)),
    same: c.same.map(([typed, code]) => window.appFolderCode.same(typed, code)),
    startsWith: c.startsWith.map(([typed, code]) => window.appFolderCode.startsWith(typed, code)),
  }), cases);
  expect(got.keys).toEqual(cases.keys.map(([, key]) => key));
  expect(got.same).toEqual(cases.same.map((c) => c[2]));
  expect(got.startsWith).toEqual(cases.startsWith.map((c) => c[2]));
});

test('folder picker: "12" puts Φ.12 first and shows the list from the top; "φ11" never offers Φ.1.1 (R1h)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  const folder = page.locator('#f-fakelos');
  const options = page.locator('#folder-list li[role=option]');
  await folder.click();
  await page.locator('#folder-list').evaluate((el) => el.scrollTo(0, 400));   // scrolled down, as after browsing the list
  await folder.pressSequentially('12');
  await expect(options.first()).toContainText('Φ.12');
  await expect(options.first()).toHaveAttribute('aria-selected', 'true');
  expect(await page.locator('#folder-list').evaluate((el) => el.scrollTop)).toBe(0);   // the best match is in view
  await expect(options.nth(1)).toContainText('Φ.12.1');                               // then codes starting with 12
  await evidence(page, 'folder-12', { clip: { x: 0, y: 0, width: 1440, height: 800 } });

  await folder.fill('');
  await folder.pressSequentially('φ11');
  await expect(options.first()).toContainText('Φ.11');
  const codes = await options.locator('.fw-semibold').allInnerTexts();
  expect(codes).not.toContain('Φ.1.1');
  await folder.press('Enter');
  await expect(folder).toHaveValue(/^Φ\.11( ·|$)/);
});

test('the number is large in the middle; assignment and receipt are below the attachments (R1g)', async ({ page }) => {
  await login(page, 'admin');
  const previousValidate = await setSetting(page, 'protocolValidate', 0);   // the administrator may type the number
  try {
    await page.goto('/home');
    const number = page.locator('#f-protocolnum');
    await expect(page.locator('#number-status')).toHaveText('');
    await expect(number).toHaveClass(/is-valid/);                                // green border
    const head = await page.locator('.number-head').boundingBox();
    const box = await number.boundingBox();
    expect(Math.abs((box.x + box.width / 2) - (head.x + head.width / 2))).toBeLessThan(20);
    const size = async (sel) => parseFloat(await page.locator(sel).evaluate((el) => getComputedStyle(el).fontSize));
    expect(await size('#f-protocolnum')).toBeGreaterThan(2 * (await size('#f-etos')));
    await evidence(page, 'r1g-head', { clip: { x: 0, y: 0, width: 1440, height: 330 } });

    // typing a number says whether it is free
    await number.fill(String(Number(await number.getAttribute('placeholder')) + 500 + (Date.now() % 100)));
    await expect(page.locator('#number-status')).toContainText('Ελεύθερος');
    await number.fill('');
    await expect(page.locator('#number-status')).toContainText('ο επόμενος ελεύθερος');

    const y = async (sel) => (await page.locator(sel).boundingBox()).y;
    expect(await y('#f-diekp_date')).toBeLessThan(await y('#attachments'));    // used often: high
    expect(await y('#f-handle')).toBeGreaterThan(await y('#attachments'));     // used less: below
    expect(await y('#f-reply_to_email')).toBeGreaterThan(await y('#attachments'));
    await page.setViewportSize({ width: 1440, height: 2000 });
    await evidence(page, 'r1g-form', { fullPage: true });
  } finally {
    await setSetting(page, 'protocolValidate', previousValidate);
  }
});

/** Drags like a person: press on the handle, move in small steps, release over the upper part of the target. */
async function drag(page, handle, target) {
  const from = await handle.boundingBox();
  const to = await target.boundingBox();
  await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
  await page.mouse.down();
  for (let i = 1; i <= 20; i++) {
    await page.mouse.move(from.x + (to.x + 40 - from.x) * i / 20, from.y + (to.y + 4 - from.y) * i / 20);
    await page.waitForTimeout(15);
  }
  await page.mouse.up();
}

// R1za: Μία στήλη / Δύο στήλες / Επαναφορά διάταξης are under ⚙: open it, choose, close it again
async function layoutChoice(page, id) {
  await page.locator('#page-prefs').click();
  await page.locator(`.page-prefs-menu ${id}`).click();
  await page.keyboard.press('Escape');
  await expect(page.locator('.page-prefs-menu')).toBeHidden();
}

test('sections: drag to the other column, collapse, one column, kept for the user, reset (R1i)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'anathetis');
  await page.goto('/home');
  const zone = (z) => page.locator(`.form-zone[data-zone="${z}"] > .form-section`);
  const ids = async (z) => zone(z).evaluateAll((els) => els.map((e) => e.dataset.section));
  // start from the default (earlier runs); Z07: wait for the reset's answer, else the drag can start while Livewire
  // still re-renders the sections and the drop is lost (no moveSection, a 60 s time-out)
  const reset = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().postData()?.includes('resetLayout'));
  await layoutChoice(page, '#layout-reset');   // R1za: under ⚙
  await reset;
  await expect.poll(() => ids('left')).toEqual(['general', 'incoming']);

  // drag "Συνημμένα" by its handle onto the left column, above "Γενικά". Z07: a drop that did not land (the sections
  // unchanged) is dragged again; never one that landed, which would move it once more; then the drop's save
  const saved = page.waitForResponse((r) => r.url().includes('/livewire') && r.request().postData()?.includes('moveSection'));
  await expect(async () => {
    if ((await ids('left'))[0] !== 'attachments') {
      await drag(page, page.locator('[data-section="attachments"] .section-handle'), page.locator('[data-section="general"] .section-head'));
    }
    await expect.poll(() => ids('left'), { timeout: 3000 }).toEqual(['attachments', 'general', 'incoming']);
  }).toPass({ timeout: 30000 });
  await saved;
  await expect.poll(() => ids('right')).toEqual(['done', 'outgoing']);
  const left = await page.locator('[data-section="attachments"]').boundingBox();
  const right = await page.locator('[data-section="done"]').boundingBox();
  expect(left.x).toBeLessThan(right.x);   // really in the left column

  // collapse "Εισερχόμενο": its fields hide, a click opens it again later
  await page.locator('[data-section-toggle="incoming"]').click();
  await expect(page.locator('#f-in_num')).toBeHidden();
  await expect(page.locator('[data-section-toggle="incoming"]')).toHaveAttribute('aria-expanded', 'false');
  await evidence(page, 'sections-moved-collapsed', { fullPage: true });

  // one column: every section is as wide as the page
  await layoutChoice(page, '#layout-one');
  await expect(page.locator('#form-sections')).toHaveClass(/one-column/);
  const a = await page.locator('[data-section="attachments"]').boundingBox();
  const d = await page.locator('[data-section="done"]').boundingBox();
  expect(Math.abs(a.x - d.x)).toBeLessThan(2);
  expect(Math.abs(a.width - d.width)).toBeLessThan(2);
  await evidence(page, 'sections-one-column', { clip: { x: 0, y: 0, width: 1440, height: 1000 } });

  // kept after a reload, for this user only
  await page.reload();
  await expect(page.locator('#form-sections')).toHaveClass(/one-column/);
  await expect(page.locator('#f-in_num')).toBeHidden();
  await expect.poll(() => ids('left')).toEqual(['attachments', 'general', 'incoming']);
  await page.context().clearCookies();
  await login(page, 'writer');
  await page.goto('/home');
  await expect(page.locator('#form-sections')).toHaveClass(/two-columns/);
  await expect(page.locator('#f-in_num')).toBeVisible();

  // back to the default
  await page.context().clearCookies();
  await login(page, 'anathetis');
  await page.goto('/home');
  await layoutChoice(page, '#layout-reset');
  await expect(page.locator('#form-sections')).toHaveClass(/two-columns/);
  await expect.poll(() => ids('left')).toEqual(['general', 'incoming']);
  await expect(page.locator('#f-in_num')).toBeVisible();
});

test('the layout choices under ⚙; Μία / Δύο στήλες only where two columns fit (R1za)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'writer');
  const width = async (value) => {
    await Promise.all([page.waitForResponse((r) => r.url().endsWith('/preferences')), menu.locator(`[data-preference="width"][data-value="${value}"]`).click()]);
  };
  const menu = page.locator('.page-prefs-menu');
  const columns = menu.locator('.form-columns-choice');
  await page.goto('/home');
  // start from the whole screen and the usual narrow width (earlier runs)
  await page.evaluate(async () => {
    const headers = { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Content-Type': 'application/json', Accept: 'application/json' };
    for (const [key, value] of [['width', 'full'], ['narrowWidth', null]]) await fetch('/preferences', { method: 'POST', headers, body: JSON.stringify({ key, value }) });
  });
  await page.reload();
  await expect(page.locator('#layout-tools')).toHaveCount(0);   // no row above the sections
  await page.locator('#page-prefs').click();

  // the whole screen: both, with the check on the form's own choice; the tooltip says how to drag
  await expect(menu).toContainText('Διάταξη ενοτήτων');
  await expect(columns).toBeVisible();
  await expect(menu.locator('#layout-reset')).toBeVisible();
  const two = (await page.locator('#form-sections').getAttribute('class')).includes('two-columns');
  await expect(menu.locator(`[data-form-columns="${two ? 2 : 1}"]`)).toHaveAttribute('aria-pressed', 'true');
  await menu.locator('[data-pref-tip="form"]').hover();
  await expect(page.locator('.tooltip.page-prefs-tooltip.show')).toContainText('Σύρετε μια ενότητα');
  await evidence(page, 'r1za-menu-full', { clip: { x: 640, y: 0, width: 800, height: 760 } });
  await page.mouse.move(10, 600);

  // a choice keeps the menu open, the sections change behind it and the check follows
  await menu.locator('#layout-one').click();
  await expect(page.locator('#form-sections')).toHaveClass(/one-column/);
  await expect(menu).toBeVisible();
  await expect(menu.locator('#layout-one')).toHaveAttribute('aria-pressed', 'true');
  await expect(menu.locator('#layout-two')).toHaveAttribute('aria-pressed', 'false');
  await menu.locator('#layout-reset').click();
  await expect(page.locator('#form-sections')).toHaveClass(/two-columns/);
  await expect(menu.locator('#layout-two')).toHaveAttribute('aria-pressed', 'true');

  // «Στενό, στο κέντρο» at its usual width: two columns cannot be drawn, so they are not offered; Επαναφορά stays
  await width('narrow');
  await expect(columns).toBeHidden();
  const [g1, d1] = [await page.locator('[data-section="general"]').boundingBox(), await page.locator('[data-section="done"]').boundingBox()];
  expect(Math.abs(g1.x - d1.x)).toBeLessThan(2);   // one column on the page, whatever the choice
  await expect(menu.locator('#layout-reset')).toBeVisible();
  await evidence(page, 'r1za-menu-narrow', { clip: { x: 240, y: 0, width: 1000, height: 640 } });
  // widened with + until the page holds two columns (1100px), the choice is back at once
  const plus = menu.locator('[data-width-step="1"]');
  await expect(async () => {
    await plus.click();
    // the container query measures <main>'s content box (without its padding), as the sections' own rule does
    expect(await page.locator('main').evaluate((m) => { const c = getComputedStyle(m); return m.clientWidth - parseFloat(c.paddingLeft) - parseFloat(c.paddingRight); })).toBeGreaterThanOrEqual(1100);
  }).toPass({ timeout: 15000 });
  await expect(columns).toBeVisible();
  await expect(page.locator('[data-section="done"]')).toBeVisible();
  const [g, d] = [await page.locator('[data-section="general"]').boundingBox(), await page.locator('[data-section="done"]').boundingBox()];
  expect(g.x).toBeLessThan(d.x);   // and the page really shows two columns then
  await menu.locator('[data-width-step="0"]').click();
  await expect(columns).toBeHidden();
  await width('full');
  await expect(columns).toBeVisible();

  // a small window never draws two columns either
  await page.keyboard.press('Escape');
  await page.setViewportSize({ width: 1100, height: 900 });
  await page.locator('#page-prefs').click();
  await expect(menu).toContainText('Διάταξη ενοτήτων');
  await expect(columns).toBeHidden();
  await expect(menu.locator('#layout-reset')).toBeVisible();
  await page.keyboard.press('Escape');

  // only the protocol page has this section
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/home/list');
  await page.locator('#page-prefs').click();
  await expect(menu).toContainText('Πλάτος σελίδας');
  await expect(menu).not.toContainText('Διάταξη ενοτήτων');
});

test('one Αποθήκευση always at the bottom right; copy and receipt at the right; Λίστα of the top bar is a link (R1j, R1q)', async ({ page }) => {
  const subject = `R1j ενέργειες ${Date.now()}`;
  await login(page, 'writer');
  await page.goto('/home');
  const save = page.locator('#form-save');
  await expect(page.locator('#protocol-form button[type=submit]')).toHaveCount(1);
  await fillProtocol(page, { fakelos: 'first', thema: subject });
  await saveProtocol(page);

  // on the screen at the bottom right, wherever the page is scrolled
  const view = page.viewportSize();
  for (const y of [0, 100000]) {
    await page.evaluate((top) => window.scrollTo(0, top), y);
    await expect(save).toBeInViewport();
    const box = await save.boundingBox();
    expect(view.width - (box.x + box.width)).toBeLessThan(40);
    expect(view.height - (box.y + box.height)).toBeLessThan(40);
  }
  await page.evaluate(() => window.scrollTo(0, 0));

  // no Νέο / Λίστα in the form; R1q: copy and receipt stacked at the right of the number, with icons
  await expect(page.locator('#protocol-form').getByRole('link', { name: /^(Νέο|Λίστα)$/ })).toHaveCount(0);
  const stack = page.locator('[data-form-actions]');
  const copy = stack.locator('[data-action=copy]');
  const receipt = stack.locator('[data-action=receipt]');
  await expect(copy.locator('i.bi-copy')).toBeVisible();
  await expect(receipt.locator('i.bi-receipt')).toBeVisible();
  const c = await copy.boundingBox();
  const r = await receipt.boundingBox();
  const card = await page.locator('#protocol-form > .card').first().boundingBox();
  expect(r.y).toBeGreaterThan(c.y);                                    // one under the other
  expect(card.x + card.width - (c.x + c.width)).toBeLessThan(40);      // at the right
  await evidence(page, 'r1j-form-actions', { clip: { x: 0, y: 0, width: view.width, height: 420 } });

  // saving by the floating button stays on the protocol
  await page.locator('#f-thema').fill(`${subject} αλλαγή`);
  await save.click();
  await expect(page.locator('main > .alert', { hasText: 'Οι αλλαγές αποθηκεύτηκαν' })).toBeVisible();
  await expect(page.locator('#f-thema')).toHaveValue(`${subject} αλλαγή`);
  await page.evaluate(() => window.scrollTo(0, 100000));
  await evidence(page, 'r1j-floating-save');

  // the top bar's Λίστα goes to the list; its ▾ opens the other lists
  const bar = page.locator('nav.app-topbar');
  await bar.getByRole('button', { name: 'Περισσότερες: Λίστα' }).click();
  await expect(bar.getByRole('link', { name: 'Όλα τα πρωτόκολλα' })).toBeVisible();
  await evidence(page, 'r1j-list-menu', { clip: { x: 0, y: 0, width: view.width, height: 500 } });
  const all = new URL(await bar.locator('.app-brand').getAttribute('href')).pathname;   // the user's home page (R3e)
  await page.keyboard.press('Escape');
  await Promise.all([page.waitForURL((u) => u.pathname === all), bar.getByRole('link', { name: 'Λίστα', exact: true }).click()]);
  await expect(page.locator('.protocol-row').first()).toBeVisible();
});

test('changes not saved: a red dot on Αποθήκευση; leaving asks, lists them, saves or drops them (R1k)', async ({ page }) => {
  const subject = `R1k αλλαγές ${Date.now()}`;
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { fakelos: 'first', thema: subject });
  await saveProtocol(page);
  const url = page.url();
  const dot = page.locator('#form-save .unsaved-dot');
  const dialog = page.locator('#unsaved-dialog');
  const bar = page.locator('nav.app-topbar');
  await expect(dot).toBeHidden();

  // no changes: links leave without a question
  await Promise.all([page.waitForURL(/\/home$/), bar.getByRole('link', { name: 'Νέο', exact: true }).click()]);
  await page.goto(url);

  // review of R1k: a field sent only when it is left (Παρατηρήσεις): while still in it, the dot and the browser's question
  await page.locator('#f-paratiriseis').fill('ακόμη μέσα στο πεδίο');
  await expect(dot).toBeVisible();
  await expect(page.locator('#f-paratiriseis')).toBeFocused();
  let askedInField = false;
  page.once('dialog', async (d) => { askedInField = d.type() === 'beforeunload'; await d.dismiss(); });
  await page.reload({ timeout: 3000 }).catch(() => {});   // the question cancels the reload
  await expect.poll(() => askedInField).toBe(true);
  await page.goto(url);

  // a change: the dot; undoing it: no dot
  await page.locator('#f-thema').fill(`${subject} διορθωμένο`);
  await expect(dot).toBeVisible();
  await page.locator('#f-thema').fill(subject);
  await expect(dot).toBeHidden();
  await page.locator('#f-thema').fill(`${subject} διορθωμένο`);
  await page.locator('#f-paratiriseis').fill('Σημείωση R1k');
  await expect(dot).toBeVisible();
  await page.evaluate(() => window.scrollTo(0, 100000));
  await evidence(page, 'r1k-dot', { clip: { x: 1100, y: 740, width: 340, height: 160 } });

  // leaving: the question with what changed; Ακύρωση stays
  await bar.getByRole('link', { name: 'Νέο', exact: true }).click();
  await expect(dialog).toBeVisible();
  await expect(dialog.locator('tbody tr')).toHaveCount(2);
  await expect(dialog.locator('tbody tr', { hasText: 'Θέμα' })).toContainText(`${subject} διορθωμένο`);
  await expect(dialog.locator('tbody tr', { hasText: 'Παρατηρήσεις' })).toContainText('Σημείωση R1k');
  await evidence(page, 'r1k-dialog');
  await dialog.locator('#unsaved-stay').click();
  await expect(dialog).toBeHidden();
  await expect(page).toHaveURL(url);

  // Χωρίς αποθήκευση: goes, nothing saved
  await bar.getByRole('link', { name: 'Νέο', exact: true }).click();
  await Promise.all([page.waitForURL(/\/home$/), dialog.locator('#unsaved-discard').click()]);
  await page.goto(url);
  await expect(page.locator('#f-thema')).toHaveValue(subject);

  // Αποθήκευση: saved, then on to where the user was going
  await page.locator('#f-thema').fill(`${subject} τελικό`);
  await bar.getByRole('link', { name: 'Λίστα', exact: true }).click();
  const home = new URL(await bar.locator('.app-brand').getAttribute('href')).pathname;
  await Promise.all([page.waitForURL((u) => u.pathname === home), dialog.locator('#unsaved-save').click()]);
  await expect(page.locator('main > .alert')).toContainText('Οι αλλαγές αποθηκεύτηκαν');
  await page.goto(url);
  await expect(page.locator('#f-thema')).toHaveValue(`${subject} τελικό`);
  await expect(dot).toBeHidden();

  // a save with the button: no question afterwards
  await page.locator('#f-thema').fill(subject);
  await page.locator('#form-save').click();
  await expect(page.locator('main > .alert', { hasText: 'Οι αλλαγές αποθηκεύτηκαν' })).toBeVisible();
  await expect(dot).toBeHidden();
  await Promise.all([page.waitForURL(/\/home$/), bar.getByRole('link', { name: 'Νέο', exact: true }).click()]);

  // review of R1k: a keyword typed but not added yet is a change too
  await page.goto(url);
  await page.locator('#f-keywords').fill('εκκρεμής λέξη');
  await expect(dot).toBeVisible();
  await bar.getByRole('link', { name: 'Νέο', exact: true }).click();
  await expect(dialog.locator('tbody tr', { hasText: 'Λέξεις κλειδιά' })).toContainText('εκκρεμής λέξη');
  await dialog.locator('#unsaved-stay').click();
  // leaving the box added it as a tag (as always): still a change, still the dot
  await expect(page.locator('[data-tag="εκκρεμής λέξη"]')).toHaveCount(1);
  await expect(dot).toBeVisible();

  // review of R1k: a tag changed in place, its editor still open
  await page.goto(url);
  await page.locator('#f-keywords').fill('παλιά λέξη');
  await page.locator('#f-keywords').press('Enter');
  await expect(page.locator('[data-tag="παλιά λέξη"]')).toHaveCount(1);
  await page.locator('#form-save').click();
  await expect(page.locator('main > .alert', { hasText: 'Οι αλλαγές αποθηκεύτηκαν' })).toBeVisible();
  await expect(dot).toBeHidden();
  await page.locator('[data-tag="παλιά λέξη"]').first().click();
  const editor = page.locator('input.tag-edit:visible');
  await editor.fill('αλλαγμένη λέξη');
  await expect(dot).toBeVisible();
  await page.evaluate(() => document.querySelector('a.app-brand').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })));
  await expect(dialog.locator('tbody tr', { hasText: 'Λέξεις κλειδιά' })).toContainText('αλλαγμένη λέξη');
  await dialog.locator('#unsaved-stay').click();

  // review of R1k: a keyword added and another one typed: one row for the field, both shown
  await page.goto(url);
  await page.locator('#f-keywords').fill('πρώτη');
  await page.locator('#f-keywords').press('Enter');
  await expect(page.locator('[data-tag="πρώτη"]')).toHaveCount(1);
  await page.locator('#f-keywords').fill('δεύτερη');
  await page.evaluate(() => document.querySelector('a.app-brand').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })));
  const keywordsRow = dialog.locator('tbody tr', { hasText: 'Λέξεις κλειδιά' });
  await expect(keywordsRow).toHaveCount(1);
  await expect(keywordsRow).toContainText('πρώτη');
  await expect(keywordsRow).toContainText('δεύτερη (νέο)');
  await dialog.locator('#unsaved-stay').click();

  // review of R1k: a file still uploading is a change
  await page.goto(url);
  await page.route('**/upload-file**', () => new Promise(() => {}));   // the upload never finishes here
  await page.setInputFiles('#f-uploads', { name: 'R1k-ανεβαίνει.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n') });
  await expect(dot).toBeVisible();
  await page.evaluate(() => document.querySelector('a.app-brand').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })));
  await expect(dialog.locator('tbody tr', { hasText: 'Νέα συνημμένα' })).toContainText('ανεβαίνει');
  await dialog.locator('#unsaved-stay').click();
  await page.unroute('**/upload-file**');

  // review of R1k: a tag cleared in its editor, while the deletion is on its way, is a change too
  await page.goto(url);
  await page.route('**/update', async (route) => {
    if ((route.request().postData() ?? '').includes('"method":"editTag"')) return;   // never answered here
    await route.continue();
  });
  await page.locator('[data-tag="παλιά λέξη"]').first().click();
  await page.locator('input.tag-edit:visible').fill('');
  await page.locator('input.tag-edit:visible').press('Enter');
  await expect(dot).toBeVisible();
  await page.evaluate(() => document.querySelector('a.app-brand').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })));
  await expect(dialog.locator('tbody tr', { hasText: 'Λέξεις κλειδιά' })).toContainText('(διαγραφή)');
  await dialog.locator('#unsaved-stay').click();
  await page.unroute('**/update');

  // review of R1k: the ✕ of a tag, while its removal is on its way
  await page.goto(url);
  await page.route('**/update', async (route) => {
    if ((route.request().postData() ?? '').includes('"method":"removeTag"')) return;   // never answered here
    await route.continue();
  });
  await page.locator('[data-tag="παλιά λέξη"]').first().locator('.btn-close').click();
  await expect(dot).toBeVisible();
  await page.unroute('**/update');

  // closing or reloading the tab with changes: the browser's own question
  await page.goto(url);
  await page.locator('#f-thema').fill(`${subject} ξανά`);
  let asked = false;
  page.once('dialog', async (d) => { asked = d.type() === 'beforeunload'; await d.dismiss(); });
  await page.reload({ timeout: 3000 }).catch(() => {});   // the question cancels the reload
  await expect.poll(() => asked).toBe(true);
});

test('review of R1k: who may only assign (no Αποθήκευση) leaves with links as before, never stuck', async ({ page }) => {
  const subject = `R1k μόνο ανάθεση ${Date.now()}`;
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { fakelos: 'first', thema: subject });
  await saveProtocol(page);
  const url = page.url();
  const previous = await setSetting(page, 'allowWriterUpdateProtocol', 0);
  try {
    await page.context().clearCookies();   // log out
    await login(page, 'anathetis');
    await page.goto(url);
    await expect(page.locator('#form-save')).toHaveCount(0);   // may assign (Ανάθεση), not save the protocol
    await page.locator('#f-handle').selectOption({ label: 'Συγγραφέας Δοκιμών' });
    await Promise.all([page.waitForURL(/\/home$/), page.locator('nav.app-topbar').getByRole('link', { name: 'Νέο', exact: true }).click()]);
  } finally {
    await page.context().clearCookies();
    await login(page, 'admin');
    await setSetting(page, 'allowWriterUpdateProtocol', previous);
  }
});

// R1l (owner, 2026-11-25): a refused «Αποθήκευση» brings the field with the error into view (it may be far above the
// floating button), with the cursor in it
test('a refused save shows the field with the error (R1l)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 600 });
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { thema: `R1l φάκελος ${Date.now()}`, fakelos: 'first' });
  await page.setInputFiles('#f-uploads', { name: 'R1l.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 R1l\n') });
  await saveProtocol(page);

  // a protocol with a file cannot lose its folder: «— Χωρίς φάκελο», then save from the bottom of the page
  await page.locator('#f-fakelos').click();
  await page.locator('#folder-list li[role=option]').first().click();   // «— Χωρίς φάκελο»
  await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
  const folder = page.locator('#f-fakelos');
  await expect(folder).not.toBeInViewport();
  await page.locator('#form-save').click();
  await expect(folder).toHaveClass(/is-invalid/);
  await expect(folder).toBeInViewport();
  await expect(folder).toBeFocused();
  await expect(page.locator('#f-fakelos ~ .invalid-feedback')).toContainText('Φάκελος');
  await evidence(page, 'r1l-folder-error', { clip: { x: 0, y: 0, width: 1440, height: 600 } });
});
// R1n (owner's report, 2026-11-25): a new protocol: type Θέμα and press Αποθήκευση at once (the field is sent on blur,
// just before the save): the browser asked «leave page?» on the way to the saved protocol. It must not.
test('saving right after typing goes to the saved protocol without «leave page?» (R1n)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/home');   // as reported: no folder
  const dialogs = [];
  page.on('dialog', async (d) => { dialogs.push(d.type()); await d.accept(); });
  // a slow save (the owner's copy): meanwhile the page answers other requests and fires events of its own (an «input»
  // from a field the page updates); none of them may wake the question
  let release;
  const held = new Promise((r) => { release = r; });
  await page.route('**/update', async (route) => {
    if ((route.request().postData() ?? '').includes('"method":"save"')) await held;
    await route.continue();
  });
  await page.locator('#f-thema').fill(`R1n ${Date.now()} ΕΚΚΡΕΜΟΤΗΤΑ`);   // still in the field: sent on blur, with the click
  const arrived = page.waitForURL(/\/home\/\d+/);
  await page.locator('#form-save').click();
  await page.waitForTimeout(300);
  await page.locator('#f-paratiriseis').evaluate((el) => el.dispatchEvent(new Event('input', { bubbles: true })));
  await page.locator('#f-sxetiko, #f-keywords').first().evaluate((el) => el.dispatchEvent(new Event('input', { bubbles: true }))).catch(() => {});
  release();
  await arrived;
  await expect(page.locator('#f-thema')).toHaveValue(/^R1n \d+ ΕΚΚΡΕΜΟΤΗΤΑ$/);
  expect(dialogs).toEqual([]);
});

// R1o (owner, 2026-11-26): the time left to change a protocol in days, hours and minutes (not «6000 λεπτά»)
test('the time left to change a protocol is readable (R1o)', async ({ browser }) => {
  const admin = await browser.newPage();
  await login(admin, 'admin');
  const previous = await setSetting(admin, 'allowWriterUpdateProtocolTimeInMinutes', 6000);
  try {
    const page = await browser.newPage();
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, 'writer');
    await page.goto('/home');
    await fillProtocol(page, { thema: `R1o χρόνος ${Date.now()}`, fakelos: 'first' });
    await saveProtocol(page);
    const left = page.locator('.alert', { hasText: 'Μπορείτε να αλλάξετε το πρωτόκολλο για ακόμη' });
    await expect(left).toContainText('για ακόμη 4 μέρες, 4 ώρες.');
    await left.scrollIntoViewIfNeeded();
    await evidence(page, 'r1o-time-left', { clip: await left.boundingBox() });
    await page.close();
  } finally {
    await setSetting(admin, 'allowWriterUpdateProtocolTimeInMinutes', previous);
    await admin.close();
  }
});

// R1p (owner, 2026-11-26): keywords offered in the form, from the subject once it is left and from the files' names
test('keywords are offered from the subject and the files (R1p)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page, 'writer');
  await page.goto('/home');
  await expect(page.locator('#keyword-suggestions')).toHaveCount(0);
  await fillProtocol(page, { thema: `Πρόσκληση σε επιμορφωτική ημερίδα ${Date.now()}` });   // left with Tab
  const offered = page.locator('#keyword-suggestions');
  await expect(offered.locator('[data-suggest="επιμορφωτική"]')).toBeVisible();

  // a file added: its name counts too
  const pdf = require('fs').readFileSync(require('path').join(__dirname, '..', 'fixtures', 'preview', 'prosklisi.pdf'));
  await page.setInputFiles('#f-uploads', { name: 'ΕΚΔΗΛΩΣΗ ΒΡΑΒΕΥΣΗΣ.pdf', mimeType: 'application/pdf', buffer: pdf });
  await expect(page.locator('.upload-row')).toHaveCount(1);
  await expect(offered.locator('[data-suggest]').filter({ hasText: /βράβευσης|ΒΡΑΒΕΥΣΗΣ/i })).toHaveCount(1);
  await page.locator('#keywords-box').scrollIntoViewIfNeeded();
  await evidence(page, 'r1p-suggestions', { clip: await page.locator('#keywords-box').evaluate((el) => {
    const r = el.closest('.col-md-6').getBoundingClientRect();
    return { x: r.x - 8, y: r.y - 8, width: r.width + 16, height: r.height + 16 };
  }) });

  // a click puts it in the field, and it is no longer offered
  await offered.locator('[data-suggest="επιμορφωτική"]').click();
  await expect(page.locator('#keywords-box .keyword-pill[data-tag="επιμορφωτική"]')).toHaveCount(1);
  await expect(offered.locator('[data-suggest="επιμορφωτική"]')).toHaveCount(0);
});

// R1q (owner, 2026-11-27): ◀ ▶ in the title line; Αντιγραφή ως νέο / Απόδειξη / Διαγραφή stacked at the right; no
// «Σύνδεσμος»; TAB goes Έτος → number → date → Φάκελος → Θέμα … (nothing in between); a new file is marked «ΝΕΟ»
test('the form\'s buttons, its TAB order and new files marked «ΝΕΟ» (R1q)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin');
  const previous = await setSetting(page, 'protocolValidate', 0);   // the administrator chooses the number (and may delete)
  const focused = () => page.evaluate(() => document.activeElement?.id || document.activeElement?.tagName);
  try {
    // a new protocol: the cursor in the number; TAB from field to field
    await page.goto('/home');
    await expect.poll(focused).toBe('f-protocolnum');
    await page.keyboard.press('Shift+Tab');
    expect(await focused()).toBe('f-etos');
    const order = [];
    for (let i = 0; i < 5; i++) { await page.keyboard.press('Tab'); order.push(await focused()); }
    expect(order).toEqual(['f-protocolnum', 'f-protocoldate', 'f-fakelos', 'f-thema', 'f-sxetiko']);
    // the folder's list open (it opens on focus): TAB still goes on to Θέμα, the focus is never lost
    await page.locator('#f-fakelos').focus();
    await expect(page.locator('#folder-list')).toBeVisible();
    await page.keyboard.press('Tab');
    expect(await focused()).toBe('f-thema');

    // a new file: «ΝΕΟ» and its line tinted
    await fillProtocol(page, { thema: `R1q κουμπιά ${Date.now()}`, fakelos: 'first' });
    await page.setInputFiles('#f-uploads', { name: 'Πρόσκληση.txt', mimeType: 'text/plain', buffer: Buffer.from('Καλημέρα') });
    const row = page.locator('.upload-row');
    await expect(row.locator('.upload-new')).toHaveText('ΝΕΟ');
    await expect(row).toHaveCSS('background-color', 'rgb(255, 243, 205)');   // --bs-warning-bg-subtle
    await expect(row).not.toContainText('θα αποθηκευτεί με το πρωτόκολλο');
    await evidence(page, 'r1q-new-file', { clip: await page.locator('#attachments-title').evaluate((el) => {
      const r = el.closest('.card').getBoundingClientRect();
      return { x: r.x, y: r.y, width: r.width, height: Math.min(r.height, 260) };
    }) });
    await saveProtocol(page);

    // a saved protocol: ◀ ▶ in the middle of the title line; the three actions stacked at the right; no «Σύνδεσμος»
    const head = await page.locator('.form-head').boundingBox();
    const nav = await page.locator('.form-head-nav').boundingBox();
    expect(Math.abs((nav.x + nav.width / 2) - (head.x + head.width / 2))).toBeLessThan(4);
    expect(nav.y).toBeGreaterThanOrEqual(head.y);
    expect(nav.y + nav.height).toBeLessThanOrEqual(head.y + head.height);
    const boxes = [];
    for (const a of ['copy', 'receipt', 'delete']) boxes.push(await page.locator(`[data-form-actions] [data-action=${a}]`).boundingBox());
    expect(boxes[0].y).toBeLessThan(boxes[1].y);
    expect(boxes[1].y).toBeLessThan(boxes[2].y);
    expect(Math.abs(boxes[0].x - boxes[2].x)).toBeLessThan(2);   // one column
    const date = await page.locator('#f-protocoldate').boundingBox();
    const number = await page.locator('#f-protocolnum').boundingBox();
    expect(boxes[0].x).toBeGreaterThan(date.x + date.width);       // at the right of the date
    expect(date.y).toBeLessThan(number.y + number.height);         // the date still beside the number (one line)
    expect(date.x).toBeGreaterThan(number.x + number.width);
    await expect(page.locator('[data-action=link]')).toHaveCount(0);
    await expect(page.locator('#protocol-form')).not.toContainText('Σύνδεσμος');
    // TAB from the date goes to Φάκελος, not to the buttons
    await page.locator('#f-protocoldate').focus();
    await page.keyboard.press('Tab');
    expect(await focused()).toBe('f-fakelos');
    await evidence(page, 'r1q-form-head', { clip: { x: 0, y: 0, width: 1440, height: 440 } });
    // review of R1q: a narrower form (window or narrow page): the actions go under the date, which keeps its width
    await page.setViewportSize({ width: 1100, height: 900 });
    await page.reload();
    const group = await page.locator('#f-protocoldate').locator('xpath=ancestor::div[contains(@class,"input-group")][1]').boundingBox();
    const narrowDate = await page.locator('#f-protocoldate').boundingBox();
    expect(group.width).toBeGreaterThan(330);
    expect(narrowDate.width).toBeGreaterThan(90);                    // the date itself readable, not squeezed
    const copyNarrow = await page.locator('[data-form-actions] [data-action=copy]').boundingBox();
    expect(copyNarrow.y).toBeGreaterThan(group.y + group.height);   // under the date
    await evidence(page, 'r1q-form-head-1100', { clip: { x: 0, y: 0, width: 1100, height: 480 } });
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.reload();

    // the buttons still work: the previous protocol
    const url = page.url();
    await page.locator('[data-action=previous]').click();
    await expect(page).not.toHaveURL(url);
  } finally {
    await setSetting(page, 'protocolValidate', previous);
  }
});

// Z17e (owner, 2026-12-03): a file over the 64 MB limit is named in Greek and not sent; files chosen together go up
// one at a time, so two of 40 MB are both kept (before: one request over nginx's limit, both refused in English)
test('a file over the limit is named, files under it go up one by one (Z17e)', async ({ page }) => {
  test.setTimeout(180000);
  const fs = require('fs'); const os = require('os'); const path = require('path');
  const make = (name, mb) => { const p = path.join(os.tmpdir(), name); fs.writeFileSync(p, Buffer.concat([Buffer.from('%PDF-1.4\n'), Buffer.alloc(mb * 1024 * 1024, 32)])); return p; };
  await login(page, 'writer');
  await page.goto('/home');
  await page.setInputFiles('#f-uploads', [make('Z17e-μεγάλο.pdf', 70)]);
  await expect(page.locator('#upload-too-large')).toContainText('Το «Z17e-μεγάλο.pdf» είναι μεγαλύτερο από 64 MB και δεν ανέβηκε.');
  await expect(page.locator('#attachments')).not.toContainText('Z17e-μεγάλο.pdf (νέο');
  await page.locator('#attachments').scrollIntoViewIfNeeded();
  await evidence(page, 'z17e-too-large');

  await page.setInputFiles('#f-uploads', [make('Z17e-α.pdf', 40), make('Z17e-β.pdf', 40)]);
  await expect(page.locator('#attachments')).toContainText('Z17e-α.pdf', { timeout: 120000 });
  await expect(page.locator('#attachments')).toContainText('Z17e-β.pdf', { timeout: 120000 });
  await expect(page.locator('#upload-too-large')).toBeHidden();
  await expect(page.locator('#upload-refused')).toHaveCount(0);
  await evidence(page, 'z17e-upload-limits', { fullPage: true });

  // review of Z17e: a refused file and an allowed one in one selection: the refusal stays, the allowed one is added;
  // 25 small files share requests (the upload throttle counts requests): every one is added
  await page.setInputFiles('#f-uploads', [{ name: 'Z17e-οδηγίες.vbs', mimeType: 'text/plain', buffer: Buffer.from('x') },
    { name: 'Z17e-γ.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 γ\n') }]);
  await expect(page.locator('#attachments')).toContainText('Z17e-γ.pdf');
  await expect(page.locator('#upload-refused')).toContainText('Z17e-οδηγίες.vbs');
  await page.setInputFiles('#f-uploads', Array.from({ length: 25 }, (_, i) => ({ name: `Z17e-μικρό-${i + 1}.pdf`, mimeType: 'application/pdf', buffer: Buffer.from(`%PDF-1.4 ${i}\n`) })));
  await expect(page.locator('#attachments')).toContainText('Z17e-μικρό-25.pdf', { timeout: 60000 });
  await expect(page.locator('#attachments .badge.rounded-pill').first()).toHaveText('28');
});

test('a receipt by e-mail is noted in Παρατηρήσεις at once, and a save keeps it (R1x)', async ({ page }) => {
  const subject = `R1x απόδειξη ${Date.now()}`;
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { fakelos: 'first', thema: subject, paratiriseis: 'Παλιά σημείωση' });
  await saveProtocol(page);
  const url = page.url();

  if (!(await page.locator('#f-receipt').isVisible())) await page.locator('#receipt-title button').click();
  await page.locator('#f-receipt').fill('receiver@example.test');
  await page.locator('#f-receipt').locator('xpath=..').getByRole('button', { name: 'Αποστολή' }).click();
  await expect(page.locator('.toast', { hasText: 'Στάλθηκε η απόδειξη' })).toBeVisible();
  const notes = page.locator('#f-paratiriseis');
  await expect(notes).toHaveValue(/^Παλιά σημείωση, \d\d\/\d\d\/\d{4} \d\d:\d\d:\d\d απόδειξη παραλαβής σε receiver@example\.test$/);
  const noted = await notes.inputValue();
  // already saved: no red dot, and the top bar's links leave without a question
  await expect(page.locator('#form-save .unsaved-dot')).toBeHidden();
  await notes.scrollIntoViewIfNeeded();
  await evidence(page, 'r1x-receipt-noted');
  await Promise.all([page.waitForURL(/\/home$/), page.locator('nav.app-topbar').getByRole('link', { name: 'Νέο', exact: true }).click()]);
  await expect(page.locator('#unsaved-dialog')).toBeHidden();
  await page.goto(url);

  // a save afterwards keeps the note (it used to write the old text back)
  await page.locator('#f-thema').fill(`${subject} διορθωμένο`);
  await saveProtocol(page);
  await expect(page.locator('main > .alert', { hasText: 'Οι αλλαγές αποθηκεύτηκαν' })).toBeVisible();
  await page.goto(url);
  await expect(page.locator('#f-paratiriseis')).toHaveValue(noted);
  await expect(page.locator('#f-thema')).toHaveValue(`${subject} διορθωμένο`);
});

test('a copy offers the original\'s number for Σχετικοί αριθμοί, one click adds it (R1zb)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { fakelos: 'first', thema: `R1zb αρχικό ${Date.now()}` });
  await saveProtocol(page);
  const id = page.url().match(/\/home\/(\d+)$/)[1];
  const number = (await notice(page)).match(/(\d+\/\d{4})/)[1];

  await page.goto(`/home/${id}/1`);   // Αντιγραφή ως νέο
  const offer = page.locator('#related-suggestions');
  await expect(offer).toContainText(`+ ${number}`);
  await expect(page.locator('#related-box .related-pill')).toHaveCount(0);   // only offered, nothing added unasked
  await evidence(page, 'r1zb-copy-offers-number', { clip: await page.locator('#related-box').evaluate((el) => {
    const r = el.closest('.row').getBoundingClientRect();
    return { x: r.x, y: r.y - 10, width: r.width, height: r.height + 30 };
  }) });

  await offer.locator(`[data-suggest="${number}"]`).click();
  await expect(page.locator(`#related-box .related-pill[data-tag="${number}"]`)).toBeVisible();
  await expect(offer).toHaveCount(0);
  await evidence(page, 'r1zb-copy-number-added', { clip: await page.locator('#related-box').evaluate((el) => {
    const r = el.closest('.row').getBoundingClientRect();
    return { x: r.x, y: r.y - 10, width: r.width, height: r.height + 30 };
  }) });
});

// R1zc (owner, 2026-12-11): «Αρχή έκδοσης» above «Τόπος έκδοσης» and «Παραλήπτης»; a date field level with the field
// beside it (its label was larger, normal weight and further from its box, so the box sat lower)
test('Αρχή έκδοσης first; each date level with the field beside it (R1zc)', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  await login(page, 'writer');
  await page.goto('/home');
  for (const s of ['incoming', 'outgoing']) {
    const toggle = page.locator(`[data-section-toggle="${s}"]`);
    if ((await toggle.getAttribute('aria-expanded')) === 'false') await toggle.click();
  }
  const top = async (sel) => (await page.locator(sel).boundingBox()).y;
  // the order, top to bottom
  expect(await top('#f-in_arxi_ekdosis')).toBeLessThan(await top('#f-in_topos_ekdosis'));
  expect(Math.abs(await top('#f-in_topos_ekdosis') - await top('#f-in_paraliptis'))).toBeLessThan(1);
  expect(await top('#f-in_paraliptis')).toBeLessThan(await top('#f-in_perilipsi'));
  // a date's box at the same height as the text box beside it, and its label the same as theirs
  for (const [text, date] of [['#f-in_num', '#f-in_date'], ['#f-out_to', '#f-out_date']]) {
    expect(Math.abs(await top(text) - await top(date)), `${date} level with ${text}`).toBeLessThan(1);
    const look = (sel) => page.locator(`label[for="${sel.slice(1)}"]`).evaluate((l) => {
      const s = getComputedStyle(l); return `${s.fontSize} ${s.fontWeight}`;
    });
    expect(await look(date)).toBe(await look(text));
  }
  await evidence(page, 'r1zc-incoming-outgoing', { fullPage: true });
});

// R5zo: «Ενεργό έτος πρωτοκόλλησης» still last year (as in January before the administrator changes it): the form says
// so as it opens. The browser cannot move the server's clock; last year in the setting is the same situation.
test('the year in use still last year: a banner on the new protocol (R5zo)', async ({ page }) => {
  const lastYear = new Date().getFullYear() - 1;
  await login(page, 'admin');
  const previousYear = await setSetting(page, 'yearInUse', lastYear);
  const previousValidate = await setSetting(page, 'protocolValidate', 1);
  try {
    await page.context().clearCookies();
    await login(page, 'writer');
    await page.goto('/home');
    const banner = page.locator('#year-behind');
    await expect(banner).toHaveClass(/alert-danger/);
    await expect(banner).toContainText(`Το «Ενεργό έτος πρωτοκόλλησης» είναι ${lastYear}, ενώ σήμερα είναι ${lastYear + 1}.`);
    await expect(banner).toContainText('Νέο πρωτόκολλο δεν καταχωρίζεται μέχρι να αλλάξει.');
    await expect(banner).toContainText('Ενημερώστε τον διαχειριστή.');
    await evidence(page, 'r5zo-writer-refused', { clip: { x: 0, y: 0, width: 1440, height: 420 } });

    await page.context().clearCookies();
    await login(page, 'admin');
    await setSetting(page, 'protocolValidate', 0);
    await page.goto('/home');
    await expect(banner).toHaveClass(/alert-warning/);
    await expect(banner).toContainText(`Το νέο πρωτόκολλο θα καταχωριστεί στο ${lastYear}`);
    await evidence(page, 'r5zo-admin-amber', { clip: { x: 0, y: 0, width: 1440, height: 420 } });
    await banner.getByRole('link', { name: /Ρυθμίσεις/ }).click();
    await expect(page.locator('#s-yearInUse')).toBeVisible();
  } finally {
    await page.context().clearCookies();
    await login(page, 'admin');
    await setSetting(page, 'yearInUse', previousYear);
    await setSetting(page, 'protocolValidate', previousValidate);
  }
  await page.goto('/home');
  await expect(page.locator('#year-behind')).toHaveCount(0);
});

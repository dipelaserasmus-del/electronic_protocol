// R5zb (owner, 2026-12-08): each user chooses under ⚙ whether the inbox shows the e-mail below its form (default, as
// before) or beside it, in a pane on the right that follows the form being worked on, decided by how wide the page really
// is. Tagged @firefox: the office's computers use Firefox, so these run in Firefox too (playwright.config.js).
const { test, expect } = require('@playwright/test');
const { login, evidence, openInbox } = require('./helpers');

const prefer = (page, key, value) => page.evaluate(async ([key, value]) => {
  const r = await fetch('/preferences', { method: 'POST', credentials: 'same-origin', body: JSON.stringify({ key, value }),
    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json', 'Content-Type': 'application/json' } });
  return r.ok;
}, [key, value]);

/** the first waiting e-mail with a PDF, on whichever page (its page left open) */
async function findWithPdf(page) {
  for (const p of [1, 2, 3, 4, 5, 6, 7, 8]) {
    await openInbox(page, `/inbox?page=${p}`);
    const message = page.locator('article.inbox-message:not(.is-done):has(.inbox-attachment [data-preview-kind="pdf"])').first();
    if (await message.count()) return page.locator(`#msg-${await message.getAttribute('data-uid')}`);
  }
  throw new Error('no waiting e-mail with a PDF in the inbox');
}

/** the page of the inbox with the e-mail whose text contains `text`, and its <article> */
async function findEmail(page, text) {
  for (const p of [1, 2, 3, 4, 5, 6, 7, 8]) {
    await openInbox(page, `/inbox?page=${p}`);
    const message = page.locator('article.inbox-message', { hasText: text });
    if (await message.count()) return message;
  }
  throw new Error(`e-mail "${text}" not found in the inbox`);
}

// reset after every test, also one stopped by its time limit (a «finally» is not reached then), so the tests that follow
// see the inbox as a user who has not chosen
const pageErrors = [];
test.beforeEach(async ({ page }) => {
  pageErrors.length = 0;
  page.on('pageerror', (e) => pageErrors.push(String(e)));
});
test.afterEach(async ({ page }) => {
  for (const [key, value] of [['inboxMail', 'below'], ['narrowWidth', null], ['width', 'full']]) await prefer(page, key, value).catch(() => {});
  // a script error stops Livewire's redraw half-way (an @if inside wire:ignore did, R5zb): none may happen
  expect(pageErrors, 'no script errors on the page').toEqual([]);
});

const visibleUid = (page) => page.locator('.inbox-pane-mail:visible').getAttribute('data-uid');

test('the e-mail beside its form: it follows the form, goes green with the protocol\'s files to print (R5zb) @firefox', async ({ page }) => {
  test.setTimeout(180_000);   // one walk through the whole feature
  await page.setViewportSize({ width: 1920, height: 960 });   // the office's 1920×1080 screens, less Firefox's bars
  await login(page, 'writer');
  await openInbox(page, '/inbox');
  expect(await prefer(page, 'inboxMail', 'below')).toBe(true);
  await openInbox(page, '/inbox');   // as a user who has not chosen (a stopped run may have left it)
  try {
    // the choice under ⚙, the old layout pressed until chosen
    await expect(page.locator('#inbox-reading')).toHaveCount(0);
    await page.locator('#page-prefs').click();
    await expect(page.locator('[data-preference="inboxMail"][data-value="below"]')).toHaveAttribute('aria-pressed', 'true');
    const saved = page.waitForResponse((r) => r.url().endsWith('/preferences') && r.request().method() === 'POST');
    await page.locator('[data-preference="inboxMail"][data-value="beside"]').click();
    expect((await saved).status()).toBe(200);
    await expect(page.locator('#inbox-reading')).toBeVisible();   // drawn again at once
    await expect(page.locator('.inbox-pane-mail:visible')).toHaveCount(1);   // review: an e-mail in it at once, not after a scroll
    await expect(page.locator('#inbox-mail-nofit')).toBeHidden();   // it fits: no note
    await page.locator('#page-prefs').click();

    // 97-beside-pane for this test only; 96-beside-pane-firefox for its Firefox run (the two share the mock mailbox)
    const firefox = test.info().project.name === 'firefox';
    const message = await findEmail(page, firefox ? 'σεμινάριο ασφάλειας' : 'σεμινάριο ψηφιακών');
    const text = (await message.locator('.inbox-subject').textContent()).trim();
    const uid = await message.getAttribute('data-uid');
    const pane = page.locator(`#pane-${uid}`);
    // three panes: the list, the forms, the e-mail; the e-mail no longer below its form
    const [list, main, reading] = await Promise.all(['#inbox-sidebar', '.inbox-main', '#inbox-reading'].map((s) => page.locator(s).boundingBox()));
    expect(list.width).toBeGreaterThan(200);
    expect(main.width).toBeGreaterThan(640);   // the form's fields side by side (40rem)
    expect(reading.width).toBeGreaterThan(24 * 16 - 1);
    expect(reading.x).toBeGreaterThan(main.x + main.width - 20);
    await expect(message.locator('.inbox-mail')).toBeHidden();

    // the list on the left: the e-mail's form, and its e-mail in the pane at once
    await page.locator(`.inbox-sidebar-item[href="#msg-${uid}"]`).click();
    await expect(pane).toBeVisible();
    await expect(pane).toContainText(`Αρ. Πρωτ. ${firefox ? 4472 : 4471}/01-12-2026`);
    await expect(message).toHaveClass(/is-in-pane/);
    // the form worked on keeps its e-mail beside it while it is on screen
    await message.locator(`#f-${uid}-thema`).click();
    await page.mouse.wheel(0, 250);
    await page.waitForTimeout(400);
    expect(await visibleUid(page)).toBe(uid);
    // the pane stays in place, under the top bar
    const bar = await page.locator('.app-topbar').boundingBox();
    expect((await pane.boundingBox()).y).toBeGreaterThan(bar.y + bar.height - 1);
    await message.evaluate((el) => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
    await page.waitForTimeout(400);
    await evidence(page, 'r5zb-beside-1920');

    // ✓ stay in the form; the pane follows them
    const files = pane.locator('.inbox-attachment');
    const count = await message.locator('.inbox-attachment').count();
    await expect(files).toHaveCount(count);
    await expect(pane.locator('input[type=checkbox]')).toHaveCount(0);
    // the PDF first: the files to open over the pane; the last one, if another, left unticked
    const pdfAt = await files.evaluateAll((rows) => rows.findIndex((r) => r.querySelector('[data-preview-kind="pdf"]')));
    const off = count > 1 ? (pdfAt === count - 1 ? 0 : count - 1) : -1;
    if (off >= 0) {
      await message.locator('.inbox-attachment input[type=checkbox]').nth(off).uncheck();
      await expect(files.nth(off)).toHaveClass(/is-off/);
      await expect(files.nth(off)).toContainText('δεν θα αποθηκευτεί');
    }

    // a file opened from the pane: over the pane, the form beside it still usable
    await files.nth(pdfAt).locator('[data-preview-kind]').click();
    const modal = page.locator('#preview-modal');
    await expect(modal).toBeVisible();
    await expect(modal).toHaveClass(/preview-docked/);
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
    const [docked, paneBox] = await Promise.all([modal.boundingBox(), page.locator('#inbox-reading .inbox-pane').boundingBox()]);
    expect(Math.abs(docked.x - paneBox.x)).toBeLessThan(3);
    expect(Math.abs(docked.width - paneBox.width)).toBeLessThan(3);
    await expect(page.locator('#preview-stamp-later')).toBeVisible();   // R5z: the stamp comes with the number
    await evidence(page, 'r5zb-preview-in-pane');
    // R5zq (owner, 2026-12-18): the e-mail's bar and subject stay in view, the preview below them, also after a scroll
    const title = pane.locator('.inbox-pane-title');
    await expect(title).toHaveAttribute('title', (await title.innerText()).trim());   // the whole subject on hover
    await expect(title).toHaveCSS('-webkit-line-clamp', '2');
    const underHead = async () => {
      const [head, bar, box] = await Promise.all([pane.locator('.inbox-pane-subject').boundingBox(),
        pane.locator('.inbox-pane-head').boundingBox(), modal.boundingBox()]);
      expect(bar.y).toBeGreaterThanOrEqual(0);
      expect(Math.abs(box.y - (head.y + head.height))).toBeLessThan(3);
      expect(head.height).toBeLessThan(80);   // two lines at most
    };
    await expect(pane.locator('.inbox-pane-head')).toBeInViewport();
    await underHead();
    await page.mouse.move(400, 500);
    await page.mouse.wheel(0, 300);
    await page.waitForTimeout(300);
    await expect(pane.locator('.inbox-pane-head')).toBeInViewport();
    await underHead();
    await evidence(page, 'r5zq-head-above-preview');
    await message.locator(`#f-${uid}-in_perilipsi`).fill('Δοκιμή');   // the form beside it
    await expect(message.locator(`#f-${uid}-in_perilipsi`)).toHaveValue('Δοκιμή');
    await modal.locator('#preview-title').click();
    await page.keyboard.press('Escape');
    await expect(modal).toBeHidden();
    await expect(files.nth(pdfAt).locator('[data-preview-kind]')).toBeFocused();   // review: the keyboard back at its 👁
    // review: from the pane's preview to the form's 👁: the window opens with the file in it
    await files.nth(pdfAt).locator('[data-preview-kind]').click();
    await expect(modal).toHaveClass(/preview-docked/);
    await message.locator('.inbox-attachment [data-preview-kind]').first().click();
    await expect(modal).not.toHaveClass(/preview-docked/);
    await expect(modal).toBeVisible();   // Bootstrap shows the window after its backdrop has faded in
    await expect(page.locator('#preview-body > *')).toHaveCount(1);
    // the window fades in, and Bootstrap ignores Esc meanwhile: as a user would, again until it closes
    await expect(async () => { await page.keyboard.press('Escape'); await expect(modal).toBeHidden({ timeout: 500 }); }).toPass();

    // registered: the card short and green, the pane green with the protocol's files and «Με σφραγίδα»
    await message.locator(`#f-${uid}-fakelos`).click();
    await message.locator(`#folder-list-${uid} li[role=option]`).first().click();
    await message.locator('[data-action="register"]').click();
    const anyway = message.locator('[data-action="register-anyway"]');   // a run before left the same protocol
    const done = message.locator('.inbox-done');
    await expect(done.or(anyway)).toBeVisible();
    if (await anyway.isVisible()) await anyway.click();
    await expect(done).toContainText('Καταχωρίστηκε με αριθμό');
    await expect(pane).toBeVisible();   // still this one, though its card is short now
    await expect(pane).toHaveClass(/is-saved/);
    await expect(pane).toHaveCSS('border-top-color', 'rgb(25, 135, 84)');   // --bs-success
    await expect(pane.locator('.inbox-saved-files')).toContainText('Τα αρχεία του πρωτοκόλλου');
    await expect(pane.locator('.inbox-saved-file')).toHaveCount(1 + count - (off >= 0 ? 1 : 0));   // the e-mail itself and the ticked files
    await expect(pane.locator('[data-stamp-toggle]')).toBeVisible();
    await expect(message.locator('.inbox-saved-beside')).toBeVisible();
    await expect(message.locator('.inbox-saved-files')).toBeHidden();
    await expect(pane.locator('.inbox-pane-folded')).toBeHidden();   // R5l: folded
    await evidence(page, 'r5zb-registered-1920');
    await pane.locator('[data-preview-kind="pdf"]').click();
    await expect(modal).toHaveClass(/preview-docked/);
    await expect(page.locator('#preview-stamp')).toBeVisible();   // the real switch now
    await evidence(page, 'r5zb-registered-preview');
    await modal.locator('[data-bs-dismiss="modal"]').click();
    await expect(modal).toBeHidden();
    await pane.locator('[data-action="pane-show-mail"]').click();
    await expect(pane.locator('.inbox-pane-folded')).toBeVisible();
    // at the very end of the page the pane still stays whole below the top bar
    await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
    await expect.poll(async () => (await page.locator('#inbox-reading .inbox-pane').boundingBox()).y).toBeGreaterThan(bar.y + bar.height - 1);
    await expect(pane.locator('.inbox-pane-folded')).toContainText(text);

    // narrower windows: the list goes first, then the pane (the e-mail below its form, as before)
    await page.setViewportSize({ width: 1280, height: 900 });
    await expect(page.locator('#inbox-sidebar')).toBeHidden();
    await expect(page.locator('#inbox-reading')).toBeVisible();
    await evidence(page, 'r5zb-1280');
    await page.setViewportSize({ width: 960, height: 900 });   // half of a 1920 screen
    await expect(page.locator('#inbox-reading')).toBeHidden();
    const waiting = await findWithPdf(page);   // a page with an e-mail still waiting (this one may hold only the registered one)
    await expect(page.locator('#inbox-reading')).toBeHidden();
    await expect(page.locator('#inbox-mail-nofit')).toHaveCSS('display', 'block');
    await expect(waiting.locator('.inbox-mail')).toBeVisible();
    await expect(waiting.locator('[data-action="to-pane"]')).toBeHidden();
    await waiting.evaluate((el) => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
    await evidence(page, 'r5zb-960-half-screen', { clip: { x: 0, y: 0, width: 960, height: 900 } });

    // the narrow page: by how wide it really is (owner): 60rem below, 100rem beside
    await page.setViewportSize({ width: 1920, height: 960 });
    expect(await prefer(page, 'width', 'narrow')).toBe(true);
    expect(await prefer(page, 'narrowWidth', 60)).toBe(true);
    await openInbox(page, '/inbox');
    await expect(page.locator('#inbox-reading')).toBeHidden();
    expect(await prefer(page, 'narrowWidth', 100)).toBe(true);
    await openInbox(page, '/inbox');
    await expect(page.locator('#inbox-reading')).toBeVisible();
    await expect(page.locator('#inbox-sidebar')).toBeVisible();
  } finally {
    await prefer(page, 'narrowWidth', null).catch(() => {});
    await prefer(page, 'width', 'full').catch(() => {});
    await prefer(page, 'inboxMail', 'below').catch(() => {});
  }
});

test('Tab goes through a form in order, then to the pane only when asked (R5zb) @firefox', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'writer');
  await openInbox(page, '/inbox');
  try {
    expect(await prefer(page, 'inboxMail', 'beside')).toBe(true);
    await openInbox(page, '/inbox');
    // a waiting e-mail with a file to preview and another e-mail after it (after the page's last form comes the pane),
    // on whichever page (in Firefox, after Chromium's tests, the first pages may have none left)
    let uid;
    for (const p of [1, 2, 3, 4, 5, 6, 7, 8]) {
      await openInbox(page, `/inbox?page=${p}`);
      uid = await page.evaluate(() => {
        const all = [...document.querySelectorAll('article.inbox-message')];
        return all.slice(0, -1).find((a) => !a.classList.contains('is-done') && a.querySelector('.inbox-attachment [data-preview-kind]'))?.dataset.uid;
      });
      if (uid) break;
    }
    expect(uid, 'a waiting e-mail with a file, not the last on its page').toBeTruthy();
    const message = page.locator(`#msg-${uid}`);
    await message.locator(`#f-${uid}-fakelos`).focus();
    await page.keyboard.press('Escape');   // the folder list closed, as after choosing
    const seen = [];
    for (let i = 0; i < 80; i++) {
      await page.keyboard.press('Tab');
      const at = await page.evaluate((uid) => {
        const el = document.activeElement;
        return { id: el.id || el.dataset.action || el.tagName, inForm: !!el.closest(`#msg-${uid}`), inPane: !!el.closest('#inbox-reading'),
          article: el.closest('article.inbox-message')?.dataset.uid ?? null };
      }, uid);
      seen.push(at);
      if (!at.inForm) break;
    }
    const ids = seen.map((s) => s.id);
    // the fields in the order they are read, then the buttons, then the way to the e-mail beside
    // R5zt: Σχετικοί, Παραλήπτης, Τόπος έκδοσης and Διατήρηση are in the two folds, closed by default: one Tab stop each
    const order = ['thema', 'in_num', 'in_date', 'in_arxi_ekdosis', 'in_perilipsi', 'keywords']
      .map((f) => `f-${uid}-${f}`).concat(['register', 'register-receipt', 'mark-read', 'to-pane']);
    let from = 0;
    for (const id of order) {
      const at = ids.indexOf(id, from);
      expect(at, `${id} after ${order[order.indexOf(id) - 1] ?? 'Φάκελος'} (${ids.join(' → ')})`).toBeGreaterThanOrEqual(from);
      from = at + 1;
    }
    expect(seen.slice(0, -1).every((s) => s.inForm), 'nothing outside the form before its end').toBe(true);
    // after it, the next e-mail's form, never the pane by itself
    const after = seen[seen.length - 1];
    expect(after.inPane).toBe(false);
    expect(after.article).not.toBe(uid);

    // «Μετάβαση στο email (δεξιά)»: the keyboard goes on in the pane; «στη φόρμα» comes back
    await message.locator('[data-action="to-pane"]').focus();
    await expect(message.locator('[data-action="to-pane"]')).toBeVisible();   // shown when it has the focus
    await page.keyboard.press('Enter');
    await expect(page.locator(`#pane-${uid} .inbox-pane-body`)).toBeFocused();   // ↓ / PgDn read the e-mail
    await page.keyboard.press('Shift+Tab');
    await expect(page.locator(`#pane-${uid} [data-action="to-form"]`)).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(message).toBeFocused();

    // Codex review on #325: a preview over the pane closes when the page is made narrow (the pane goes)
    await page.locator(`#pane-${uid} [data-preview-kind]`).first().click();
    await expect(page.locator('#preview-modal')).toHaveClass(/preview-docked/);
    await page.locator('#page-prefs').click();
    await page.locator('[data-preference="width"][data-value="narrow"]').click();
    await expect(page.locator('#inbox-reading')).toBeHidden();
    await expect(page.locator('#preview-modal')).toBeHidden();
    await page.locator('[data-preference="width"][data-value="full"]').click();
    await page.locator('#page-prefs').click();   // closed
    await expect(page.locator('#inbox-reading')).toBeVisible();

    // review: a preview over the pane closes when the e-mail goes back below its form
    // Z39: back to the e-mail first. After narrow → full the page has reflowed and the focus is in ⚙, so the pane shows
    // the e-mail in the middle of the screen, which was another one in CI (master at 88a61ec, Chromium): #pane-<uid>
    // stayed hidden and the click timed out
    await message.focus();
    await expect(page.locator(`#pane-${uid}`)).toBeVisible();
    await page.locator(`#pane-${uid} [data-preview-kind]`).first().click();
    await expect(page.locator('#preview-modal')).toHaveClass(/preview-docked/);
    await page.locator('#page-prefs').click();
    await page.locator('[data-preference="inboxMail"][data-value="below"]').click();
    await expect(page.locator('#preview-modal')).toBeHidden();
    await expect(page.locator('#inbox-reading')).toHaveCount(0);
  } finally {
    await prefer(page, 'inboxMail', 'below').catch(() => {});
  }
});

// Z29: registered or moved to «Αναγνωσμένα» (inbox-done), the e-mail keeps the pane while the page is redrawn (its card
// leaves the screen for a moment); scrolled away by the user meanwhile, the pane follows the scrolling once that second
// is over (Codex review on #341: it stayed on the done e-mail for good)
test('a done e-mail keeps the pane for a moment, then the pane follows the scrolling (Z29) @firefox', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'writer');
  await openInbox(page, '/inbox');
  expect(await prefer(page, 'inboxMail', 'beside')).toBe(true);
  await openInbox(page, '/inbox');
  const uids = await page.locator('article.inbox-message').evaluateAll((all) => all.map((a) => a.dataset.uid));
  expect(uids.length, 'two e-mails on the first page').toBeGreaterThan(1);
  const [first, last] = [uids[0], uids[uids.length - 1]];
  await page.locator(`#msg-${first}`).scrollIntoViewIfNeeded();
  // as Livewire's «inbox-done» after a registration, then the user scrolls to the page's last e-mail at once
  await page.evaluate((uid) => window.dispatchEvent(new CustomEvent('inbox-done', { detail: { uid } })), first);
  await page.locator(`#msg-${last}`).evaluate((el) => el.scrollIntoView({ block: 'center', behavior: 'instant' }));
  await page.waitForTimeout(300);
  expect(await visibleUid(page), 'held during the redraw').toBe(first);
  await expect.poll(() => visibleUid(page), { timeout: 3000 }).not.toBe(first);   // then it follows the scrolling
});

// R5zc (owner, 2026-12-09): an e-mail with no text (95-no-text: a file only) says so where its text would be, in the pane
// and below its form, so an empty space is not taken for an e-mail that did not show
test('an e-mail without text says so, in the pane and below its form (R5zc) @firefox', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'writer');
  await openInbox(page, '/inbox');
  expect(await prefer(page, 'inboxMail', 'beside')).toBe(true);
  const message = await findEmail(page, 'Βεβαίωση παρακολούθησης σεμιναρίου');
  const uid = await message.getAttribute('data-uid');
  const pane = page.locator(`#pane-${uid}`);
  await page.locator(`.inbox-sidebar-item[href="#msg-${uid}"]`).click();
  await expect(pane).toBeVisible();
  const note = pane.locator('[data-empty-body]');
  await expect(note).toBeVisible();
  await expect(note).toContainText('Το email δεν έχει κείμενο.');
  await expect(note).toContainText('Ο αποστολέας έστειλε μόνο τα συνημμένα του.');
  await expect(note).toContainText('Δεν πρόκειται για σφάλμα εμφάνισης.');
  await expect(note).toHaveAttribute('role', 'note');
  await expect(pane.locator('.inbox-attachment')).toHaveCount(1);   // its file, above the note
  await expect(pane.locator('.inbox-text, iframe.inbox-html')).toHaveCount(0);
  await message.evaluate((el) => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
  await page.waitForTimeout(400);
  await evidence(page, 'r5zc-no-text-beside');

  // as before (below the form): the same note in the e-mail under its form
  expect(await prefer(page, 'inboxMail', 'below')).toBe(true);
  const below = await findEmail(page, 'Βεβαίωση παρακολούθησης σεμιναρίου');
  const belowNote = below.locator('.inbox-mail [data-empty-body]');
  await expect(belowNote).toBeVisible();
  await expect(belowNote).toContainText('Το email δεν έχει κείμενο.');
  await belowNote.scrollIntoViewIfNeeded();
  await evidence(page, 'r5zc-no-text-below');
});

// R5ze (owner, 2026-12-11): a click in the list on the left brought the e-mail's card to the top and left its envelope's
// strip (number, sender, date) and decoration under the top bar; now the envelope's top is just below the top bar
test('a click in the list on the left shows the whole envelope, its top below the top bar (R5ze) @firefox', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'writer');
  await openInbox(page, '/inbox');
  expect(await prefer(page, 'inboxMail', 'beside')).toBe(true);
  await openInbox(page, '/inbox');
  const items = page.locator('.inbox-sidebar-item');
  // the second e-mail, from the end of the page (the last ones cannot come up to the top: the page ends)
  const target = items.nth(1);
  const uid = (await target.getAttribute('href')).replace('#msg-', '');
  await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
  await page.waitForTimeout(300);
  await target.click();
  const box = page.locator(`#msg-${uid}`).locator('xpath=ancestor::div[contains(@class,"inbox-envelope") or contains(@class,"inbox-noenvelope")][1]');
  const barBottom = async () => (await page.locator('.app-topbar').boundingBox()).height;
  await expect.poll(async () => Math.round((await box.boundingBox()).y - await barBottom()), { timeout: 5000 })
    .toBeGreaterThanOrEqual(0);
  await page.waitForTimeout(400);   // the smooth scroll settled
  const gap = (await box.boundingBox()).y - await barBottom();
  expect(gap, 'the envelope starts below the top bar, not under it').toBeGreaterThanOrEqual(0);
  expect(gap, 'and close to it, not far down').toBeLessThan(30);
  await evidence(page, 'r5ze-list-click-envelope', { clip: { x: 0, y: 0, width: 1920, height: 520 } });
});

// R5ze (owner): which form the column on the right shows, also when that form is half-scrolled: a tab «N από M ▸» on the
// form, kept just below the top bar while any of the form is on screen; the column's number «◂ N από M» is its pair
test('the form shown on the right carries a tab, kept in view when half-scrolled (R5ze) @firefox', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'writer');
  await openInbox(page, '/inbox');
  expect(await prefer(page, 'inboxMail', 'beside')).toBe(true);
  await openInbox(page, '/inbox');
  const message = page.locator('article.inbox-message:not(.is-done)').nth(1);
  const uid = await message.getAttribute('data-uid');
  await page.locator(`.inbox-sidebar-item[href="#msg-${uid}"]`).click();
  await expect(page.locator(`#pane-${uid}`)).toBeVisible();
  const flag = message.locator('.inbox-pane-flag > span');
  await expect(flag).toBeVisible();
  const n = (await flag.innerText()).trim();
  expect(n).toMatch(/^\d+ από \d+$/);
  await expect(page.locator(`#pane-${uid} .inbox-pane-n`)).toHaveText(n);
  // the other forms carry none
  await expect(page.locator('.inbox-pane-flag > span:visible')).toHaveCount(1);

  // half-scrolled: the form's top 300px above the top bar, the tab still just below the bar
  await page.waitForTimeout(500);
  const barBottom = (await page.locator('.app-topbar').boundingBox()).height;
  const top = (await message.boundingBox()).y;
  // scrolled by the wheel, as a user does (a script's scroll would be put back by the click's hold, R5h)
  // the mouse over the form, inside the window (`.inbox-main` begins far above the screen once the page has scrolled)
  const form = await message.boundingBox();
  await page.mouse.move(form.x + form.width / 2, 600);
  await page.mouse.wheel(0, top - barBottom + 300);
  await expect.poll(async () => (await message.boundingBox()).y, { timeout: 5000 }).toBeLessThan(barBottom - 200);
  await page.waitForTimeout(300);   // the scroll settled
  const f = await flag.boundingBox();
  expect(f.y, 'the tab is on screen, below the top bar').toBeGreaterThanOrEqual(barBottom);
  expect(f.y, 'just below it').toBeLessThan(barBottom + 40);
  await evidence(page, 'r5ze-pane-tab-half-scrolled', { clip: { x: 0, y: 0, width: 1920, height: 520 } });
});

// R5zg (owner, 2026-12-11): a PDF open over the pane while the e-mail is registered: the window turns to the same file of
// the new protocol at once, with the real «Με σφραγίδα» (before: greyed out until it was closed and opened again)
test('registered with its PDF open: the window offers the stamp at once (R5zg) @firefox', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'writer');
  await openInbox(page, '/inbox');
  expect(await prefer(page, 'inboxMail', 'beside')).toBe(true);
  // its own e-mail, one per browser (make-emails.php): registering one the other tests use would leave them without it
  const firefox = test.info().project.name === 'firefox';
  const message = await findEmail(page, firefox ? 'Διαβιβαστικό εγγράφων συνεδρίου' : 'Διαβιβαστικό εγγράφων ημερίδας');
  const uid = await message.getAttribute('data-uid');
  await page.locator(`.inbox-sidebar-item[href="#msg-${uid}"]`).click();
  const pane = page.locator(`#pane-${uid}`);
  await expect(pane).toBeVisible();
  const modal = page.locator('#preview-modal');
  const pdf = pane.locator('.inbox-attachment [data-preview-kind="pdf"]').first();
  const key = (await pdf.getAttribute('data-preview-download')).split('/').pop();   // /viewEmailAttachment/<uid>/<key>
  await pdf.click();
  await expect(modal).toHaveClass(/preview-docked/);
  await expect(page.locator('#preview-stamp-later')).toBeVisible();
  await expect(page.locator('#preview-stamp')).toBeHidden();

  await message.locator(`#f-${uid}-fakelos`).click();
  await message.locator(`#folder-list-${uid} li[role=option]`).first().click();
  await message.locator('[data-action="register"]').click();
  const anyway = message.locator('[data-action="register-anyway"]');
  const done = message.locator('.inbox-done');
  await expect(done.or(anyway)).toBeVisible();
  if (await anyway.isVisible()) await anyway.click();
  await expect(done).toContainText('Καταχωρίστηκε με αριθμό');

  // still open, the same file, now the protocol's: the real switch, from the saved file's address. The same file by the
  // attachment's key (its saved name is made safe for every disk, so it may read differently)
  await expect(modal).toBeVisible();
  const saved = pane.locator(`[data-saved-files] [data-mail-key="${key}"] [data-preview-kind]`);
  await expect(saved).toHaveCount(1);
  await expect(page.locator('#preview-title')).toHaveText(await saved.getAttribute('data-preview-name'));
  await expect(page.locator('#preview-body iframe')).toHaveAttribute('src', new RegExp(`^${(await saved.getAttribute('data-preview-src')).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`));
  await expect(page.locator('#preview-stamp')).toBeVisible();
  await expect(page.locator('#preview-stamp-later')).toBeHidden();
  await expect(page.locator('#preview-body iframe')).toHaveAttribute('src', /\/download\/\d+/);
  await evidence(page, 'r5zg-stamp-after-register', { clip: await modal.locator('.modal-header').boundingBox() });

  // R5zp (owner, 2026-12-18): then the user scrolls on to the next e-mail (the wheel, over the forms): once its form is
  // the one in the middle of the screen, the pane shows it and the preview of the registered one's file closes
  // (the e-mail after it, or the one before when it is the page's last: scrolling up then)
  const [next, step] = await message.evaluate((el) => {
    const all = [...document.querySelectorAll('article.inbox-message')];
    const at = all.indexOf(el.closest('article.inbox-message'));
    return all[at + 1] ? [all[at + 1].dataset.uid, 200] : [all[at - 1]?.dataset.uid ?? null, -200];
  });
  expect(next, 'another e-mail on the page').not.toBeNull();
  await page.waitForTimeout(1200);   // Z29's hold after «inbox-done» is over
  // until its form fills the band the page watches (x-intersect on the article: 40%–45% of the window's height)
  const height = page.viewportSize().height;
  await page.mouse.move(400, 500);
  for (let i = 0; i < 60; i++) {
    const box = await page.locator(`#msg-${next}`).boundingBox();
    if (box && box.y < height * 0.38 && box.y + box.height > height * 0.47) break;
    await page.mouse.wheel(0, step);
    await page.waitForTimeout(60);
  }
  await expect(page.locator(`#pane-${next}`)).toBeVisible();
  await expect(pane).toBeHidden();
  await expect(modal).toBeHidden();
  await evidence(page, 'r5zp-next-email-after-scroll');
});

test('«N από M» on the form and on the pane at the same height while the form is scrolled (R5zs) @firefox', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 960 });
  await login(page, 'writer');
  expect(await prefer(page, 'inboxMail', 'beside')).toBe(true);
  for (const envelope of ['airmail', 'none']) {
    expect(await prefer(page, 'envelope', envelope)).toBe(true);
    await openInbox(page, '/inbox');
    const message = page.locator('article.inbox-message:not(.is-done)').nth(1);
    const uid = await message.getAttribute('data-uid');
    await page.locator(`.inbox-sidebar-item[href="#msg-${uid}"]`).click();
    await expect(page.locator(`#pane-${uid}`)).toBeVisible();
    await page.waitForTimeout(1200);   // the list's smooth scroll and its hold (inbox.js go())
    const middle = async (s) => { const b = await page.locator(s).boundingBox(); return b.y + b.height / 2; };
    const apart = async () => Math.abs(await middle(`#msg-${uid} .inbox-pane-flag > span`) - await middle(`#pane-${uid} .inbox-pane-n`));
    await page.mouse.move(700, 600);
    for (const by of [150, 200]) {   // the form's head has left: its pill is held under the top bar
      await page.mouse.wheel(0, by);
      await page.waitForTimeout(400);
      expect(await page.locator(`#msg-${uid} .inbox-message-head`).evaluate((el) => el.getBoundingClientRect().top)).toBeLessThan(60);
      expect(await apart()).toBeLessThan(1);
    }
    if (envelope === 'airmail') await evidence(page, 'r5zs-same-height');
  }
  expect(await prefer(page, 'envelope', null)).toBe(true);
});

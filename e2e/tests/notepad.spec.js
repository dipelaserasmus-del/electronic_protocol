// N05: the notepad: a tab on the right of every page; nothing from the text ever runs; saved about a second after
// typing; an older copy in another tab is told.
// N07 (owner, 2026-12-05): one mode, as in Apple Notes: the user writes straight into the formatted text; the toolbar
// makes titles, headings, subheadings, bold, italic, lists, to-dos and links. The stored text is still the markdown of
// N05, so a note written either way opens the same.
const { test, expect } = require('@playwright/test');
const { login, evidence } = require('./helpers');

async function saved(page) {
  await expect(page.locator('#notepad-status')).toContainText('Αποθηκεύτηκε', { timeout: 10000 });
}

/** the note as the server stores it */
async function stored(page) {
  return page.evaluate(async () => (await (await fetch('/notes', { headers: { Accept: 'application/json' } })).json()).body);
}

/** sets the stored note (the tests share one database) */
async function storeNote(page, body) {
  await page.evaluate(async (text) => {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const headers = { 'X-CSRF-TOKEN': token, 'Content-Type': 'application/json', Accept: 'application/json' };
    await fetch('/notes', { method: 'POST', headers, body: JSON.stringify({ body: text, version: 0, force: true }) });
  }, body);
}

/** clicks the gutter on the left of an element (a to-do's circle, a heading's arrow) */
async function clickGutter(locator) {
  const box = await locator.boundingBox();
  await locator.page().mouse.click(box.x + 8, box.y + box.height / 2);
}

test('the notepad: one mode, formatted as it is written (N07)', async ({ page }) => {
  await login(page, 'reader');   // every role has one
  await page.goto('/home/list');
  await page.evaluate(() => { localStorage.removeItem('notes.open'); localStorage.removeItem('notes.folded'); });
  await storeNote(page, '');
  await page.reload();
  await expect(page.locator('#notepad-panel')).toBeHidden();   // closed by default

  await page.locator('#notepad-tab').click();
  const editor = page.locator('#notepad-editor');
  await expect(editor).toHaveAttribute('contenteditable', 'true');
  // one mode: no Προβολή / Επεξεργασία, no text area
  await expect(page.locator('#notepad-view, #notepad-edit, #notepad-text')).toHaveCount(0);
  await expect(page.locator('#notepad-toolbar button')).toHaveCount(10);

  await editor.click();
  await page.locator('#notepad-h1').click();
  await page.keyboard.type('Σήμερα');
  await expect(page.locator('#notepad-h1')).toHaveClass(/active/);
  await page.keyboard.press('Enter');
  await page.locator('#notepad-todo').click();
  await page.keyboard.type('Τηλέφωνο στη Διεύθυνση');
  await page.keyboard.press('Enter');
  await page.keyboard.type('Πρωτόκολλο εγκυκλίου');
  await page.keyboard.press('Enter');
  await page.keyboard.press('Enter');   // an empty to-do: out of the list
  await page.locator('#notepad-bold').click();
  await page.keyboard.type('Σημαντικό:');
  await page.locator('#notepad-bold').click();
  await page.keyboard.type(' η ');
  await page.locator('#notepad-italic').click();
  await page.keyboard.type('προθεσμία');
  await page.locator('#notepad-italic').click();
  await page.keyboard.type(' λήγει την Παρασκευή.');
  await page.keyboard.press('Enter');
  await page.locator('#notepad-h2').click();
  await page.keyboard.type('Χρήσιμα');
  await page.keyboard.press('Enter');
  await page.locator('#notepad-list').click();
  await page.keyboard.type('Διαύγεια');
  await page.keyboard.press('Shift+Home');
  page.once('dialog', (d) => d.accept('https://diavgeia.gov.gr'));
  await page.locator('#notepad-link').click();
  await page.keyboard.press('End');
  await page.keyboard.press('Enter');
  await page.keyboard.press('Enter');
  await page.locator('#notepad-h3').click();
  await page.keyboard.type('Λεπτομέρειες');
  await page.keyboard.press('Enter');
  // marks typed as text stay text
  await page.keyboard.type('# όχι τίτλος, *όχι πλάγια*, 1. όχι λίστα');
  await page.keyboard.press('Enter');
  await page.keyboard.type('1. όχι λίστα ούτε εδώ');

  await expect(editor.locator('h1')).toHaveText('Σήμερα');
  await expect(editor.locator('h2')).toHaveText('Χρήσιμα');
  await expect(editor.locator('h3')).toHaveText('Λεπτομέρειες');
  await expect(editor.locator('li.note-todo')).toHaveText(['Τηλέφωνο στη Διεύθυνση', 'Πρωτόκολλο εγκυκλίου']);
  await saved(page);

  // a to-do ticked on its circle
  await clickGutter(editor.locator('li.note-todo').nth(1));
  await expect(editor.locator('li.note-todo').nth(1)).toHaveClass(/done/);
  await expect(page.locator('#notepad-status')).toContainText('Μη αποθηκευμένες');
  await saved(page);
  expect(await stored(page)).toBe([
    '# Σήμερα',
    '- [ ] Τηλέφωνο στη Διεύθυνση',
    '- [x] Πρωτόκολλο εγκυκλίου',
    '**Σημαντικό:** η _προθεσμία_ λήγει την Παρασκευή.',
    '## Χρήσιμα',
    '- [Διαύγεια](https://diavgeia.gov.gr/)',
    '### Λεπτομέρειες',
    '\\# όχι τίτλος, \\*όχι πλάγια\\*, 1. όχι λίστα',
    '1\\. όχι λίστα ούτε εδώ',
  ].join('\n'));
  await evidence(page, 'n07-notepad');

  // drawn again from the stored text on the next page: the same, and the typed marks still text
  await page.goto('/about');
  await expect(editor.locator('h1')).toHaveText('Σήμερα');
  await expect(editor.locator('strong')).toHaveText('Σημαντικό:');
  await expect(editor.locator('em')).toHaveText('προθεσμία');
  await expect(editor.locator('a[href="https://diavgeia.gov.gr/"]')).toHaveText('Διαύγεια');
  await expect(editor.locator('li.note-todo.done')).toHaveText('Πρωτόκολλο εγκυκλίου');
  await expect(editor.locator('p').last()).toHaveText('1. όχι λίστα ούτε εδώ');
  await expect(editor.locator('p').nth(-2)).toHaveText('# όχι τίτλος, *όχι πλάγια*, 1. όχι λίστα');
  await expect(editor.locator('ol')).toHaveCount(0);
  await expect(editor.locator('h1, h2, h3')).toHaveCount(3);

  // a heading's arrow folds its section (up to the next heading of the same or a higher level), and it stays folded
  await clickGutter(editor.locator('h2'));
  await expect(editor.locator('h3')).toBeHidden();   // a subheading folds with its heading
  await expect(editor.locator('li.note-todo').first()).toBeVisible();
  await clickGutter(editor.locator('h1'));
  await expect(editor.locator('li.note-todo').first()).toBeHidden();
  await expect(editor.locator('h2')).toBeHidden();
  await page.reload();
  await expect(editor.locator('h1')).toHaveClass(/folded/);
  await expect(editor.locator('li.note-todo').first()).toBeHidden();
  await clickGutter(editor.locator('h1'));
  await expect(editor.locator('li.note-todo').first()).toBeVisible();
  await expect(editor.locator('h3')).toBeHidden();   // its own heading is still folded
  await clickGutter(editor.locator('h2'));
  await expect(editor.locator('h3')).toBeVisible();

  // review of N07: Enter at the end of a folded heading opens its section, the new line is in view
  await clickGutter(editor.locator('h2'));
  await expect(editor.locator('h3')).toBeHidden();
  await editor.locator('h2').click({ position: { x: 60, y: 5 } });
  await page.keyboard.press('End');
  await page.keyboard.press('Enter');
  await page.keyboard.type('Νέα γραμμή');
  await expect(editor.getByText('Νέα γραμμή')).toBeVisible();
  await expect(editor.locator('h2')).not.toHaveClass(/folded/);
  await expect(editor.locator('h3')).toBeVisible();
  // and Shift+Enter in a list item is a new item, not a break that saving would lose
  await editor.locator('li', { hasText: 'Τηλέφωνο' }).click({ position: { x: 60, y: 5 } });
  await page.keyboard.press('End');
  await page.keyboard.press('Shift+Enter');
  await page.keyboard.type('Δεύτερη');
  await expect(editor.locator('li br')).toHaveCount(0);
  await saved(page);
  expect(await stored(page)).toContain('- [ ] Τηλέφωνο στη Διεύθυνση\n- [ ] Δεύτερη\n');
  expect(await stored(page)).toContain('## Χρήσιμα\nΝέα γραμμή\n');

  // a heading button again on the same heading: back to plain text; the to-do button again: back to plain text
  await editor.locator('h3').click();
  await page.locator('#notepad-h3').click();
  await expect(editor.locator('h3')).toHaveCount(0);
  await editor.locator('li.note-todo').first().click({ position: { x: 60, y: 5 } });
  await page.locator('#notepad-todo').click();
  await expect(editor.locator('li.note-todo')).toHaveCount(2);
  await saved(page);
  expect(await stored(page)).toMatch(/^# Σήμερα\nΤηλέφωνο στη Διεύθυνση\n- \[ \] Δεύτερη\n- \[x\] Πρωτόκολλο εγκυκλίου\n[\s\S]*\nΛεπτομέρειες\n/);

  // leave it empty for the other tests
  await editor.click();
  await page.keyboard.press('ControlOrMeta+A');
  await page.keyboard.press('Delete');
  await saved(page);
  expect(await stored(page)).toBe('');
});

test('the notepad: nothing from the text or a paste runs, old notes open formatted (N05, N07)', async ({ page }) => {
  await login(page, 'reader');
  await page.goto('/home/list');
  await page.evaluate(() => { localStorage.setItem('notes.open', 'true'); localStorage.removeItem('notes.folded'); });
  await storeNote(page, [
    '# Σήμερα',
    '* [ ] γραμμένο με αστερίσκο',
    '**έντονα** και *πλάγια* και `κώδικας`',
    '- [κακός σύνδεσμος](javascript:alert(1))',
    '<img src=x onerror="window.__xss = 1">',
  ].join('\n'));
  await page.reload();
  const editor = page.locator('#notepad-editor');
  await expect(editor.locator('h1')).toHaveText('Σήμερα');
  await expect(editor.locator('li.note-todo')).toHaveText('γραμμένο με αστερίσκο');
  await expect(editor.locator('em')).toHaveText('πλάγια');
  await expect(editor.locator('code')).toHaveText('κώδικας');
  await expect(editor.locator('a')).toHaveCount(0);   // the javascript: one stays text
  await expect(editor).toContainText('[κακός σύνδεσμος](javascript:alert(1))');
  await expect(editor.locator('img')).toHaveCount(0);
  await expect(editor).toContainText('<img src=x');

  // pasted HTML comes in as its plain text
  await editor.locator('p').last().click();
  await page.keyboard.press('End');
  await page.evaluate(() => {
    const dt = new DataTransfer();
    dt.setData('text/html', '<img src=y onerror="window.__xss = 2"><b>επικολλημένο</b>');
    dt.setData('text/plain', ' επικολλημένο');
    document.getElementById('notepad-editor').dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
  });
  await expect(editor.locator('p').last()).toContainText('onerror="window.__xss = 1"> επικολλημένο');
  await expect(editor.locator('img, b')).toHaveCount(0);
  await saved(page);
  expect(await page.evaluate(() => window.__xss)).toBeUndefined();
  // stored again from what the editor shows: the formatting kept, the characters that were text escaped
  const body = await stored(page);
  expect(body).toContain('- [ ] γραμμένο με αστερίσκο');
  expect(body).toContain('- \\[κακός σύνδεσμος\\](javascript:alert(1))');
  expect(body).toContain('**έντονα** και _πλάγια_ και `κώδικας`');
  expect(body.split('\n').pop()).toBe('<img src=x onerror="window.\\_\\_xss = 1"> επικολλημένο');

  // review of N07: italic inside a word, a bold link's label and bold italic come back formatted, not as marks
  await page.evaluate(() => {
    const ed = document.getElementById('notepad-editor');
    ed.innerHTML = '<p>pre<i>fix</i>ed <a href="https://example.com"><b>Example</b></a> <b><i>both</i></b></p>';
    ed.dispatchEvent(new InputEvent('input', { bubbles: true }));
  });
  await saved(page);
  expect(await stored(page)).toBe('pre_fix_ed [**Example**](https://example.com/) **_both_**');
  await page.reload();
  await expect(editor.locator('em').first()).toHaveText('fix');
  await expect(editor.locator('a[href="https://example.com/"] strong')).toHaveText('Example');
  await expect(editor.locator('strong em')).toHaveText('both');
  await expect(editor).toHaveText('prefixed Example both');

  // a link opens in a new tab; a link to anything but http(s) / mailto is refused
  const dialogs = [];
  page.on('dialog', (d) => { dialogs.push(d.type()); return d.type() === 'prompt' ? d.accept('javascript:alert(3)') : d.accept(); });
  await page.locator('#notepad-link').click();
  await expect.poll(() => dialogs).toEqual(['prompt', 'alert']);
  await expect(editor.locator('a')).toHaveCount(1);   // only the example's
  await expect(editor.locator('a[href^="javascript"]')).toHaveCount(0);

  await storeNote(page, '');
});

test('the notepad: two tabs, and leaving right after typing (N05)', async ({ page, context }) => {
  await login(page, 'reader');
  await page.goto('/home/list');
  await page.evaluate(() => localStorage.setItem('notes.open', 'true'));
  await storeNote(page, 'Αρχή');
  await page.reload();
  const editor = page.locator('#notepad-editor');
  await expect(editor).toHaveText('Αρχή');

  // a second tab saves; this one, with the older copy, is told and chooses
  const other = await context.newPage();
  await other.goto('/home/list');
  await expect(other.locator('#notepad-editor')).toHaveAttribute('contenteditable', 'true');   // loaded
  await other.locator('#notepad-editor').fill('Από την άλλη καρτέλα');
  await saved(other);
  await editor.fill('Από αυτή την καρτέλα');
  await expect(page.locator('#notepad-conflict')).toBeVisible({ timeout: 10000 });
  await evidence(page, 'n07-conflict');
  await page.locator('#notepad-mine').click();
  await saved(page);
  await other.reload();
  await expect(other.locator('#notepad-editor')).toHaveText('Από αυτή την καρτέλα');

  // the other way: the newer copy taken, drawn into the editor
  await other.locator('#notepad-editor').fill('Νεότερο από την άλλη');
  await saved(other);
  await editor.fill('Παλιό εδώ');
  await expect(page.locator('#notepad-conflict')).toBeVisible({ timeout: 10000 });
  await page.locator('#notepad-theirs').click();
  await expect(editor).toHaveText('Νεότερο από την άλλη');
  await other.close();

  // review of N05: leaving the page right after typing (before the autosave) loses nothing
  await editor.fill('Γράφτηκε και έφυγα αμέσως');
  await page.goto('/about');
  await expect(page.locator('#notepad-editor')).toHaveText('Γράφτηκε και έφυγα αμέσως');
  await saved(page);
  expect(await stored(page)).toBe('Γράφτηκε και έφυγα αμέσως');

  await storeNote(page, '');
});

// N08 (owner, 2026-12-05): two buttons type in today's date and the time now, Greek time, at the cursor
test('the notepad: today\'s date and the time at the cursor (N08)', async ({ page }) => {
  // 23:30 UTC on 31 December is already 01:30 on 1 January in Greece: the note says the Greek date and time
  await page.clock.setFixedTime(new Date('2026-12-31T23:30:00Z'));
  await login(page, 'reader');
  await page.goto('/home/list');
  await page.evaluate(() => localStorage.setItem('notes.open', 'true'));
  await storeNote(page, '- [ ] Τηλεφώνημα');
  await page.reload();
  const editor = page.locator('#notepad-editor');
  await expect(editor.locator('li')).toHaveText('Τηλεφώνημα');
  await editor.locator('li').click({ position: { x: 120, y: 5 } });
  await page.keyboard.press('End');
  await page.keyboard.type(' στις ');
  await page.locator('#notepad-date').click();
  await page.keyboard.type(', ');
  await page.locator('#notepad-time').click();
  await expect(editor.locator('li')).toHaveText('Τηλεφώνημα στις 01/01/2027, 01:30');
  await saved(page);
  expect(await stored(page)).toBe('- [ ] Τηλεφώνημα στις 01/01/2027, 01:30');
  await evidence(page, 'n08-date-time');
  await storeNote(page, '');
});

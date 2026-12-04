// S07 (owner, 2026-12-04): a writer registers a protocol in a folder that assigns its protocols to that same writer.
// The assignment only adds the outgoing part: as the one who registered it, the writer still changes the whole
// protocol (before S07 «Γενικά» and «Εισερχόμενο» were locked, only «Εξερχόμενο» was open).
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol, notice } = require('./helpers');

test('the writer who registered a protocol assigned to them edits all of it (S07)', async ({ browser }) => {
  const admin = await browser.newPage();
  await login(admin, 'admin');
  const before = {
    allow: await setSetting(admin, 'allowWriterUpdateProtocol', '1'),   // only their own entries
    minutes: await setSetting(admin, 'allowWriterUpdateProtocolTimeInMinutes', '0'),
  };
  const code = `Φ.S07.${String(Date.now()).slice(-6)}`;
  try {
    await admin.goto('/keep');
    await admin.locator('#folder-new').click();
    await admin.locator('#f-fakelos').fill(code);
    await admin.locator('#f-describe').fill('Ανάθεση στον συντάκτη');
    await admin.locator('#folder-rules').getByLabel('Συγγραφέας Δοκιμών').first().check();
    await admin.locator('#folder-save').click();
    await expect(admin.locator('#app-toasts .toast')).toContainText('προστέθηκε');

    const page = await browser.newPage();
    await page.setViewportSize({ width: 1600, height: 1000 });
    await login(page, 'writer');
    await page.goto('/home');
    const thema = `S07 δικό μου και ανατεθειμένο ${Date.now()}`;
    await fillProtocol(page, { fakelos: code, thema });
    await saveProtocol(page);
    expect(await notice(page)).toContain('Διεκπεραίωση: Συγγραφέας Δοκιμών');

    // every part of the form is open, and a change of the subject is kept
    // one field of each part: «Γενικά», «Εισερχόμενο», «Εξερχόμενο»
    for (const id of ['thema', 'in_num', 'out_to']) await expect(page.locator(`#f-${id}`)).toBeEditable();
    await evidence(page, 's07-all-open');
    await fillProtocol(page, { thema: `${thema} αλλαγμένο` });
    await saveProtocol(page, { expectSaved: false });   // the same page: wait for the save itself
    await expect(page.locator('main > .alert').first()).toBeVisible();
    await page.reload();
    await expect(page.locator('#f-thema')).toHaveValue(`${thema} αλλαγμένο`);
    await page.close();
  } finally {
    await setSetting(admin, 'allowWriterUpdateProtocolTimeInMinutes', before.minutes);
    await setSetting(admin, 'allowWriterUpdateProtocol', before.allow);
    await admin.close();
  }
});

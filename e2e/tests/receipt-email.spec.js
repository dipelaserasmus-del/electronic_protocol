// R7a: the receipt e-mail (protocol form → «Απόδειξη παραλαβής με email» → Αποστολή), laid out as the printable
// receipt: the number and the date, «Ο/Η παραλαβών/ούσα» with the receiver, and the stamp with the protocol's number
// and date as a picture inside the e-mail. Read back from the dev stack's Mailpit (it catches every outgoing e-mail).
const { test, expect } = require('@playwright/test');
const { login, evidence, fillProtocol, saveProtocol, setSetting, notice } = require('./helpers');

/** Mailpit's web UI: the app's host, port 8025 (MAILPIT_URL to override) */
function mailpit(baseURL) {
  if (process.env.MAILPIT_URL) return process.env.MAILPIT_URL;
  const url = new URL(baseURL);
  url.port = '8025';
  return url.origin;
}

test('receipt e-mail with the receiver and the stamp (R7a)', async ({ page, baseURL, request }) => {
  const stamp = Date.now();
  const to = `r7a-${stamp}@example.test`;
  const subject = `R7a απόδειξη ${stamp}`;

  await login(page, 'admin');
  const previous = await setSetting(page, 'putStamp', '1');   // a stamp in use: the e-mail carries it
  try {
    await page.goto('/home');
    await fillProtocol(page, {
      fakelos: 'first', thema: subject, in_num: `Φ.${stamp % 1000}`, in_date: '03/01/2025',
      in_topos_ekdosis: 'Δοκιμή', in_arxi_ekdosis: 'Διεύθυνση Δοκιμής', in_paraliptis: 'Διευθυντής',
    });
    await saveProtocol(page);
    // after the save the number is text (an input only while it may still change)
    const number = (await page.locator('#f-protocolnum').evaluate((el) => el.value ?? el.textContent)).trim();
    expect(number).toMatch(/^\d+$/);

    if (await page.locator('#f-receipt').isHidden()) await page.locator('#receipt-title .section-toggle').click();
    await page.locator('#f-receipt').fill(to);
    await page.getByRole('button', { name: 'Αποστολή', exact: true }).click();
    await expect(page.locator('#app-toasts .toast').filter({ hasText: 'απόδειξη παραλαβής' }).first()).toBeVisible();

    // the e-mail, as a mail program shows it
    const box = mailpit(baseURL);
    let id;
    await expect.poll(async () => {
      const found = await (await request.get(`${box}/api/v1/search?query=${encodeURIComponent(`to:${to}`)}`)).json();
      id = found.messages?.[0]?.ID;
      return id;
    }, { timeout: 15000 }).toBeTruthy();
    const message = await (await request.get(`${box}/api/v1/message/${id}`)).json();
    expect(message.Inline.map((p) => [p.FileName, p.ContentType])).toEqual([['stamp.png', 'image/png']]);

    const mail = await page.context().newPage();
    await mail.setViewportSize({ width: 760, height: 900 });
    await mail.goto(`${box}/view/${id}.html`);
    await expect(mail.locator('body')).toContainText(subject);
    await expect(mail.locator('body')).toContainText(`${number}/`);
    await expect(mail.locator('body')).toContainText('Φ.' + (stamp % 1000) + ' / 03/01/2025');
    await expect(mail.getByText('Διευθυντής', { exact: true })).toBeVisible();
    const img = mail.locator('img[alt^="Σφραγίδα:"]');
    await expect(img).toHaveAttribute('alt', new RegExp(`^Σφραγίδα: ${number} / \\d\\d/\\d\\d/\\d{4}$`));
    await expect.poll(() => img.evaluate((el) => el.complete && el.naturalWidth)).toBeGreaterThan(100);   // the picture arrived
    await evidence(mail, 'r7a-receipt-email', { fullPage: true });
    await mail.setViewportSize({ width: 390, height: 900 });
    await evidence(mail, 'r7a-receipt-email-phone', { fullPage: true });
    await mail.close();
  } finally {
    await setSetting(page, 'putStamp', previous);
  }
});

// R7b (owner, 2026-12-04): a new protocol starts with the user as «Παραλήπτης»; «Αποστολή» of the receipt with changes
// not saved asks to save them first, then sends the receipt with what the form shows
test('the receiver is the user and the receipt is sent after saving the changes (R7b)', async ({ page, baseURL, request }) => {
  const stamp = Date.now();
  const to = `r7b-${stamp}@example.test`;

  await login(page, 'admin');
  await page.goto('/home');
  await expect(page.locator('#f-in_paraliptis')).toHaveValue('Διαχειριστής Δοκιμών');
  await page.locator('#f-in_paraliptis').scrollIntoViewIfNeeded();
  await evidence(page, 'r7b-receiver');
  await fillProtocol(page, { fakelos: 'first', thema: `R7b πριν ${stamp}`, in_num: `Φ.${stamp % 1000}`, in_date: '03/01/2025',
    in_topos_ekdosis: 'Δοκιμή', in_arxi_ekdosis: 'Διεύθυνση Δοκιμής' });
  await saveProtocol(page);
  await expect(page.locator('#f-in_paraliptis')).toHaveValue('Διαχειριστής Δοκιμών');

  // a change not saved, then Αποστολή: the page asks
  const subject = `R7b μετά ${stamp}`;
  await fillProtocol(page, { thema: subject });
  if (await page.locator('#f-receipt').isHidden()) await page.locator('#receipt-title .section-toggle').click();
  await page.locator('#f-receipt').fill(to);
  await page.locator('#receipt-send').click();
  const dialog = page.locator('#unsaved-dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog.locator('#unsaved-receipt-text')).toBeVisible();
  await expect(dialog.locator('#unsaved-discard')).toBeHidden();
  await expect(dialog.locator('.unsaved-changes')).toContainText(subject);
  await expect(dialog.locator('#unsaved-save')).toHaveText('Αποθήκευση και αποστολή');
  await evidence(page, 'r7b-save-and-send');
  await dialog.locator('#unsaved-save').click();
  // the same address again (/home/<id>): wait for the reloaded page's notice
  await expect(page.locator('main > .alert').first()).toContainText('Στάλθηκε η απόδειξη', { timeout: 15000 });

  const text = await notice(page);
  expect(text).toContain('Οι αλλαγές αποθηκεύτηκαν.');
  expect(text).toContain(`Στάλθηκε η απόδειξη:`);
  expect(text).toContain(`απόδειξη παραλαβής σε ${to}`);
  await expect(page.locator('#f-thema')).toHaveValue(subject);
  await evidence(page, 'r7b-saved-and-sent');

  // the e-mail has the new subject
  const box = mailpit(baseURL);
  let id;
  await expect.poll(async () => {
    const found = await (await request.get(`${box}/api/v1/search?query=${encodeURIComponent(`to:${to}`)}`)).json();
    id = found.messages?.[0]?.ID;
    return id;
  }, { timeout: 15000 }).toBeTruthy();
  const message = await (await request.get(`${box}/api/v1/message/${id}`)).json();
  expect(message.HTML).toContain(subject);
  expect(message.HTML).not.toContain(`R7b πριν ${stamp}`);
  expect(message.HTML).toContain('Διαχειριστής Δοκιμών');
});

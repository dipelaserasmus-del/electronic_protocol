// R1r (owner, 2026-12-01): an e-mail saved from a mail program (.eml), chosen or dropped in the new protocol form, fills the
// form in as the inbox does; nothing is saved until Αποθήκευση. Invented e-mails from tests/fixtures/emails/synthetic.
const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const { login, evidence, saveProtocol } = require('./helpers');

const fixture = (name) => fs.readFileSync(path.join(__dirname, '..', '..', 'tests', 'fixtures', 'emails', 'synthetic', name));

test('a chosen .eml fills the new form in, adds its attachments, and the form is saved as the user leaves it (R1r)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  await page.setInputFiles('#f-uploads', { name: 'Αποστολή στοιχείων.eml', mimeType: 'message/rfc822', buffer: fixture('04-multiple-attachments.eml') });

  const filled = page.locator('#email-filled');
  await expect(filled).toContainText('συμπληρώθηκαν: Θέμα');
  await expect(filled).toContainText('Προστέθηκαν 3 συνημμένα του.');
  await expect(page.locator('#f-thema')).toHaveValue('Αποστολή στοιχείων — πίνακες και σαρωμένο έγγραφο');
  await expect(page.locator('#f-in_arxi_ekdosis')).toHaveValue('ΚΕΠΕΑ Δοκιμής <kepa@example.test>');
  await expect(page.locator('#f-in_date')).toHaveValue('02/11/2026');
  await expect(page.locator('#f-in_num')).toHaveValue('12:15:00');
  await expect(page.locator('#f-paratiriseis')).toHaveValue('παρελήφθη με email');
  await expect(page.locator('.upload-row')).toHaveCount(4);
  await expect(page.locator('#f-reply_to_email')).toHaveValue('');   // a receipt only when the user asks
  await evidence(page, 'eml-filled-form', { fullPage: true });

  // the user changes a field, then saves
  await page.locator('#f-in_num').fill('Φ.12/345');
  await page.locator('#f-in_num').blur();
  await saveProtocol(page, { withoutFolder: true });   // R1t: asked first (the e-mail gives no folder; its attachments make the question)
  await expect(page.locator('#f-in_num')).toHaveValue('Φ.12/345');
  await expect(page.locator('#attachments')).toContainText('Πίνακας Α.pdf');
  await expect(page.locator('#attachments')).toContainText('Αποστολή στοιχείων.eml');
  await evidence(page, 'eml-saved-protocol', { fullPage: true });
});

test('a .eml dropped on the window fills the form in; the receipt goes to the sender on a click (R1r)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  const raw = fixture('11-outlook-winmail-dat.eml').toString('base64');
  // a real drop on the page, as from a mail program or the file manager
  await page.evaluate((b64) => {
    const bytes = Uint8Array.from(atob(b64), (c) => c.charCodeAt(0));
    const data = new DataTransfer();
    data.items.add(new File([bytes], 'Αίτηση μετακίνησης.eml', { type: 'message/rfc822' }));
    for (const type of ['dragenter', 'dragover', 'drop']) {
      document.body.dispatchEvent(new DragEvent(type, { bubbles: true, cancelable: true, dataTransfer: data }));
    }
  }, raw);

  await expect(page.locator('#email-filled')).toContainText('συμπληρώθηκαν: Θέμα');
  await expect(page.locator('#f-thema')).toHaveValue('Αίτηση μετακίνησης (Outlook winmail)');
  await expect(page.locator('.upload-row', { hasText: 'winmail.dat' })).toHaveCount(0);   // its files instead of it

  const sender = page.locator('#use-email-reply-to');
  await sender.scrollIntoViewIfNeeded();
  await expect(sender).toContainText('outlook@example.test');
  await sender.click();
  await expect(page.locator('#f-reply_to_email')).toHaveValue('outlook@example.test');
});

test('the note is brought into view after an .eml fills the form, also when the page was scrolled down (R1s)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await page.setInputFiles('#f-uploads', { name: 'Αποστολή στοιχείων.eml', mimeType: 'message/rfc822', buffer: fixture('04-multiple-attachments.eml') });
  await expect(page.locator('#email-filled')).toBeInViewport();
  await evidence(page, 'eml-note-in-view');
});

test('a section whose header is a legend keeps its border and corners, as the others (R1s, Safari)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  // Bootstrap's card made the fieldset a flex box: Safari then drew the legend in the top border (it ignores the float)
  for (const id of ['general', 'done']) {
    const card = page.locator(`fieldset.card:has([data-section-toggle="${id}"])`);
    expect(await card.evaluate((el) => getComputedStyle(el).display)).toBe('block');
    const [cardTop, headTop] = await card.evaluate((el) => [el.getBoundingClientRect().top, el.querySelector('legend').getBoundingClientRect().top]);
    expect(headTop).toBeGreaterThan(cardTop);   // inside the border, not on it
  }
  await evidence(page, 'section-headers', { clip: { x: 0, y: 300, width: 1440, height: 300 } });
});

// R1y (owner, 2026-12-04): an e-mail saved by Thunderbird starts with its «X-Mozilla-Status» lines and has a short text
// part, so the server's type check found «<!DOCTYPE html>» early and refused the whole file as a web page. Invented e-mail.
test('an e-mail saved by Thunderbird is dropped in like any other, not refused as a web page (R1y)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home');
  const raw = [
    'X-Mozilla-Status: 0001', 'X-Mozilla-Status2: 00000000', 'Return-Path: <school@example.test>',
    'Message-ID: <tb1@example.test>', 'Date: Fri, 4 Dec 2026 07:35:43 +0200', 'MIME-Version: 1.0', 'User-Agent: Mozilla Thunderbird',
    'Subject: =?UTF-8?B?' + Buffer.from('Fwd: ΑΔΕΙΑ ΔΟΚΙΜΗΣ').toString('base64') + '?=', 'To: protocol@school.test',
    'From: =?UTF-8?B?' + Buffer.from('Σχολείο Δοκιμής').toString('base64') + '?= <school@example.test>',
    'Content-Type: multipart/mixed; boundary="mix"', '', 'This is a multi-part message in MIME format.',
    '--mix', 'Content-Type: multipart/alternative; boundary="alt"', '',
    '--alt', 'Content-Type: text/plain; charset=UTF-8; format=flowed', 'Content-Transfer-Encoding: 8bit', '',
    '-------- Προωθημένο μήνυμα --------', 'Θέμα: ΑΔΕΙΑ ΔΟΚΙΜΗΣ', '',
    '--alt', 'Content-Type: text/html; charset=UTF-8', 'Content-Transfer-Encoding: 8bit', '',
    '<!DOCTYPE html>', '<html>', '  <body>', '    <p>Σας διαβιβάζουμε την αίτηση άδειας.</p>', '  </body>', '</html>', '--alt--', '',
    '--mix', 'Content-Type: text/plain; name="aitisi.txt"', 'Content-Disposition: attachment; filename="aitisi.txt"', '',
    'Αίτηση άδειας (δοκιμή)', '--mix--', '',
  ].join('\r\n');
  await page.evaluate((text) => {
    const data = new DataTransfer();
    data.items.add(new File([text], 'Fwd_ ΑΔΕΙΑ ΔΟΚΙΜΗΣ.eml', { type: 'message/rfc822' }));
    for (const type of ['dragenter', 'dragover', 'drop']) {
      document.body.dispatchEvent(new DragEvent(type, { bubbles: true, cancelable: true, dataTransfer: data }));
    }
  }, raw);

  await expect(page.locator('#email-filled')).toContainText('συμπληρώθηκαν: Θέμα');
  await expect(page.locator('#f-thema')).toHaveValue('Fwd: ΑΔΕΙΑ ΔΟΚΙΜΗΣ');
  await expect(page.locator('#upload-refused')).toHaveCount(0);   // before R1y: «δεν επιτρέπεται: είδος αρχείου που μπορεί να εκτελέσει κώδικα»
  await expect(page.locator('.upload-row', { hasText: 'Fwd_ ΑΔΕΙΑ ΔΟΚΙΜΗΣ.eml' })).toHaveCount(1);
  await expect(page.locator('.upload-row', { hasText: 'aitisi.txt' })).toHaveCount(1);
  await evidence(page, 'thunderbird-eml-accepted', { fullPage: true });
});

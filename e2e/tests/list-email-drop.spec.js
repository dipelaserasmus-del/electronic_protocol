// R7f (owner, 2026-12-08): an e-mail file (.eml) dropped on the protocol list → «Νέο πρωτόκολλο από email» → Νέο opens
// filled in from it, as if it had been dropped there. Invented e-mails from tests/fixtures/emails/synthetic.
const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const { login, evidence } = require('./helpers');

const fixture = (name) => fs.readFileSync(path.join(__dirname, '..', '..', 'tests', 'fixtures', 'emails', 'synthetic', name)).toString('base64');

/** a real drop on the page, as from a mail program or the file manager: [{ name, b64, type }] */
async function drop(page, files) {
  await page.evaluate((list) => {
    const data = new DataTransfer();
    for (const f of list) {
      data.items.add(new File([Uint8Array.from(atob(f.b64), (c) => c.charCodeAt(0))], f.name, { type: f.type }));
    }
    for (const type of ['dragenter', 'dragover', 'drop']) {
      document.body.dispatchEvent(new DragEvent(type, { bubbles: true, cancelable: true, dataTransfer: data }));
    }
  }, files);
}

const email = { name: 'Αποστολή στοιχείων.eml', b64: fixture('04-multiple-attachments.eml'), type: 'message/rfc822' };

test('an .eml dropped on the list asks, then opens Νέο filled in from it, as a drop there (R7f)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home/list');
  await drop(page, [email]);

  const dialog = page.locator('#list-email-dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('Αποστολή στοιχείων.eml');
  await expect(dialog).toContainText('Να δημιουργηθεί νέο πρωτόκολλο με βάση αυτό το email;');
  await expect(page.locator('#list-email-create')).toBeFocused();
  await evidence(page, 'list-email-dialog');

  // review: while it goes up (slowed down here) the dialog stays: Esc and a second drop change nothing, it opens Νέο
  await page.route('**/upload-file**', async (route) => { await new Promise((r) => setTimeout(r, 1500)); await route.continue(); });
  await page.locator('#list-email-create').click();
  await expect(page.locator('#list-email-create')).toBeDisabled();
  await page.keyboard.press('Escape');
  await drop(page, [{ ...email, name: 'Άλλο.eml' }]);
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('Αποστολή στοιχείων.eml');
  await page.waitForURL(/\/home$/);
  const filled = page.locator('#email-filled');
  await expect(filled).toContainText('συμπληρώθηκαν: Θέμα');
  await expect(filled).toContainText('Προστέθηκαν 3 συνημμένα του.');
  await expect(page.locator('#f-thema')).toHaveValue('Αποστολή στοιχείων — πίνακες και σαρωμένο έγγραφο');
  await expect(page.locator('#f-in_arxi_ekdosis')).toHaveValue('ΚΕΠΕΑ Δοκιμής <kepa@example.test>');
  await expect(page.locator('.upload-row')).toHaveCount(4);
  await expect(page.locator('.upload-row', { hasText: 'Αποστολή στοιχείων.eml' })).toHaveCount(1);
  // nothing saved yet: the filled-in form is a change not saved (red dot; leaving asks), as after a drop on Νέο
  await expect(page.locator('.unsaved-dot')).toBeVisible();
  await evidence(page, 'list-email-filled-form', { fullPage: true });

  // a reload does not take it again: the form opens empty
  page.once('dialog', (d) => d.accept());   // the browser's own «leave the page?»
  await page.reload();
  await expect(page.locator('#f-thema')).toHaveValue('');
  await expect(page.locator('#email-filled')).toHaveCount(0);
});

test('Άκυρο leaves the list as it was; other files are explained, never opened by the browser (R7f)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home/list');
  await drop(page, [email]);
  await expect(page.locator('#list-email-dialog')).toBeVisible();
  await page.locator('#list-email-close').click();
  await expect(page.locator('#list-email-dialog')).toBeHidden();
  await expect(page).toHaveURL(/\/home\/list/);

  // a PDF: said in the dialog, no «Νέο πρωτόκολλο»; the page stays the list
  await drop(page, [{ name: 'έγγραφο.pdf', b64: Buffer.from('%PDF-1.4\n%%EOF\n').toString('base64'), type: 'application/pdf' }]);
  await expect(page.locator('#list-email-problem')).toContainText('Στη λίστα μπορείτε να ρίξετε ένα email');
  await expect(page.locator('#list-email-create')).toBeHidden();
  await expect(page.locator('#list-email-close')).toBeFocused();   // shown in full (focus comes when it has opened)
  await evidence(page, 'list-email-not-eml');
  await page.locator('#list-email-close').click();
  await expect(page.locator('#list-email-dialog')).toBeHidden();

  // review: the right file dropped on the open dialog replaces its question; Άκυρο then closes it for good
  await drop(page, [{ name: 'έγγραφο.pdf', b64: Buffer.from('%PDF-1.4\n%%EOF\n').toString('base64'), type: 'application/pdf' }]);
  await expect(page.locator('#list-email-close')).toBeFocused();
  await drop(page, [email]);
  await expect(page.locator('#list-email-create')).toBeFocused();
  await page.locator('#list-email-close').click();
  await expect(page.locator('#list-email-dialog')).toBeHidden();
  await page.waitForTimeout(800);
  await expect(page.locator('#list-email-dialog')).toBeHidden();

  // two e-mails: one at a time
  await drop(page, [email, { ...email, name: 'Δεύτερο.eml' }]);
  await expect(page.locator('#list-email-problem')).toContainText('Ρίξτε ένα email τη φορά');
  await page.locator('#list-email-close').click();

  // a web page named .eml: refused by the server in the dialog, as on Νέο (R1y); the page stays the list
  await expect(page.locator('#list-email-dialog')).toBeHidden();
  await drop(page, [{ name: 'σελίδα.eml', b64: Buffer.from('<!DOCTYPE html>\n<html><body><p>x</p></body></html>\n').toString('base64'), type: 'message/rfc822' }]);
  await page.locator('#list-email-create').click();
  await expect(page.locator('#list-email-problem')).toContainText('δεν επιτρέπεται');
  await expect(page).toHaveURL(/\/home\/list/);
});

test('a drag that started on the list and lost its row (the list refreshed) does not block a later drop (R7f review)', async ({ page }) => {
  await login(page, 'writer');
  await page.goto('/home/list');
  // a row's link starts a drag; the refresh replaces the row before the drag ends, so no dragend reaches the page
  await page.evaluate(() => {
    const link = document.querySelector('table a[href]');
    link.dispatchEvent(new DragEvent('dragstart', { bubbles: true, cancelable: true, dataTransfer: new DataTransfer() }));
    link.remove();
  });
  await drop(page, [email]);
  await expect(page.locator('#list-email-dialog')).toBeVisible();
  await expect(page.locator('#list-email-create')).toBeFocused();
});

test('readers get no offer: the list has no drop target for them (R7f)', async ({ page }) => {
  await login(page, 'reader');
  await page.goto('/home/list');
  await expect(page.locator('#list-email-dialog')).toHaveCount(0);
});

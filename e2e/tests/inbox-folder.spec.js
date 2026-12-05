// R7c (owner, 2026-12-05): an administrator chooses the folder of the mail account that Εισερχόμενα reads, for
// every user; its name is shown on the page. The mock mailbox has INBOX.Σχολεία with one invented e-mail
// (docker/dev/make-emails.php).
const { test, expect } = require('@playwright/test');
const { login, evidence, openInbox } = require('./helpers');

const SUBJECT = 'Αίτημα από τον υποφάκελο Σχολεία';

/** Ρυθμίσεις → Λογαριασμός εισερχομένων → «Φάκελος εισερχομένων», chosen by its Greek name, saved */
async function chooseFolder(page, label) {
  await page.goto('/settings?setting=inboxFolder');
  const field = page.locator('#s-inboxFolder');
  if (label !== 'INBOX (προεπιλογή)') {
    await expect(field.locator('option', { hasText: label })).toHaveCount(1, { timeout: 60000 });   // read from the mail server
  }
  await field.selectOption({ label });
  await page.locator('#settings-save').click();
  await expect(page.locator('#app-toasts .toast', { hasText: /Αποθηκεύτηκαν|Καμία αλλαγή/ }).first()).toBeVisible();
}

test('an administrator chooses the inbox folder; every user reads it and sees its name (R7c)', async ({ page, browser }) => {
  await login(page, 'admin');
  await page.goto('/settings?setting=inboxFolder');
  const field = page.locator('#s-inboxFolder');
  await expect(field.locator('option', { hasText: 'INBOX.Σχολεία' })).toHaveCount(1, { timeout: 60000 });
  // the folders e-mails move to are never offered
  for (const done of ['inProtocol', 'beenRead']) {
    await expect(field.locator('option', { hasText: done })).toHaveCount(0);
  }

  try {
    await chooseFolder(page, 'INBOX.Σχολεία');
    await expect(page.locator('#s-inboxFolder')).toHaveValue(/^INBOX\./);
    await page.locator('[data-setting="inboxFolder"]').scrollIntoViewIfNeeded();
    await evidence(page, 'r7c-setting', { clip: await page.locator('#set-mailbox').boundingBox() });

    // a writer: the subfolder's e-mail, and the folder's name at the top
    const writer = await (await browser.newContext()).newPage();
    await login(writer, 'writer');
    await openInbox(writer);
    await expect(writer.locator('#inbox-folder')).toHaveText(/Φάκελος: INBOX\.Σχολεία/);
    await expect(writer.locator('article.inbox-message', { hasText: SUBJECT })).toHaveCount(1);
    await expect(writer.locator('article.inbox-message')).toHaveCount(1);   // none of INBOX's
    await evidence(writer, 'r7c-inbox-subfolder', { fullPage: false });
    await writer.context().close();
  } finally {
    await chooseFolder(page, 'INBOX (προεπιλογή)');   // the other tests read INBOX
  }
  await openInbox(page);
  await expect(page.locator('#inbox-folder')).toHaveText(/Φάκελος: INBOX\s*$/);
  await expect(page.locator('article.inbox-message', { hasText: SUBJECT })).toHaveCount(0);
});

// FR08: «Καταχώριση και προώθηση» and «Προώθηση» on «Εισερχόμενα» and on a protocol: only while forwarding is on; whom, in one dialog
// (a group without one of its schools, a contact who is a user and gets the protocol assigned); the protocol says to whom it went.
// Runs where the tests can reach Docker (as forwards.spec.js): two e-mails of its own are put into the mock mailbox. Invented schools.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const { login, evidence, openInbox } = require('./helpers');

const APP = process.env.E2E_APP_CONTAINER || 'ep-dev-app';
const USER = process.env.E2E_APP_USER || 'www-data';
const docker = (...args) => execFileSync('docker', args, { encoding: 'utf8', timeout: 150000 });
const php = (code) => docker('exec', '-u', USER, '-e', 'HOME=/tmp', APP, 'php', 'artisan', 'tinker', `--execute=${code}`);

let reachable = true;
try {
  docker('inspect', APP);
} catch {
  reachable = false;
}

async function mode(page, value) {
  await page.goto('/settings?section=contacts');
  await page.locator('#s-contactsMode').selectOption(value);
  await page.locator('#settings-save').click();
  if (await page.locator('#forwards-left-cancel').isVisible({ timeout: 1000 }).catch(() => false)) await page.locator('#forwards-left-cancel').click();
  await expect(page.locator('.toast', { hasText: /Αποθηκεύτηκαν|Καμία αλλαγή/ }).first()).toBeVisible();
}

async function find(page, text) {
  for (const p of [1, 2, 3, 4, 5]) {
    await openInbox(page, `/inbox?page=${p}`);
    const message = page.locator('article.inbox-message', { hasText: text }).first();
    if (await message.count()) return message;
  }
  throw new Error(`e-mail "${text}" not found in the inbox`);
}

/** A button of the e-mail, in the row or, where there is no room, under «⋯» */
async function press(message, action) {
  const button = message.locator(`[data-action="${action}"]`).first();
  if (!(await button.isVisible())) await message.locator('.pill-more > button').click();
  await button.click();
}

test.describe('forwarding from the inbox', () => {
  test.skip(!reachable, 'needs Docker, to put e-mails into the mock mailbox (CI has it)');

  test('registered and forwarded in one step, forwarded alone, and what the protocol says (FR08)', async ({ page }) => {
    test.setTimeout(240000);
    const stamp = Date.now();
    const boundary = 'fr08';
    const pdf = Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 200]>>endobj\ntrailer<</Root 1 0 R>>\n').toString('base64');
    const mail = (subject, id) => Buffer.from([
      'From: "Διεύθυνση Δοκιμής" <dieythynsi@example.test>', 'To: protocol@school.test', `Date: ${new Date().toUTCString().replace('GMT', '+0000')}`, `Message-ID: <fr08-${id}-${stamp}@example.test>`,
      'MIME-Version: 1.0', `Subject: =?UTF-8?B?${Buffer.from(subject).toString('base64')}?=`, `Content-Type: multipart/mixed; boundary="${boundary}"`, '',
      `--${boundary}`, 'Content-Type: text/plain; charset=utf-8', 'Content-Transfer-Encoding: 8bit', '', 'Σας στέλνουμε την εγκύκλιο για τις εκπαιδευτικές εκδρομές.', '',
      `--${boundary}`, 'Content-Type: application/pdf; name="egkyklios.pdf"', 'Content-Disposition: attachment; filename="egkyklios.pdf"', 'Content-Transfer-Encoding: base64', '', pdf, `--${boundary}--`, '',
    ].join('\r\n').replace('From: "Διεύθυνση Δοκιμής"', `From: =?UTF-8?B?${Buffer.from('Διεύθυνση Δοκιμής').toString('base64')}?=`)).toString('base64');
    const [first, second] = [`Εγκύκλιος για εκδρομές ${stamp}`, `Πρόσκληση σε ημερίδα ${stamp}`];
    php('$c = Webklex\\IMAP\\Facades\\Client::account("default"); $c->connect(); $f = $c->getFolderByPath("INBOX", true, true);'
      + `foreach (['${mail(first, 'a')}', '${mail(second, 'b')}'] as $m) { $f->appendMessage(base64_decode($m)); }`);
    php("$d = App\\Services\\Contacts\\Directory::class; $ids = []; foreach ([['1ο Δημοτικό Σχολείο Δοκιμής', 'dim1'], ['2ο Δημοτικό Σχολείο Δοκιμής', 'dim2'], ['1ο Νηπιαγωγείο Δοκιμής', 'nip1']] as [$n, $a]) {"
      + " $ids[] = $d::save(null, $d::tidy(['name' => $n, 'addresses' => [\"$a@fr08.example.test\"], 'kind' => 'school']))->id; }"
      + " $d::saveGroup(null, 'Σχολεία δοκιμής FR08', $ids); $u = App\\Models\\User::where('username', 'writer')->first();"
      + " $c = $d::save(null, $d::tidy(['name' => 'Τμήμα Δοκιμών', 'addresses' => ['tmima@fr08.example.test'], 'kind' => 'office'])); $c->update(['user_id' => $u?->id]);");

    await login(page, 'admin');
    try {
      await mode(page, 'contacts');
      const off = await find(page, first);
      await expect(off.locator('[data-action="forward"], [data-action="register-forward"]')).toHaveCount(0);
      await mode(page, 'forwarding');
      php('App\\Support\\SchedulerHeartbeat::beat();');   // CI's scheduler does; a bare stack has none

      // ---- registered and forwarded ----
      const message = await find(page, first);
      const uid = await message.getAttribute('data-uid');
      const dialog = page.locator('#forward-dialog');
      if (!(await message.locator(`#f-${uid}-fakelos`).inputValue())) {
        await press(message, 'register-forward');   // no folder: said at the field, no dialog
        await expect(message.locator('.invalid-feedback, .text-danger', { hasText: /φάκελο/i }).first()).toBeVisible();
        await expect(dialog).toBeHidden();
        await message.locator(`#f-${uid}-fakelos`).click();
        await message.locator(`#folder-list-${uid} li[role=option]`).first().click();
      }
      await press(message, 'register-forward');
      await expect(dialog).toBeVisible();
      await expect(dialog.locator('#forward-find')).toBeFocused();
      await expect(dialog.locator('#forward-send')).toBeDisabled();
      await expect(dialog.locator('#forward-subject')).toHaveValue(first);
      await page.keyboard.type('σχολεια δοκ');   // without accents
      await expect(dialog.locator('.forward-found [role=option]').first()).toContainText('Σχολεία δοκιμής FR08');
      await page.keyboard.press('Enter');
      await expect(dialog.locator('#forward-send')).toContainText('σε 3 παραλήπτες');
      await dialog.locator('.forward-group').click();
      await dialog.locator('#forward-members').getByLabel('1ο Νηπιαγωγείο Δοκιμής').click();
      await expect(dialog.locator('#forward-summary')).toContainText('σε 2 παραλήπτες');
      await dialog.locator('#forward-find').fill('τμημα δοκ');
      await dialog.locator('.forward-found [role=option]').first().click();
      await dialog.locator('#forward-assign select').selectOption('d');
      await dialog.locator('#forward-note').fill('Για ενημέρωση και ενέργειες.');
      await expect(dialog.locator('#forward-send')).toHaveText(/Καταχώριση και προώθηση σε 3 παραλήπτες/);
      await page.waitForTimeout(400);
      await evidence(page, 'fr08-dialog');
      await dialog.locator('#forward-send').click();
      await expect(dialog).toBeHidden({ timeout: 60000 });
      const done = message.locator('.inbox-done');
      await expect(done).toContainText(/Καταχωρίστηκε με αριθμό \d+\/\d{4}/);
      await expect(message.locator('.forwarded-note')).toContainText('σε 3 παραλήπτες · Σχολεία δοκιμής FR08 (χωρίς 1)');
      await message.scrollIntoViewIfNeeded();
      await evidence(page, 'fr08-registered', { clip: await message.boundingBox() });
      const [, number, year] = (await done.innerText()).match(/αριθμό (\d+)\/(\d{4})/);

      // ---- the protocol: to whom, the assignment, and again from there ----
      await page.goto(`/goto/${year}/${number}?find=1`);
      await expect(page.locator('.forwarded-note')).toContainText('Προωθείται');
      await evidence(page, 'fr08-protocol');
      await press(page.locator('body'), 'forward');
      await expect(dialog.locator('#forward-before')).toContainText('Έχει ήδη προωθηθεί');
      await expect(dialog.locator('#forward-subject')).toHaveValue(new RegExp(`^${number}/\\d\\d-\\d\\d-${year} `));
      await page.waitForTimeout(400);
      await evidence(page, 'fr08-again');
      await dialog.getByRole('button', { name: 'Άκυρο' }).last().click();
      await expect(dialog).toBeHidden();
      await page.locator('.forwarded-undo').click();
      await expect(page.locator('.forwarded-note')).not.toContainText('Σχολεία δοκιμής');

      // ---- forwarded without a protocol, to an address of no contact ----
      const other = await find(page, second);
      await press(other, 'forward');
      await expect(dialog).toBeVisible();
      await dialog.locator('#forward-find').fill('kapoios@fr08.example.test');
      await expect(dialog.locator('.forward-found')).toContainText('Προσθήκη: kapoios@fr08.example.test');
      await page.keyboard.press('Enter');
      await expect(dialog.locator('#forward-read')).toBeChecked();
      await expect(dialog.locator('#forward-send')).toHaveText(/^\s*Προώθηση σε 1 παραλήπτη/);
      await dialog.locator('#forward-send').click();
      await expect(dialog).toBeHidden();
      await expect(other).toContainText('αναγνωσμένα');
      await expect(other.locator('.forwarded-note')).toContainText('σε 1 παραλήπτη');
      await evidence(page, 'fr08-only', { clip: await other.boundingBox() });
    } finally {
      php("foreach (App\\Models\\Forward::where('subject', 'like', '%" + stamp + "%')->pluck('id') as $id) { App\\Services\\Forwarding\\Outbox::cancel($id); }"
        + " App\\Models\\ContactGroup::where('name', 'Σχολεία δοκιμής FR08')->get()->each->delete(); App\\Models\\Contact::where('name', 'like', '%Δοκιμής')->orWhere('name', 'Τμήμα Δοκιμών')->get()->each->delete();");
      await mode(page, '0');
    }
  });
});

// FR02: contacts and groups are optional: off (the default) nothing shows; on, an administrator keeps them on «Επαφές», one by one or
// from an address book of Thunderbird. Invented schools and addresses. Everything is taken out again and the setting put back.
const { test, expect } = require('@playwright/test');
const { login, evidence } = require('./helpers');

const LDIF = `dn: cn=a,mail=fr02-dim2@sch.example.test
objectclass: person
cn:: ${Buffer.from('2ο Δημοτικό Σχολείο Δοκιμής').toString('base64')}
mail: fr02-dim2@sch.example.test

dn: cn=b,mail=fr02-nip1@sch.example.test
objectclass: person
cn:: ${Buffer.from('1ο Νηπιαγωγείο Δοκιμής').toString('base64')}
mail: fr02-nip1@sch.example.test

dn: cn=l
objectclass: groupOfNames
cn:: ${Buffer.from('Όλα τα σχολεία').toString('base64')}
member: cn=a,mail=fr02-dim2@sch.example.test
member: cn=b,mail=fr02-nip1@sch.example.test
`;

async function mode(page, value) {
  await page.goto('/settings?section=contacts');
  await page.locator('#s-contactsMode').selectOption(value);
  await page.locator('#settings-save').click();
  await expect(page.locator('.toast', { hasText: /Αποθηκεύτηκαν|Καμία αλλαγή/ }).first()).toBeVisible();
}

async function removeAll(page) {
  for (const [tab, button] of [['groups', '.group-delete'], ['contacts', '.contact-delete']]) {
    await page.goto(`/contacts?tab=${tab}`);
    const rows = page.locator(button);
    await expect(page.locator(`#tab-${tab}`)).toHaveAttribute('aria-current', 'page');
    while (await rows.count()) {
      const left = (await rows.count()) - 1;
      page.once('dialog', (d) => d.accept());
      await rows.first().click();
      await expect(rows).toHaveCount(left);
    }
  }
}

test('contacts and groups: nothing while off; on, from Thunderbird and by hand (FR02)', async ({ page }) => {
  await login(page, 'admin');
  await mode(page, '0');
  expect((await page.goto('/contacts')).status()).toBe(404);
  await page.goto('/home/list');
  await expect(page.locator('a[href$="/contacts"]')).toHaveCount(0);

  await mode(page, 'contacts');
  await evidence(page, 'fr02-setting');
  try {
    await removeAll(page);
    await page.goto('/home/list');
    await expect(page.locator('a[href$="/contacts"]')).toHaveCount(1);
    await page.goto('/contacts');
    await expect(page.locator('#contacts-none')).toBeVisible();

    // Thunderbird's address book, with its list; shown before it is done
    await page.locator('#contacts-many').click();
    await page.locator('#contacts-many-file').setInputFiles({ name: 'book.ldif', mimeType: 'text/plain', buffer: Buffer.from(LDIF) });
    await expect(page.locator('#contacts-many-text')).toHaveValue(/fr02-dim2/);
    await page.locator('#contacts-many-kind').selectOption('school');
    await page.locator('#contacts-check').click();
    await expect(page.locator('#contacts-plan')).toContainText('Νέες επαφές: 2');
    await expect(page.locator('#contacts-plan')).toContainText('Όλα τα σχολεία');
    await evidence(page, 'fr02-import', { fullPage: true });
    await page.locator('#contacts-import').click();
    await expect(page.locator('#contacts-table tbody tr')).toHaveCount(2);

    // one by hand
    await page.locator('#contact-new').click();
    await page.locator('#contact-name').fill('Τμήμα Προσωπικού');
    await page.locator('#contact-kind').selectOption('department');
    await page.locator('#contact-save').click();
    await expect(page.locator('#contact-form')).toContainText('Γράψτε τουλάχιστον μία διεύθυνση e-mail');
    await page.locator('#contact-addresses').fill('fr02-tmima@sch.example.test');
    await page.locator('#contact-user').selectOption({ label: 'Συγγραφέας Δοκιμών' });
    await evidence(page, 'fr02-contact', { fullPage: true });
    await page.locator('#contact-save').click();
    await expect(page.locator('#contacts-table tbody tr')).toHaveCount(3);

    // a group: found without accents, counted while ticking
    await page.locator('#group-new').click();
    await page.locator('#group-name').fill('Δημοτικά');
    await page.locator('#group-find').fill('δημοτικο');
    await expect(page.locator('#group-members .form-check:visible')).toHaveCount(1);
    await page.locator('#group-members .form-check:visible input').check();
    await expect(page.locator('#group-count')).toHaveText('1');
    await evidence(page, 'fr02-group', { fullPage: true });
    await page.locator('#group-save').click();
    await expect(page.locator('#groups-table tbody tr')).toHaveCount(2);

    await page.locator('#tab-contacts').click();
    await page.locator('#contacts-search').fill('νηπιαγ');
    await expect(page.locator('#contacts-table tbody tr')).toHaveCount(1);
    await page.locator('#contacts-search').fill('');
    await expect(page.locator('#contacts-table tbody tr')).toHaveCount(3);
    await evidence(page, 'fr02-list', { fullPage: true });
    const download = page.waitForEvent('download');
    await page.locator('#contacts-export').click();
    await page.locator('#contacts-ldif').click();
    expect((await download).suggestedFilename()).toMatch(/^epafes-thunderbird-.*\.ldif$/);
  } finally {
    await removeAll(page);
    await mode(page, '0');
  }
});

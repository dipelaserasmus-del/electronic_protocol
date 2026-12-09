// R7i (owner, 2026-12-09): how long Εισερχόμενα wait for the mail server (to connect and for each reply) is chosen by
// an administrator in Ρυθμίσεις → Εισερχόμενα: 30, 60 or 120 seconds, 60 by default. It was IMAP_TIMEOUT in .env.
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, openInbox } = require('./helpers');

test('the mail server\'s waiting time: three choices in Ρυθμίσεις → Εισερχόμενα, the inbox loads with it (R7i)', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page, 'admin');
  await page.goto('/settings?section=inbox');
  const field = page.locator('[data-setting=imapTimeout]');
  await expect(field.locator('label[for=s-imapTimeout]')).toHaveText('Χρόνος αναμονής του διακομιστή email');
  await expect(field.locator('#s-imapTimeout option')).toHaveText(['30 δευτερόλεπτα', '60 δευτερόλεπτα (προεπιλογή)', '120 δευτερόλεπτα']);
  const before = await field.locator('#s-imapTimeout').inputValue();
  await field.scrollIntoViewIfNeeded();
  await evidence(page, 'r7i-setting', { clip: await field.boundingBox() });

  try {
    // 120 is stored (PHPUnit checks the client gets it); the inbox is not used with it here: a request left waiting
    // on the mock mail server for up to 2 minutes would still hold the mailbox when the next spec starts (seen in CI)
    await setSetting(page, 'imapTimeout', '120');
    await page.goto('/settings?section=inbox');
    await expect(page.locator('#s-imapTimeout')).toHaveValue('120');
    for (const seconds of ['30', '60']) {
      await setSetting(page, 'imapTimeout', seconds);
      await page.goto('/settings?section=inbox');
      await expect(page.locator('#s-imapTimeout')).toHaveValue(seconds);   // stored
      // the inbox still opens and changes page with it
      await openInbox(page);
      await expect(page.locator('[data-inbox-state]')).toHaveAttribute('data-inbox-state', 'ready');
      const first = page.locator('article.inbox-message').first();
      await expect(first).toBeVisible();
      const subject = await first.locator('h2, h3, .inbox-subject').first().innerText();
      await page.locator('[aria-label="Επόμενη σελίδα"]').first().click();
      await expect(page.locator('article.inbox-message').first()).toBeVisible();
      await expect(page.locator('article.inbox-message').first().locator('h2, h3, .inbox-subject').first()).not.toHaveText(subject);
    }
  } finally {
    await setSetting(page, 'imapTimeout', before || '60');
  }
});

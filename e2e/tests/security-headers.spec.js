// Z02: the page rule (Content-Security-Policy) blocks nothing the pages need: every main page opened as an
// administrator, and the browser reports no violation (a blocked script or style would show up here even when the
// page still looks right).
const { test, expect } = require('@playwright/test');
const { login } = require('./helpers');

const PAGES = ['/home/list', '/home', '/find', '/inbox', '/checks', '/history', '/settings', '/users', '/keep', '/settings?section=stamp',
  '/trash', '/logs', '/print', '/backups', '/about'];

test('no page breaks the page rule (Z02)', async ({ page }) => {
  const violations = [];
  page.on('console', (m) => { if (/Content.Security.Policy|Refused to (load|execute|apply|connect|frame)/i.test(m.text())) violations.push(`${page.url()}: ${m.text()}`); });
  page.on('pageerror', (e) => { if (/EvalError|Content Security Policy/i.test(String(e))) violations.push(`${page.url()}: ${e}`); });

  await login(page, 'admin');
  for (const path of PAGES) {
    const response = await page.goto(path);
    expect(response.status(), path).toBeLessThan(400);
    expect(response.headers()['content-security-policy'], path).toContain("default-src 'self'");
    await page.waitForLoadState('networkidle');
  }
  // a protocol (the form: Livewire and Alpine at work)
  await page.goto('/home/list');
  await page.locator('.protocol-row').first().click();
  await expect(page).toHaveURL(/\/home\/\d+/);
  await page.waitForLoadState('networkidle');

  expect(violations, violations.join('\n')).toEqual([]);

  // the check itself works: a script from another site is refused and reported
  await page.evaluate(() => { const s = document.createElement('script'); s.src = 'https://example.com/probe.js'; document.head.append(s); });
  await expect.poll(() => violations.length).toBeGreaterThan(0);
  expect(violations.join('\n')).toContain('example.com');
});

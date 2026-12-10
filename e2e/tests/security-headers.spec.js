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
  // Z29: by its number (a click on the row's middle hit the sender's link when the newest row had a long one: a tooltip,
  // no protocol opened)
  await page.locator('.protocol-row a.fw-bold').first().click();
  await expect(page).toHaveURL(/\/home\/\d+/);
  await page.waitForLoadState('networkidle');

  expect(violations, violations.join('\n')).toEqual([]);

  // the check itself works: a script from another site is refused and reported
  await page.evaluate(() => { const s = document.createElement('script'); s.src = 'https://example.com/probe.js'; document.head.append(s); });
  await expect.poll(() => violations.length).toBeGreaterThan(0);
  expect(violations.join('\n')).toContain('example.com');
});

// Z17d (second security review): nginx runs only index.php, never serves hidden files, and neither nginx nor PHP tells
// its version; Z35 (P3, P10): nothing under /tmp/, and the static files' headers
test('the server runs only the entry point and tells no versions (Z17d)', async ({ request }) => {
  for (const path of ['/x.php', '/index2.php', '/.env', '/.git/config', '/build/.source-hash', '/tmp/dummy', '/tmp/u1/1.html', '/manual/.manual-build']) {
    expect((await request.get(path)).status(), path).toBe(404);
  }
  // Z35 (P10, penetration test): the files nginx sends itself carry the headers PHP's responses get, once each
  for (const path of ['/robots.txt', '/favicon.ico']) {
    const file = await request.get(path);
    expect(file.status(), path).toBe(200);
    expect(file.headers()['x-content-type-options'], path).toBe('nosniff');
    expect(file.headers()['x-frame-options'], path).toBe('SAMEORIGIN');
    expect(file.headers()['referrer-policy'], path).toBe('same-origin');
  }
  const login = await request.get('/login');
  expect(login.status()).toBe(200);
  expect(login.headers()['server'] ?? '').not.toMatch(/\d/);
  expect(login.headers()['x-powered-by']).toBeUndefined();
  expect(login.headers()['x-content-type-options']).toBe('nosniff');   // not «nosniff, nosniff» (Z35)
  expect(login.headers()['x-frame-options']).toBe('SAMEORIGIN');
});

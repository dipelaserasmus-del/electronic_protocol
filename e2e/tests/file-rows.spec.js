// R1zd (owner, 2026-12-22): one line per file: type, size, 👁 at the left, ✎ ✕ at the right, always in the same place;
// only the name wraps. And no page of the app sets off the development N+1 warning (the browser of the tests closes its
// pop-up by itself, so it went unseen).
const { test, expect } = require('@playwright/test');
const { login, evidence, setSetting, fillProtocol, saveProtocol } = require('./helpers');

const NAMES = [
  'email_20261201_112131.eml',
  'ΑΝΑΚΟΙΝΩΣΗ ΠΙΝΑΚΩΝ ΔΟΚΙΜΗΣ_ΣΧΟΛΕΙΟ ΔΟΚΙΜΩΝ_2026-2027_signed.pdf',
  'ΑΙΤΗΣΗ ΔΟΚΙΜΗΣ ΓΙΑ ΤΟ ΕΤΟΣ-001.ΔΟΚ001-2026-2027.docx',
  'ΑΙΤΗΣΗ ΔΟΚΙΜΗΣ ΜΕ ΠΟΛΥ ΜΕΓΑΛΟ ΟΝΟΜΑ ΠΟΥ ΔΕΝ ΧΩΡΑΕΙ ΣΕ ΜΙΑ ΓΡΑΜΜΗ ΤΗΣ ΣΕΛΙΔΑΣ ΟΣΟ ΦΑΡΔΙΑ ΚΑΙ ΑΝ ΕΙΝΑΙ Η ΟΘΟΝΗ-001.ΔΟΚ003.docx',
  'ΑΡΧΕΙΟ_ΧΩΡΙΣ_ΚΕΝΑ_ΔΟΚΙΜΗ_ΔΟΚΙΜΗ_ΔΟΚΙΜΗ_ΔΟΚΙΜΗ_ΔΟΚΙΜΗ_ΔΟΚΙΜΗ_ΔΟΚΙΜΗ_ΔΟΚΙΜΗ_ΔΟΚΙΜΗ_ΔΟΚΙΜΗ.txt',
];

test('files: the controls stay in their place whatever the name (R1zd)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/home');
  await fillProtocol(page, { thema: `R1zd αρχεία ${Date.now()}`, fakelos: 'first' });
  await page.setInputFiles('#f-uploads', NAMES.map((name, i) => ({ name, mimeType: 'text/plain', buffer: Buffer.from('δοκιμή '.repeat(1 + i * 900)) })));
  await expect(page.locator('.upload-row')).toHaveCount(NAMES.length);
  const check = async (selector) => {
    for (const width of [1920, 1440, 1200, 1000, 800, 600, 390]) {
      await page.setViewportSize({ width, height: 900 });
      const rows = await page.locator(selector).evaluateAll((els) => els.map((row) => {
        const r = row.getBoundingClientRect();
        const at = (s) => { const b = row.querySelector(s)?.getBoundingClientRect(); return b && { x: Math.round(b.x - r.x), right: Math.round(r.right - b.right), y: b.y + b.height / 2 - r.y, top: b.y, bottom: b.bottom }; };
        const last = row.querySelector(':scope > button:last-child').getBoundingClientRect();
        return { overflow: row.scrollWidth > row.clientWidth + 1, badge: at('.file-badge'), name: at('.file-row-main'), pencil: at('[data-action=rename]'),
          last: { right: Math.round(r.right - last.right), top: last.top, bottom: last.bottom } };
      }));
      const same = (what, get) => expect(new Set(rows.map(get)).size, `${what} at ${width}: ${rows.map(get)}`).toBe(1);
      expect(rows.some((r) => r.overflow), `overflow at ${width}`).toBe(false);
      same('type', (r) => r.badge.x);
      same('name', (r) => r.name.x);
      same('✕', (r) => r.last.right);
      if (rows[0].pencil) same('✎', (r) => r.pencil.right);
      // on one line with the type (a phone too: there the name goes under both)
      for (const r of rows) expect(r.last.top < r.badge.bottom && r.last.bottom > r.badge.top, `✕ beside the type at ${width}`).toBe(true);
    }
    await page.setViewportSize({ width: 1440, height: 1000 });
  };
  await check('.upload-row');
  await evidence(page, 'r1zd-new-files', { fullPage: true });
  await saveProtocol(page);
  await page.reload();
  await expect(page.locator('.attachment-row')).toHaveCount(NAMES.length);
  await check('.attachment-row');
  const card = page.locator('.card', { has: page.locator('#attachments-title') });
  const clip = async () => { await card.scrollIntoViewIfNeeded(); return { clip: await card.boundingBox(), fullPage: false }; };
  await page.setViewportSize({ width: 1440, height: 1400 });
  await evidence(page, 'r1zd-files', await clip());
  await page.setViewportSize({ width: 390, height: 1800 });
  await evidence(page, 'r1zd-files-phone', await clip());
  // renaming keeps ✕ where it is
  await page.setViewportSize({ width: 1440, height: 1000 });
  const row = page.locator('.attachment-row').first();
  const x = async () => (await row.locator('button[title="Στον κάδο"]').boundingBox()).x;
  const before = await x();
  await row.locator('[data-action=rename]').click();
  await expect(row.locator('.rename-input')).toBeVisible();
  expect(await x()).toBe(before);
});

test('no page reads the same thing again and again: no N+1 warning (R1zd)', async ({ page }) => {
  await login(page, 'admin');
  await page.goto('/home/list');
  const protocols = await page.locator('.protocol-row a[href*="/home/"]').evaluateAll((as) => [...new Set(as.map((a) => new URL(a.href).pathname))].slice(0, 3));
  expect(protocols.length).toBeGreaterThan(0);
  const menu = await page.locator('.app-topbar a[href]').evaluateAll((as) => [...new Set(as.map((a) => a.href))]
    .filter((h) => h.startsWith(location.origin) && ! /logout|\/manual/.test(h)).map((h) => h.slice(location.origin.length)));
  const warned = [];
  // «Έλεγχοι καταχώρισης» on and off: off, an administrator may change the number, so the form checks it too
  const before = await setSetting(page, 'protocolValidate', 1);
  try {
    for (const checks of [1, 0]) {
      await setSetting(page, 'protocolValidate', checks);
      for (const path of [...new Set([...protocols, ...menu, '/home', '/find', '/print', '/checks', '/history', '/settings'])]) {
        const response = await page.request.get(path);
        expect(response.status(), path).toBeLessThan(400);
        if (! /html/.test(response.headers()['content-type'] || '')) continue;
        const found = (await response.text()).match(/Found the following N\+1[^<]*/);
        if (found) warned.push(`${path} (${checks}): ${found[0]}`);
      }
    }
  } finally {
    await setSetting(page, 'protocolValidate', before);
  }
  expect(warned).toEqual([]);
});

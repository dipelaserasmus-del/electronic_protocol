// Browser (end-to-end) tests against the running dev stack.
//   ./dev.sh e2e                       run all
//   ./dev.sh e2e --grep @smoke         only the smoke tests
//   EVIDENCE=B04 ./dev.sh e2e          also save screenshots to docs/reports/img/B04/
const { defineConfig } = require('@playwright/test');

// The app's time zone (APP_TIMEZONE, Europe/Athens) for the tests' own dates too (new Date() in a spec), not only the
// browser's (timezoneId below); the test workers inherit it
process.env.TZ = 'Europe/Athens';

module.exports = defineConfig({
  testDir: './tests',
  timeout: 60_000,
  retries: process.env.CI ? 1 : 0,
  workers: 1,                          // tests share one demo database
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: process.env.APP_URL || 'http://localhost:8080',
    viewport: { width: 1440, height: 900 },
    locale: 'el-GR',
    // the app's time zone (APP_TIMEZONE, Europe/Athens), as the users' browsers: otherwise between 00:00 and 02:00/03:00
    // Greek time the browser (UTC in CI and the Playwright container) and the app disagree on today's date
    timezoneId: 'Europe/Athens',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  // R5zb (owner, 2026-12-08): the office's computers use Firefox. Chromium runs every test; Firefox the ones tagged
  // @firefox (layouts that browsers may draw differently: sticky panes, scrolling inside them)
  projects: [
    {
      name: 'chromium',
      use: {
        browserName: 'chromium',
        // Claude Code cloud sandbox: use the preinstalled Chromium
        launchOptions: process.env.PW_CHROMIUM ? { executablePath: process.env.PW_CHROMIUM } : {},
      },
    },
    // not in the Claude Code cloud sandbox, which has a Chromium only (PW_CHROMIUM)
    ...(process.env.PW_CHROMIUM ? [] : [{ name: 'firefox', use: { browserName: 'firefox' }, grep: /@firefox/ }]),
  ],
});

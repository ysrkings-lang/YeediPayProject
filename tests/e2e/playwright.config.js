// Playwright config for the YEEDIPAY customer payment pages.
// Runs against the LOCAL test server only (see helpers.js guard). Never use against production.
const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  testDir: '.',
  testMatch: /.*\.spec\.js/,
  timeout: 60000,
  expect: { timeout: 15000 },
  workers: 1, // one customer account: pending amounts must stay unique
  fullyParallel: false,
  reporter: [['list'], ['html', { outputFolder: 'test-results/html-report', open: 'never' }], ['json', { outputFile: 'test-results/results.json' }]],
  outputDir: 'test-results/artifacts',
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://localhost:8080',
    acceptDownloads: true,
    trace: 'retain-on-failure',
    // Set E2E_SLOWMO=800 (ms per action) to watch a headed run.
    launchOptions: { slowMo: Number(process.env.E2E_SLOWMO || 0) },
  },
  projects: [
    { name: 'desktop', use: { browserName: 'chromium', viewport: { width: 1280, height: 800 } } },
    { name: 'mobile', use: { browserName: 'chromium', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } },
  ],
});

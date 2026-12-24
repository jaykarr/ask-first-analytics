import { defineConfig } from 'playwright/test';

export default defineConfig({
  testDir: './tests',
  testMatch: '**/*.spec.mjs',
  // Harness tests are independent. Suites that share one WordPress site run serially.
  workers: Number(process.env.AFA_TEST_WORKERS || 3),
  timeout: 45000,
  use: {
    browserName: 'chromium',
    headless: true,
    // Set this when the installed Chromium does not match the pinned Playwright version.
    launchOptions: process.env.AFA_CHROMIUM_PATH ? { executablePath: process.env.AFA_CHROMIUM_PATH } : {},
  },
  outputDir: 'test-results',
});

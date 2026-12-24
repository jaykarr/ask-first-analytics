import { defineConfig } from 'playwright/test';

export default defineConfig({
  testDir: './tests',
  testMatch: '**/*.spec.mjs',
  fullyParallel: false,
  workers: 1,
  timeout: 45000,
  use: { browserName: 'chromium', headless: true },
  outputDir: 'test-results',
});

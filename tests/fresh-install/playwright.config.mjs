import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: '.',
  testMatch: 'journey.spec.mjs',
  timeout: 600_000,
  retries: 0,
  workers: 1,
  reporter: [['list'], ['html', { outputFolder: 'test-results/fresh-report', open: 'never' }]],
  outputDir: 'test-results/fresh-browser',
  use: {
    baseURL: 'http://127.0.0.1:8000',
    browserName: 'chromium',
    headless: true,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
});

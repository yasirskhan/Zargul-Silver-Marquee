import { defineConfig } from '@playwright/test';
import { fileURLToPath } from 'node:url';

const output = name => fileURLToPath(new URL('../../test-results/' + name, import.meta.url));

export default defineConfig({
  testDir: '.',
  testMatch: 'journey.spec.mjs',
  timeout: 600_000,
  retries: 0,
  expect: { timeout: 20_000 },
  workers: 1,
  reporter: [['list'], ['html', { outputFolder: output('fresh-report'), open: 'never' }]],
  outputDir: output('fresh-browser'),
  use: {
    baseURL: 'http://127.0.0.1:8000',
    browserName: 'chromium',
    headless: true,
    actionTimeout: 30_000,
    navigationTimeout: 30_000,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
});

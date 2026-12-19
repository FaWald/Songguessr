import { defineConfig } from '@playwright/test';

const baseURL = new URL(process.env.SONGGUESSR_E2E_URL || 'http://127.0.0.1:8080/');
if (!/^https?:$/.test(baseURL.protocol) || baseURL.username || baseURL.password || baseURL.search || baseURL.hash) {
  throw new Error('SONGGUESSR_E2E_URL must be an HTTP(S) deployment base URL');
}
baseURL.pathname = `${baseURL.pathname.replace(/\/+$/, '')}/`;
const executablePath = process.env.SONGGUESSR_E2E_BROWSER_PATH || undefined;

export default defineConfig({
  testDir: './tests/e2e',
  workers: 1,
  timeout: 90_000,
  expect: { timeout: 7_000 },
  use: {
    baseURL: baseURL.href,
    browserName: 'chromium',
    channel: process.env.SONGGUESSR_E2E_BROWSER_CHANNEL || undefined,
    launchOptions: executablePath ? { executablePath } : undefined,
    trace: 'retain-on-failure',
  },
});

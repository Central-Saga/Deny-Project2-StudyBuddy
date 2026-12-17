import { defineConfig, devices } from '@playwright/test';

const E2E_PORT = 3108;
const MOCK_API_PORT = 3208;
const BASE_URL = `http://127.0.0.1:${E2E_PORT}`;

export default defineConfig({
  testDir: './e2e',
  fullyParallel: true,
  forbidOnly: Boolean(process.env.CI),
  retries: process.env.CI ? 2 : 0,
  workers: process.env.CI ? 1 : undefined,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: BASE_URL,
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
  webServer: [
    {
      command: 'node e2e/mock-api-server.mjs',
      url: `http://127.0.0.1:${MOCK_API_PORT}/api/v1/health`,
      reuseExistingServer: !process.env.CI,
      timeout: 30_000,
    },
    {
      command: `npm run start -- --hostname 127.0.0.1 --port ${E2E_PORT}`,
      url: BASE_URL,
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
      env: {
        ...process.env,
        INTERNAL_API_URL: `http://127.0.0.1:${MOCK_API_PORT}/api/v1`,
        BACKEND_INTERNAL_URL: `http://127.0.0.1:${MOCK_API_PORT}`,
      },
    },
  ],
});

// Playwright config — pruebas y capturas del plano 3D Vía Valentia (F149).
// La base por defecto apunta a la API local (producción en el servidor).
const { defineConfig, devices } = require('@playwright/test');

const BASE_URL = process.env.F149_BASE_URL || 'http://127.0.0.1:8080';

module.exports = defineConfig({
  testDir: '.',
  testMatch: /.*\.spec\.js$/,
  timeout: 90_000,
  expect: { timeout: 15_000 },
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  outputDir: process.env.F149_ARTIFACTS || '/tmp/f149-artifacts',
  use: {
    baseURL: BASE_URL,
    viewport: { width: 1440, height: 900 },
    ignoreHTTPSErrors: true,
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
    launchOptions: {
      // WebGL por software en servidor sin GPU.
      args: [
        '--use-gl=angle',
        '--use-angle=swiftshader',
        '--enable-unsafe-swiftshader',
        '--disable-dev-shm-usage',
        '--no-sandbox',
      ],
    },
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});

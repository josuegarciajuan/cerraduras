// smoke.spec.js — F149 fase 0.
// Comprueba que Chromium arranca, que la API responde y que una captura de
// /dashboard no sale en blanco. Es la base de todas las verificaciones visuales.
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { isBlank } = require('./lib/img.js');

const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

test('smoke: /dashboard renderiza y la captura no está en blanco', async ({ page }) => {
  fs.mkdirSync(SHOTS, { recursive: true });

  const health = await page.request.get('/api/v1/health');
  expect(health.ok(), 'GET /api/v1/health debe responder 200').toBeTruthy();

  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));

  const resp = await page.goto('/dashboard', { waitUntil: 'domcontentloaded' });
  expect(resp && resp.status(), 'GET /dashboard debe responder 200').toBe(200);

  await page.waitForTimeout(2500);

  const file = path.join(SHOTS, 'smoke-dashboard.png');
  await page.screenshot({ path: file });
  const stats = isBlank(file);
  // eslint-disable-next-line no-console
  console.log('[f149] captura', JSON.stringify(stats));
  expect(fs.statSync(file).size).toBeGreaterThan(10_000);
  expect(stats.blank, 'la captura no debe estar en blanco').toBe(false);
  expect(errors, 'sin errores JS en /dashboard').toEqual([]);
});

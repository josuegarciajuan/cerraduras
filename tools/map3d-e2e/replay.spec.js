// replay.spec.js — F178: modo «Reproducir» del plano.
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

let context;
let page;

test.describe.configure({ mode: 'serial' });

test.beforeAll(async ({ browser }) => {
  fs.mkdirSync(SHOTS, { recursive: true });
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  page = await context.newPage();
  await page.goto(`${WEB}/viavalentia?floor=3`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
});

test.afterAll(async () => { if (context) await context.close(); });

test('el botón Reproducir abre el diálogo con hora y velocidad', async () => {
  await page.click('#vv-replay-toggle');
  await expect(page.locator('.vv-replay-setup__panel')).toBeVisible();
  await expect(page.locator('.vv-replay-setup__panel input[type="datetime-local"]')).toBeVisible();
  await expect(page.locator('.vv-replay-speed[data-speed="100"]')).toBeVisible();
  await expect(page.locator('[data-quick="3600000"]')).toBeVisible();
});

test('reproducir muestra la barra de cine con reloj, línea y contadores', async () => {
  await page.click('[data-quick="3600000"]');
  await page.click('.vv-replay-speed[data-speed="100"]');
  await page.click('[data-play]');
  await expect(page.locator('.vv-replay-bar')).toBeVisible({ timeout: 30000 });
  await expect(page.locator('.vv-replay-bar__clock')).toContainText(/\d{2}:\d{2}:\d{2}/);
  await expect(page.locator('.vv-replay-bar__counters')).toContainText(/entradas/);
  await expect(page.locator('.vv-app')).toHaveAttribute('data-replay', 'true');
  // La velocidad elegida se refleja (x100).
  await expect(page.locator('.vv-replay-bar__speedlabel')).toHaveText('x100');
  const density = await page.locator('.vv-replay-bar__density i').count();
  expect(density).toBeGreaterThan(0);
  await page.screenshot({ path: path.join(SHOTS, 'replay-bar.png') });
});

test('la línea de tiempo permite saltar y pausar', async () => {
  await page.locator('[data-seek]').fill('500');
  await page.waitForTimeout(400);
  const state = await page.evaluate(() => {
    const r = window.__vv.replay();
    return { playing: r.engine.playing(), index: r.engine.position().index };
  });
  expect(state.playing).toBe(false);
  expect(state.index).toBeGreaterThanOrEqual(0);
});

test('salir vuelve al directo y muestra el resumen', async () => {
  await page.click('[data-exit]');
  await expect(page.locator('.vv-app')).toHaveAttribute('data-replay', 'false');
  await expect(page.locator('.vv-replay-bar')).toHaveCount(0);
  await expect(page.locator('.vv-replay-summary__panel')).toBeVisible();
  await expect(page.locator('.vv-replay-summary__panel')).toContainText(/entradas/);
  await page.click('[data-summary-close]');
  await expect(page.locator('.vv-replay-summary__panel')).toHaveCount(0);
});

test('el directo se recupera tras salir', async () => {
  await expect.poll(async () => page.evaluate(() => window.__vv.transport()), { timeout: 15000 })
    .toMatch(/sse|poll/);
});

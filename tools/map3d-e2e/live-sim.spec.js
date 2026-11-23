// live-sim.spec.js — F149 fase 7.
// End-to-end real: una sala sintética con pack recorre puerta → presencia → luz
// → salida y el plano lo refleja por SSE en menos de 2 s por paso.
const { test, expect } = require('@playwright/test');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const API_DIR = path.resolve(__dirname, '../../api');
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

const CODE = 'T149-SIM';

function sim(...args) {
  const out = execFileSync('php', ['bin/f149-sim.php', ...args], { cwd: API_DIR, encoding: 'utf8' });
  return JSON.parse(out.trim().split('\n').pop());
}

async function waitVisual(page, predicate, timeout = 6000) {
  const start = Date.now();
  let last = null;
  while (Date.now() - start < timeout) {
    last = await page.evaluate((code) => window.__vv && window.__vv.visual(code), CODE);
    if (last && predicate(last)) return { visual: last, ms: Date.now() - start };
    await page.waitForTimeout(200);
  }
  return { visual: last, ms: -1 };
}

test.describe.configure({ mode: 'serial' });

let context;
let page;

test.beforeAll(async ({ browser }) => {
  const setup = sim('setup');
  expect(setup.ok).toBe(true);
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1280, height: 800 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  page = await context.newPage();
  await page.goto(`${WEB}/viavalentia?floor=2&layout=${setup.layout}`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await page.waitForFunction((code) => window.__vv.visual(code) !== null, CODE, { timeout: 15000 });
});

test.afterAll(async () => {
  try { sim('teardown'); } catch (e) { /* ignore */ }
  if (context) await context.close();
});

test('la sala sintética aparece con dispositivos y sin datos de movimiento', async () => {
  const v = await page.evaluate((code) => window.__vv.visual(code), CODE);
  expect(v.noDevices).toBe(false);
  expect(v.light.installed).toBe(true);
});

test('abrir la puerta gira la hoja en el plano', async () => {
  sim('step', 'door_open');
  const { visual, ms } = await waitVisual(page, (v) => v.door.open === true);
  expect(visual.door.open, 'la puerta debe reflejarse abierta').toBe(true);
  expect(ms).toBeGreaterThanOrEqual(0);
  expect(ms).toBeLessThan(2500);
  await page.screenshot({ path: path.join(SHOTS, 'sim-door-open.png') });
});

test('la presencia mueve al monigote dentro', async () => {
  sim('step', 'presence');
  const { visual, ms } = await waitVisual(page, (v) => ['INSIDE', 'CROSSING', 'AT_QR'].includes(v.monigote.pos));
  expect(['INSIDE', 'CROSSING', 'AT_QR']).toContain(visual.monigote.pos);
  expect(ms).toBeGreaterThanOrEqual(0);
});

test('encender la luz enciende el abanico', async () => {
  sim('step', 'light_on');
  const { visual } = await waitVisual(page, (v) => v.light.on === true);
  expect(visual.light.on).toBe(true);
  expect(visual.badges.light).toBe('ON');
  await page.screenshot({ path: path.join(SHOTS, 'sim-light-on.png') });
});

test('cerrar y ausencia: la sala vuelve a vacío', async () => {
  sim('step', 'door_close');
  sim('step', 'absent');
  const { visual } = await waitVisual(page, (v) => v.door.open === false && v.monigote.pos === 'OUTSIDE');
  expect(visual.door.open).toBe(false);
  expect(visual.monigote.pos).toBe('OUTSIDE');
});

test('los sensores obsoletos se marcan como sin datos', async () => {
  sim('step', 'door_close');
  sim('step', 'absent');
  await page.waitForTimeout(800);
  sim('step', 'stale');
  const { visual } = await waitVisual(page, (v) => v.flags.stale === true, 9000);
  expect(visual.flags.stale).toBe(true);
  expect(visual.stateName).toBe('SENSORES_DESCONECTADOS');
});

test('la verificación de salida muestra cuenta atrás', async () => {
  sim('step', 'verify_exit');
  const { visual } = await waitVisual(page, (v) => v.ring.kind === 'countdown' || Boolean(v.countdown));
  expect(visual.ring.kind === 'countdown' || visual.countdown !== null).toBe(true);
});

test('una anomalía se marca en la sala', async () => {
  sim('step', 'anomaly');
  const { visual } = await waitVisual(page, (v) => v.flags.anomaly === true);
  expect(visual.flags.anomaly).toBe(true);
});

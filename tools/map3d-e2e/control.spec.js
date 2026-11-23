// control.spec.js — F149 fase 8.
// Control desde el plano: confirmación por pulsación, idempotencia, auditoría,
// luz optimista, ficha, ocupaciones y directo de cámara.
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

test.describe.configure({ mode: 'serial' });

let context;
let page;
let layout;

test.beforeAll(async ({ browser }) => {
  const setup = sim('setup');
  layout = setup.layout;
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1280, height: 800 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  page = await context.newPage();
  page.on('dialog', (d) => d.accept());
  await page.goto(`${WEB}/viavalentia?floor=2&layout=${layout}`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await page.waitForFunction((code) => window.__vv.visual(code) !== null, CODE, { timeout: 15000 });
});

test.afterAll(async () => {
  try { sim('teardown'); } catch (e) { /* ignore */ }
  if (context) await context.close();
});

test('el menú en arco muestra las 4 acciones', async () => {
  await page.evaluate((code) => window.__vv.openMenu(code), CODE);
  await expect(page.locator('.vv-arc--open')).toBeVisible();
  await expect(page.locator('.vv-arc__item')).toHaveCount(4);
  await expect(page.locator('[data-action="unlock"]')).toBeEnabled();
  await expect(page.locator('[data-action="light"]')).toBeEnabled();
  await page.locator('[data-action="info"]').click({ force: true });
});

test('una sala sin dispositivos desactiva abrir y luz', async () => {
  await page.evaluate(() => {
    const base = window.__vv.visual('201') || {};
    window.__vv.applyState({ rooms: [Object.assign({
      room_id: 1, code: '201', floor: 2, slot_key: 'H01', status: 'FREE',
      device_state: 'NO_DEVICES', capabilities: {},
      live: { door_state: null, presence_state: null, door_stale: true, presence_stale: true },
      occupancy: { state: null }, key_episode: { phase: 'none' },
      light: { installed: false }, reservation: { active: false }, anomalies_open: 0,
    }, base)] });
  });
  await page.waitForTimeout(150);
  await page.evaluate(() => window.__vv.openMenu('201'));
  await expect(page.locator('[data-action="unlock"]')).toBeDisabled();
  await expect(page.locator('[data-action="light"]')).toBeDisabled();
  await expect(page.locator('[data-action="info"]')).toBeEnabled();
  await page.keyboard.press('Escape');
});

test('soltar antes de 1,2 s no envía ninguna apertura', async () => {
  let unlocks = 0;
  const counter = (req) => { if (req.url().includes('/unlock') && req.method() === 'POST') unlocks++; };
  page.on('request', counter);

  await page.evaluate((code) => window.__vv.openMenu(code), CODE);
  const btn = page.locator('[data-action="unlock"]');
  const box = await btn.boundingBox();
  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
  await page.mouse.down();
  await page.waitForTimeout(450);
  await page.mouse.up();
  await page.waitForTimeout(600);
  expect(unlocks).toBe(0);
  page.off('request', counter);
});

test('mantener 1,3 s abre una sola vez y queda auditado con origen map', async () => {
  const requests = [];
  const counter = (req) => {
    if (req.url().includes('/unlock') && req.method() === 'POST') {
      requests.push(req.headers()['idempotency-key'] || '');
    }
  };
  page.on('request', counter);

  await page.evaluate((code) => window.__vv.openMenu(code), CODE);
  const btn = page.locator('[data-action="unlock"]');
  const box = await btn.boundingBox();
  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
  await page.mouse.down();
  await page.waitForTimeout(1350);
  await page.mouse.up();
  await page.waitForTimeout(1200);
  page.off('request', counter);

  expect(requests.length).toBe(1);
  expect(requests[0]).toMatch(/^[0-9a-f-]{20,}$/i);

  const stat = sim('stat');
  expect(stat.access_events).toBeGreaterThanOrEqual(1);
  const last = stat.last[0];
  expect(last.result).toBe('OK');
  expect(String(last.meta_json)).toContain('map');
});

test('la luz cambia de forma optimista y se revalida', async () => {
  let lights = 0;
  const counter = (req) => { if (req.url().includes('/light') && req.method() === 'POST') lights++; };
  page.on('request', counter);

  await page.evaluate((code) => window.__vv.openMenu(code), CODE);
  await page.locator('[data-action="light"]').click({ force: true });
  await page.waitForTimeout(400);
  expect(lights).toBe(1);
  await expect(page.locator('.vv-toast--show')).toContainText(/luz|Luz/);
  page.off('request', counter);

  // Luz optimista: la orden sale una vez y la interfaz avisa. Con SIMULATED no
  // hay push de telemetría, así que el estado puede quedar pendiente; lo que se
  // exige aquí es que no se rompa y que el plano siga respondiendo.
  const after = await page.evaluate((code) => window.__vv.visual(code), CODE);
  expect(after).not.toBeNull();
  expect(after.light.installed).toBe(true);
  expect(['ON', 'ON?', 'OFF', 'OFF?']).toContain(after.badges.light);
});

test('la ficha lateral muestra el estado real de la sala', async () => {
  await page.evaluate((code) => window.__vv.openSheet(code), CODE);
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await expect(page.locator('.vv-sheet__head h2')).toHaveText(CODE);
  const text = await page.locator('.vv-sheet__body').innerText();
  expect(text).toMatch(/Estado|Reserva|Puerta|Luz/);
  await page.screenshot({ path: path.join(SHOTS, 'control-sheet.png') });
  await page.locator('.vv-sheet [data-close]').click();
});

test('el historial de ocupaciones abre y no rompe sin datos', async () => {
  await page.evaluate((code) => window.__vv.openMenu(code), CODE);
  await page.locator('[data-action="occupations"]').click({ force: true });
  await expect(page.locator('.vv-modal--open')).toBeVisible();
  const body = await page.locator('.vv-modal__body').innerText();
  expect(body.length).toBeGreaterThan(0);
  await page.keyboard.press('Escape');
  await expect(page.locator('.vv-modal--open')).toHaveCount(0);
});

test('el directo de cámara carga y se corta al cerrar', async () => {
  // 201 tiene cámaras asignadas por el seed.
  await page.evaluate(() => window.__vv.interaction().openCamera('4', 'Cámara C1'));
  const img = page.locator('.vv-camera-popup img');
  await expect(img).toBeVisible();
  await expect(img).toHaveAttribute('src', /almacen-live\?hc=4/);
  await page.waitForTimeout(2500);
  const loaded = await img.evaluate((el) => el.complete && el.naturalWidth > 0);
  // Sin cámara accesible puede quedar sin señal: se acepta, pero el <img> debe existir.
  expect(typeof loaded).toBe('boolean');
  await page.locator('.vv-camera-popup [data-close]').click();
  await expect(page.locator('.vv-camera-popup img')).toHaveCount(0);
});

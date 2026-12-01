// room-effects.spec.js — F178: efectos de habitación.
// Comprueba, sobre el plano real, que los datos nuevos se representan:
// luz interior, aristas de presencia, figura dentro, reloj de arena, QR
// flotante, nube de sensores, triángulo de anomalía (F196), avisos y denegado.
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

const now = Date.now();
const iso = (ms) => new Date(ms).toISOString().replace(/\.\d{3}Z$/, 'Z');

function view(over) {
  return Object.assign({
    room_id: 1, code: '201', floor: 2, slot_key: 'H01', status: 'OCCUPIED',
    device_state: 'OK', slot_kind: 'OPERATIVE',
    capabilities: { lock: true, light: true, door: true, presence: true, camera: false },
    live: {
      door_state: 'CLOSED', presence_state: 'PRESENT', door_stale: false, presence_stale: false,
      occupancy_state: 'OCCUPIED',
    },
    occupancy: { state: 'OCCUPIED' },
    key_episode: { phase: 'inside', credential_type: 'NFC' },
    light: { installed: true, state: 'ON', confirmed: true, pending_confirmation: false },
    qr: { status: 'NONE', valid_until: null },
    stay: null, reservation: { active: false },
    anomalies_open: 0, anomalies: [], devices: [], device_health: { down: 0, battery_low: 0, unknown: 0 },
    last_access: null, last_denied: null, exit_deadline: null, cameras: [],
  }, over || {});
}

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
  await page.goto(`${WEB}/viavalentia?floor=2`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
});

test.afterAll(async () => { if (context) await context.close(); });

test('una tarjeta por habitación con el número y su guía', async () => {
  const info = await page.evaluate(() => ({
    cards: document.querySelectorAll('.vv-room-card').length,
    labels: document.querySelectorAll('.vv-label--room').length,
    stems: document.querySelectorAll('.vv-label__stem').length,
  }));
  expect(info.cards).toBeGreaterThanOrEqual(20);
  expect(info.labels).toBeGreaterThanOrEqual(20);
  expect(info.stems).toBeGreaterThanOrEqual(20);
});

test('ocupada + luz: figura dentro, ráfaga de aristas y habitación iluminada', async () => {
  // F195: la ocupación estable no parpadea; el destello sale de la transición
  // desde una comprobación de salida.
  await page.evaluate((v) => window.__vv.applyState({ rooms: [v] }), view({
    occupancy: { state: 'EXIT_VERIFY', deadline_at: iso(now + 8000) },
  }));
  await page.waitForTimeout(120);
  await page.evaluate((v) => window.__vv.applyState({ rooms: [v] }), view({}));
  await page.waitForTimeout(400);
  const out = await page.evaluate(() => {
    const vis = window.__vv.visual('201');
    let edges = null;
    window.__vv.scene.traverse((o) => { if (o.name === 'room-presence-201') edges = o.visible; });
    return { figure: vis.figure.kind, presence: vis.presence.kind, light: vis.light.on, edges };
  });
  expect(out.figure).toBe('INSIDE');
  expect(out.presence).toBe('LATCHED');
  expect(out.light).toBe(true);
  expect(out.edges).toBe(true);
});

test('ocupación incierta antigua no parpadea (F195)', async () => {
  await page.evaluate((v) => window.__vv.applyState({ rooms: [v] }), view({
    status: 'FREE',
    occupancy: { state: 'OCCUPANCY_UNCERTAIN', deadline_at: null },
    live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: true, presence_stale: true },
    light: { installed: true, state: 'OFF', confirmed: true },
  }));
  const read = () => page.evaluate(() => {
    const vis = window.__vv.visual('201');
    let edges = false;
    window.__vv.scene.traverse((o) => { if (o.name === 'room-presence-201') edges = o.visible; });
    return { presence: vis.presence.kind, edges };
  });
  // F196.1: la ráfaga se anima hasta apagarse. En headless la escena puede ir a
  // ~1 fps, así que se sondea en vez de esperar un tiempo fijo.
  await expect.poll(async () => (await read()).edges, { timeout: 20_000, intervals: [500] }).toBe(false);
  expect((await read()).presence).toBe('NONE');
});

test('reloj de arena con el tiempo restante y etiqueta', async () => {
  await page.evaluate((v) => window.__vv.applyState({ rooms: [v] }), view({
    stay: {
      id: 1, status: 'OCCUPIED', guest_inside: true, kind: 'RENTAL_QR',
      entry_credential: 'RESERVATION_QR', ends_at: iso(now + 45 * 60 * 1000),
    },
    reservation: { active: true, status: 'OCCUPIED' },
  }));
  await page.waitForTimeout(300);
  const text = await page.locator('[data-vv-hourglass="201"]').innerText();
  expect(text).toMatch(/\d+ min/);
});

test('QR sin usar → tarjeta flotante delante de la puerta', async () => {
  await page.evaluate((v) => window.__vv.applyState({ rooms: [v] }), view({
    status: 'FREE', occupancy: { state: 'VACANT_CONFIRMED' }, light: { installed: true, state: 'OFF', confirmed: true },
    qr: { status: 'SCANNABLE', valid_until: iso(now + 3600 * 1000) }, stay: null, reservation: { active: true, status: 'RESERVED' },
  }));
  await page.waitForTimeout(300);
  const qr = await page.evaluate(() => {
    let visible = null;
    window.__vv.scene.traverse((o) => { if (o.name === 'qrtoken-201') visible = o.visible; });
    return { token: window.__vv.visual('201').qrToken, visible };
  });
  expect(qr.token).toBe(true);
  expect(qr.visible).toBe(true);
});

test('sensores caídos y batería: nube con su lista', async () => {
  await page.evaluate((v) => window.__vv.applyState({ rooms: [v] }), view({
    devices: [
      { id: 1, kind: 'PRESENCE', label: 'Radar', online: false, last_seen_at: iso(now - 3600 * 1000), reason: 'no_signal' },
      { id: 2, kind: 'LOCK', label: 'Cerradura', online: true, battery_pct: 8 },
    ],
    device_health: { down: 1, battery_low: 1, unknown: 0 },
  }));
  await page.waitForTimeout(300);
  const badge = page.locator('.vv-health-badge:not([hidden])').first();
  await expect(badge).toBeVisible();
  await badge.click();
  await expect(page.locator('.vv-modal--open')).toBeVisible();
  const text = await page.locator('.vv-modal__body').innerText();
  expect(text).toMatch(/Radar/);
  expect(text).toMatch(/8 %/);
  await page.keyboard.press('Escape');
});

test('anomalía: triángulo amarillo sobre la etiqueta', async () => {
  await page.evaluate((v) => window.__vv.applyState({ rooms: [v] }), view({
    anomalies_open: 1, anomalies: [{ type: 'A7', severity: 'HIGH', detected_at: iso(now - 60000) }],
  }));
  await page.waitForTimeout(300);
  const badge = page.locator('.vv-anomaly-badge--on').first();
  await expect(badge).toBeVisible();
  // El icono es un triángulo amarillo con «!» negro.
  await expect(badge.locator('svg path')).toHaveAttribute('fill', 'currentColor');
  await expect(badge.locator('svg circle')).toHaveAttribute('fill', '#111');
  const color = await badge.evaluate((el) => getComputedStyle(el).color);
  expect(color).toMatch(/242,\s*176,\s*30|#f2b01e/i);
  // Va justo encima del rótulo con el nombre de la habitación.
  const above = await page.evaluate(() => {
    const el = document.querySelector('.vv-anomaly-badge--on');
    const label = el && el.nextElementSibling;
    return Boolean(label && label.classList.contains('vv-label--room'));
  });
  expect(above).toBe(true);
  // Ya no queda baliza 3D en la escena.
  const beacon = await page.evaluate(() => {
    let found = false;
    window.__vv.scene.traverse((o) => { if (o.name === 'room-beacon-201') found = true; });
    return found;
  });
  expect(beacon).toBe(false);
});

test('acceso denegado: aviso flotante y destello', async () => {
  // La vista anterior (del test de anomalía) no tenía `last_denied`: al llegar
  // uno nuevo se genera el aviso y el destello.
  await page.evaluate((v) => window.__vv.applyState({ rooms: [v] }), view({
    last_denied: { occurred_at: iso(now), reason: 'qr_revoked', credential: 'QR' },
  }));
  await page.waitForTimeout(250);
  const toasts = await page.locator('.vv-room-toast').allInnerTexts();
  expect(toasts.join(' ')).toMatch(/denegado/i);
  await page.screenshot({ path: path.join(SHOTS, 'room-effects.png') });
});

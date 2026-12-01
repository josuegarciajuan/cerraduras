// live-fixtures.spec.js — F149 fase 7.
// 12 escenarios guionizados aplicados al plano: el estado visual de cada sala
// debe coincidir con lo que decide el croquis del dashboard.
const { test, expect } = require('@playwright/test');
const path = require('node:path');
const fs = require('node:fs');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

function view(over) {
  return Object.assign({
    room_id: 1, code: '201', floor: 2, slot_key: 'H01', status: 'FREE',
    device_state: 'OK',
    capabilities: { lock: true, light: true, door: true, presence: true, camera: true },
    live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false },
    occupancy: { state: 'VACANT_CONFIRMED', deadline_at: null },
    key_episode: { phase: 'none' },
    light: { installed: true, state: 'OFF', confirmed: true, pending_confirmation: false },
    qr: { status: 'NONE' },
    stay: null, reservation: { active: false }, anomalies_open: 0,
    exit_deadline: null, last_access: null,
  }, over || {});
}

const scenarios = [
  ['libre', view({}), { pos: 'OUTSIDE', stateName: 'ESPERANDO', doorOpen: false, lightOn: false, ring: 'none', figure: 'NONE', presence: 'NONE' }],
  ['qr-ok', view({ key_episode: { phase: 'pending', occurred_at: new Date().toISOString() } }), { pos: 'AT_QR', stateName: 'QR_OK', latch: true, figure: 'AT_DOOR' }],
  ['puerta-abierta', view({ occupancy: { state: 'DOOR_OPEN' }, live: { door_state: 'OPEN', presence_state: 'PRESENT', door_stale: false, presence_stale: false } }), { doorOpen: true, stateName: 'HUESPED_EN_PUERTA', figure: 'THRESHOLD' }],
  ['dentro', view({ occupancy: { state: 'OCCUPIED' }, stay: { guest_inside: true } }), { pos: 'INSIDE', stateName: 'OCUPADA', ring: 'none', figure: 'INSIDE', presence: 'LATCHED' }],
  ['entrada-verificando', view({ occupancy: { state: 'ENTRY_VERIFY' }, live: { door_state: 'CLOSED', presence_state: 'PRESENT', door_stale: false, presence_stale: false } }), { pos: 'WAITING', figure: 'INSIDE' }],
  ['salida-verificando', view({ occupancy: { state: 'EXIT_VERIFY', deadline_at: new Date(Date.now() + 8000).toISOString() } }), { pos: 'WAITING', ring: 'countdown', countdown: true, presence: 'VERIFYING_EXIT', figure: 'NONE' }],
  ['salida-puerta-abierta', view({ occupancy: { state: 'EXIT_VERIFY' }, live: { door_state: 'OPEN', presence_state: 'PRESENT', door_stale: false, presence_stale: false } }), { doorOpen: true, figure: 'THRESHOLD' }],
  ['salida-confirmada', view({ occupancy: { state: 'VACANT_CONFIRMED' }, stay: { guest_inside: false } }), { pos: 'OUTSIDE', stateName: 'ESPERANDO', figure: 'NONE' }],
  ['qr-rechazado', view({ key_episode: { phase: 'idle' }, anomalies_open: 1 }), { stateName: 'ANOMALIA_RP', anomaly: true }],
  ['luz-sin-confirmar', view({ light: { installed: true, state: 'OFF', confirmed: false, pending_confirmation: true } }), { lightUnconfirmed: true, stateName: 'ESPERANDO' }],
  ['sensores-sin-datos', view({ live: { door_state: null, presence_state: null, door_stale: true, presence_stale: true } }), { stale: true, stateName: 'SENSORES_DESCONECTADOS' }],
  ['ocupacion-incierta', view({ occupancy: { state: 'OCCUPANCY_UNCERTAIN' } }), { pos: 'WAITING', ring: 'none', presence: 'NONE' }],
  ['acceso-pendiente', view({ occupancy: { state: 'ACCESS_PENDING' } }), { pos: 'AT_QR', ring: 'pending', figure: 'AT_DOOR' }],
  ['sin-dispositivos', view({ device_state: 'NO_DEVICES', capabilities: {}, light: { installed: false }, occupancy: { state: null } }), { noDevices: true, stateName: 'SIN_CONFIGURAR', figure: 'NONE' }],
];

test.describe.configure({ mode: 'serial' });

let context;
let page;

test.beforeAll(async ({ browser }) => {
  fs.mkdirSync(SHOTS, { recursive: true });
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1280, height: 800 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  page = await context.newPage();
  await page.goto(`${WEB}/viavalentia?floor=2`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
});

test.afterAll(async () => {
  if (context) await context.close();
});

test('el transporte es SSE', async () => {
  expect(await page.evaluate(() => window.__vv.transport())).toBe('sse');
});

for (const [name, payload, expected] of scenarios) {
  test(`escenario ${name}`, async () => {
    await page.evaluate((p) => window.__vv.applyState({ rooms: [p] }), payload);
    await page.waitForTimeout(120);
    const visual = await page.evaluate(() => window.__vv.visual('201'));
    expect(visual, 'visual del escenario ' + name).not.toBeNull();

    if (expected.pos) expect(visual.monigote.pos).toBe(expected.pos);
    if (expected.stateName) expect(visual.stateName).toBe(expected.stateName);
    if (expected.doorOpen !== undefined) expect(visual.door.open).toBe(expected.doorOpen);
    if (expected.lightOn !== undefined) expect(visual.light.on).toBe(expected.lightOn);
    if (expected.ring) expect(visual.ring.kind).toBe(expected.ring);
    if (expected.latch !== undefined) expect(visual.door.latch).toBe(expected.latch);
    if (expected.lightUnconfirmed !== undefined) expect(visual.light.unconfirmed).toBe(expected.lightUnconfirmed);
    if (expected.stale !== undefined) expect(visual.flags.stale).toBe(expected.stale);
    if (expected.anomaly !== undefined) expect(visual.flags.anomaly).toBe(expected.anomaly);
    if (expected.noDevices !== undefined) expect(visual.noDevices).toBe(expected.noDevices);
    if (expected.countdown) expect(visual.countdown).not.toBeNull();
    // F178: figura femenina y presencia enganchada (aristas rojas).
    if (expected.figure) expect(visual.figure.kind).toBe(expected.figure);
    if (expected.presence) expect(visual.presence.kind).toBe(expected.presence);

    if (['dentro', 'qr-ok', 'sin-dispositivos'].includes(name)) {
      await page.screenshot({ path: path.join(SHOTS, `live-${name}.png`) });
    }
  });
}

test('la escena refleja el estado (objetos del monigote y la luz)', async () => {
  await page.evaluate((p) => window.__vv.applyState({ rooms: [p] }), view({ occupancy: { state: 'OCCUPIED' }, light: { installed: true, state: 'ON', confirmed: true } }));
  await page.waitForTimeout(150);
  const probe = await page.evaluate(() => {
    const scene = window.__vv.scene;
    let person = null;
    let fanOpacity = null;
    scene.traverse((o) => {
      if (o.name === 'person-201') person = o.visible;
      if (o.name && o.name.startsWith('person-201')) person = o.visible;
    });
    return { person, hasPerson: person !== null };
  });
  expect(probe.hasPerson).toBe(true);
  expect(probe.person).toBe(true);
});

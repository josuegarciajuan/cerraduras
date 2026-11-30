// monigote-fit.spec.js — F149.10.
// Comprueba sobre el plano real que la silueta negra cabe dentro del volumen
// de la habitación y que todos sus meshes comparten el mismo color.
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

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

async function measure(payload, shot) {
  await page.evaluate((v) => window.__vv.applyState({ rooms: [v] }), payload);
  await page.waitForTimeout(900);
  const data = await page.evaluate(() => {
    const THREE = window.__vv.THREE;
    const scene = window.__vv.scene;
    let person = null;
    let shell = null;
    scene.traverse((o) => {
      if (o.name === 'person-201') person = o;
      if (o.name === 'room-shell-201') shell = o;
    });
    if (!person || !shell) return null;
    const pb = new THREE.Box3().setFromObject(person);
    const sb = new THREE.Box3().setFromObject(shell);
    const colors = [];
    person.traverse((o) => {
      if (o.isMesh && o.userData.figureBody) colors.push(o.material.color.getHex());
    });
    return {
      person: { min: pb.min.toArray(), max: pb.max.toArray() },
      shell: { min: sb.min.toArray(), max: sb.max.toArray() },
      colors: Array.from(new Set(colors)),
      meshes: colors.length,
      visible: person.visible,
    };
  });
  if (shot) await page.screenshot({ path: path.join(SHOTS, shot) });
  return data;
}

test('ocupada: la figura negra cabe dentro de la habitación', async () => {
  const out = await measure(view({}), 'f14910-inside.png');
  expect(out).not.toBeNull();
  expect(out.visible).toBe(true);
  expect(out.meshes).toBeGreaterThan(5);
  expect(out.colors).toEqual([0x000000]);
  const eps = 0.02;
  expect(out.person.min[0]).toBeGreaterThanOrEqual(out.shell.min[0] - eps);
  expect(out.person.max[0]).toBeLessThanOrEqual(out.shell.max[0] + eps);
  expect(out.person.min[1]).toBeGreaterThanOrEqual(out.shell.min[1] - eps);
  expect(out.person.max[1]).toBeLessThanOrEqual(out.shell.max[1] + eps);
  expect(out.person.min[2]).toBeGreaterThanOrEqual(out.shell.min[2] - eps);
  expect(out.person.max[2]).toBeLessThanOrEqual(out.shell.max[2] + eps);
});

test('umbral: el interrogante y la figura caben con la puerta abierta', async () => {
  const out = await measure(view({
    occupancy: { state: 'DOOR_OPEN' },
    live: { door_state: 'OPEN', presence_state: 'PRESENT', door_stale: false, presence_stale: false },
  }), 'f14910-threshold.png');
  expect(out).not.toBeNull();
  expect(out.visible).toBe(true);
  expect(out.colors).toEqual([0x000000]);
  const eps = 0.02;
  expect(out.person.min[0]).toBeGreaterThanOrEqual(out.shell.min[0] - eps);
  expect(out.person.max[0]).toBeLessThanOrEqual(out.shell.max[0] + eps);
  expect(out.person.min[1]).toBeGreaterThanOrEqual(out.shell.min[1] - eps);
  expect(out.person.max[1]).toBeLessThanOrEqual(out.shell.max[1] + eps);
  expect(out.person.min[2]).toBeGreaterThanOrEqual(out.shell.min[2] - eps);
  expect(out.person.max[2]).toBeLessThanOrEqual(out.shell.max[2] + eps);
});

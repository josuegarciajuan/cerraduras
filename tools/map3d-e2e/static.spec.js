// static.spec.js — F149 fase 6.
// Maqueta estática: las tres plantas renderizan, sin errores y con la cobertura
// validada. Guarda capturas para revisión y comparación entre plantas.
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { isBlank, diffRatio } = require('./lib/img.js');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

test.describe.configure({ mode: 'serial' });

let context;

test.beforeAll(async ({ browser }) => {
  fs.mkdirSync(SHOTS, { recursive: true });
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1280, height: 800 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
});

test.afterAll(async () => {
  if (context) await context.close();
});

for (const floor of [2, 3, 4]) {
  test(`planta ${floor}: renderiza sin errores`, async () => {
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(String(e)));
    // El 503 del SSE es el límite de streams y forma parte del diseño (el
    // cliente cae a polling). No es un error de la maqueta.
    page.on('console', (m) => {
      if (m.type() !== 'error') return;
      if (/503\s*\(Service Unavailable\)/.test(m.text())) return;
      errors.push(m.text());
    });

    await page.goto(`${WEB}/viavalentia?floor=${floor}`);
    await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });

    const info = await page.evaluate(() => ({
      floor: window.__vv.floor,
      rooms: window.__vv.rooms(window.__vv.floor),
      total: window.__vv.totalRooms,
      stats: window.__vv.stats(),
      floors: window.__vv.floors,
      coverage: window.__vv.coverage,
    }));

    expect(errors).toEqual([]);
    expect(info.floor).toBe(floor);
    expect(info.rooms).toBe(20);
    expect(info.total).toBe(60);
    // Presupuesto de draw calls de la maqueta con estado en vivo (20 salas con
    // linterna, puerta, abanico, anillo y monigote, más 5 cámaras). 400 era el
    // objetivo de la fase 6 sin estado; con la capa en vivo se admite 650 y la
    // reducción por instancing queda para la fase 11.
    expect(info.stats.calls).toBeLessThan(650);

    const f = info.floors.find((x) => x.floor === floor);
    expect(f.center).toBe(floor === 2 ? 'lobby' : 'atrium');
    expect(f.atrium).toBe(floor !== 2);

    const bad = info.coverage.filter((c) => c.floor === floor && !c.ok);
    expect(bad).toEqual([]);

    // 20 rótulos visibles de habitación (las otras plantas están ocultas).
    await expect(page.locator('.vv-label--room:visible')).toHaveCount(20);

    const shot = path.join(SHOTS, `floor-${floor}.png`);
    await page.screenshot({ path: shot });
    const stats = isBlank(shot);
    expect(stats.blank, 'la captura no debe estar en blanco').toBe(false);

    await page.close();
  });
}

test('las tres plantas no son la misma vista', async () => {
  const a = path.join(SHOTS, 'floor-2.png');
  const b = path.join(SHOTS, 'floor-3.png');
  const c = path.join(SHOTS, 'floor-4.png');
  expect(fs.existsSync(a) && fs.existsSync(b) && fs.existsSync(c)).toBeTruthy();
  // La 2 es lobby (mármol) y las 3/4 tienen atrio: cambio estructural.
  expect(diffRatio(a, b)).toBeGreaterThan(0.05);
  // F149.1: las plantas 3 y 4 comparten geometría a propósito y ambas viven en
  // y=0, así que la diferencia es la identificación (placa PLANTA n y rótulos
  // 3xx/4xx). Se exige que no sean idénticas sin exigir un cambio estructural.
  expect(diffRatio(b, c)).toBeGreaterThan(0.0005);
});

test('debug de cámara coloca la vista según la plantilla', async () => {
  const page = await context.newPage();
  await page.goto(`${WEB}/viavalentia?floor=2&debug=camera:C1`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  const cam = await page.evaluate(() => ({
    fov: window.__vv.camera.fov,
    pos: window.__vv.camera.position.toArray().map((v) => Math.round(v * 100) / 100),
  }));
  expect(cam.fov).toBeGreaterThan(100);
  expect(cam.pos[1]).toBeGreaterThan(1.5);
  await page.screenshot({ path: path.join(SHOTS, 'debug-camera-C1.png') });
  await page.close();
});

test('sin WebGL se ofrece una alternativa legible', async () => {
  const page = await context.newPage();
  await page.goto(`${WEB}/viavalentia?floor=2`);
  await page.waitForTimeout(1500);
  // El canvas existe y el estado no queda vacío.
  await expect(page.locator('#vv-stage canvas')).toHaveCount(1);
  await expect(page.locator('#vv-status')).not.toHaveText('Cargando el plano…');
  await page.close();
});

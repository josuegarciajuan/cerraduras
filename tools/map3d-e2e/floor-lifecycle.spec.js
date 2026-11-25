// floor-lifecycle.spec.js — F149.1 fase 15.
// Las tres plantas se construyen completas y el ascensor las recorre sin perder
// materiales, mobiliario, rótulos ni cámaras.
const { test, expect } = require('@playwright/test');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

test.describe.configure({ mode: 'serial' });

let context;
let page;

test.beforeAll(async ({ browser }) => {
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  page = await context.newPage();
});

test.afterAll(async () => { if (context) await context.close(); });

async function boot(query) {
  await page.goto(`${WEB}/viavalentia${query || ''}`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await page.waitForTimeout(1200);
}

async function snapshot() {
  return page.evaluate(() => {
    const groups = window.__vv.scene.children
      .filter((c) => c.name.startsWith('floor-'))
      .map((c) => ({
        n: c.name,
        visible: c.visible,
        y: Math.round(c.position.y * 1000) / 1000,
        sx: Math.round(c.scale.x * 1000) / 1000,
      }));
    const visibleRooms = [...document.querySelectorAll('.vv-label--room')]
      .filter((e) => e.getClientRects().length > 0);
    const visibleCams = [...document.querySelectorAll('.vv-label--camera')]
      .filter((e) => e.getClientRects().length > 0);
    return {
      floor: window.__vv.floor,
      groups,
      rooms: visibleRooms.map((e) => e.textContent),
      cams: visibleCams.map((e) => e.textContent),
      stats: window.__vv.stats(),
    };
  });
}

for (const [from, to] of [[2, 3], [3, 4], [4, 2]]) {
  test(`viaje ${from} → ${to} deja la planta destino completa`, async () => {
    await boot('?floor=' + from);
    await page.evaluate((target) => window.__vv.setFloor(target), to);
    await page.waitForFunction((target) => window.__vv.floor === target, to, { timeout: 8000 });
    await page.waitForFunction((prefix) => {
      const visible = [...document.querySelectorAll('.vv-label--room')]
        .filter((e) => e.getClientRects().length > 0);
      return visible.length === 20 && visible.every((e) => e.textContent.startsWith(prefix));
    }, String(to), { timeout: 8000 });
    await page.waitForTimeout(400);

    const snap = await snapshot();
    expect(snap.floor).toBe(to);
    expect(snap.rooms).toHaveLength(20);
    expect(snap.rooms.every((c) => c.startsWith(String(to)))).toBe(true);
    expect(snap.cams).toHaveLength(5);
    // La planta activa está en reposo y su geometría sigue siendo la completa.
    const floorGroup = snap.groups.find((g) => g.n === 'floor-' + to);
    expect(floorGroup.visible).toBe(true);
    expect(floorGroup.y).toBe(0);
    expect(floorGroup.sx).toBe(1);
    // Las plantas ocultas no conservan desplazamientos ni escalas del viaje.
    snap.groups.filter((g) => g.n !== 'floor-' + to).forEach((g) => {
      expect(g.visible).toBe(false);
      expect(g.y).toBe(0);
      expect(g.sx).toBe(1);
    });
    // La maqueta activa mantiene muros, mobiliario y luces (triángulos y draws).
    expect(snap.stats.triangles).toBeGreaterThan(4000);
    expect(snap.stats.calls).toBeGreaterThan(80);
    expect(snap.stats.calls).toBeLessThan(650);

    await page.screenshot({ path: path.join(SHOTS, `f1491-corporate-floor-${to}.png`) });
  });
}

test('el ascensor es el único camino manual y su cabina se abre y cierra', async () => {
  await boot('?floor=2');
  await page.evaluate(() => window.__vv.elevator().open());
  await expect(page.locator('.vv-elevator--open')).toBeVisible();
  await expect(page.locator('.vv-elevator__door')).toHaveCount(2);
  await expect(page.locator('.vv-elevator [data-display-floor]')).toHaveText('2');
  await page.waitForTimeout(400);
  await expect(page.locator('.vv-elevator--doors-open')).toHaveCount(1);
  await page.screenshot({ path: path.join(SHOTS, 'f1491-elevator-panel.png') });
  await page.locator('.vv-elevator [data-floor="3"]').click();
  await page.waitForTimeout(500);
  await expect(page.locator('.vv-elevator--travelling')).toHaveCount(1);
  await page.screenshot({ path: path.join(SHOTS, 'f1491-elevator-travel.png') });
  await page.waitForFunction(() => window.__vv.floor === 3, null, { timeout: 8000 });
  await page.waitForFunction(() => window.__vv.elevator().isBusy() === false, null, { timeout: 8000 });
  expect(await page.locator('.vv-elevator--open').count()).toBe(0);
});

test('abrir y cerrar el ascensor cinco veces no duplica viajes', async () => {
  await boot('?floor=2');
  for (let i = 0; i < 5; i += 1) {
    await page.evaluate(() => window.__vv.elevator().open());
    await page.waitForTimeout(150);
    await page.keyboard.press('Escape');
    await page.waitForTimeout(120);
  }
  const before = await page.evaluate(() => window.__vv.floor);
  await page.evaluate(() => window.__vv.elevator().open());
  await page.locator('.vv-elevator [data-floor="4"]').click();
  await page.waitForFunction(() => window.__vv.floor === 4, null, { timeout: 8000 });
  await page.waitForFunction(() => {
    const visible = [...document.querySelectorAll('.vv-label--room')]
      .filter((e) => e.getClientRects().length > 0);
    return visible.length === 20 && visible.every((e) => e.textContent.startsWith('4'));
  }, null, { timeout: 8000 });
  expect(before).toBe(2);
  const after = await snapshot();
  expect(after.rooms.every((c) => c.startsWith('4'))).toBe(true);
});

test('con movimiento reducido el viaje es corto y consistente', async () => {
  const ctx = await page.context().browser().newContext({ viewport: { width: 1280, height: 800 }, ignoreHTTPSErrors: true, reducedMotion: 'reduce' });
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  await ctx.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  const m = await ctx.newPage();
  await m.goto(`${WEB}/viavalentia?floor=2`);
  await m.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await m.waitForTimeout(800);
  const started = Date.now();
  await m.evaluate(() => window.__vv.setFloor(4));
  await m.waitForFunction(() => window.__vv.floor === 4, null, { timeout: 15000 });
  // El viaje reducido dura 140 ms; el reloj de pared incluye el render por
  // software (swiftshader), que en el servidor domina el tiempo.
  expect(Date.now() - started).toBeLessThan(8000);
  await m.waitForTimeout(300);
  const visible = await m.evaluate(() => [...document.querySelectorAll('.vv-label--room')]
    .filter((e) => e.getClientRects().length > 0).length);
  expect(visible).toBe(20);
  await ctx.close();
});

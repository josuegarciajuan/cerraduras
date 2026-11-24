// plan-interaction.spec.js — F149.2 (fase 20).
// Mejoras de uso del plano: habitaciones que resaltan, conos de cámara bien
// orientados y clicables, ascensor numerado 2/3/4, clic de sala que abre ficha
// y menú (también en un hueco sin asignar) y plano más grande (escritorio y
// móvil).
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

test.describe.configure({ mode: 'serial' });

let context;
let page;

test.beforeAll(async ({ browser }) => {
  fs.mkdirSync(SHOTS, { recursive: true });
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

async function closeOverlays() {
  await page.keyboard.press('Escape');
  const close = page.locator('.vv-sheet [data-close]');
  if (await close.count()) await close.first().click({ force: true }).catch(() => {});
  await page.waitForTimeout(200);
}

test('el número de habitación abre ficha y menú en el mismo clic', async () => {
  await boot('?floor=2');
  const label = page.locator('.vv-label--room').first();
  await expect(label).toBeVisible();
  const code = await label.evaluate((el) => el.dataset.vvRoom);
  expect(code).toMatch(/^\d{3}$/);
  await label.click();
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await expect(page.locator('.vv-sheet h2')).toHaveText(code);
  await expect(page.locator('.vv-arc--open')).toBeVisible();
  // Las salas del seed no tienen pack: el menú aparece con sus 4 acciones y la
  // disponibilidad la decide la capacidad real de la sala.
  await expect(page.locator('.vv-arc__item')).toHaveCount(4);
  await page.screenshot({ path: path.join(SHOTS, 'f1492-room-labels.png') });
  await closeOverlays();
});

test('el volumen de la habitación también es clicable', async () => {
  await boot('?floor=2');
  const point = await page.evaluate(() => window.__vv.screenPoint('room-shell-203'));
  expect(point).not.toBeNull();
  await page.mouse.click(point.x, point.y);
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await expect(page.locator('.vv-arc--open')).toBeVisible();
  await closeOverlays();
});

test('un hueco sin habitación asignada abre ficha vacía y menú desactivado', async () => {
  await boot('?floor=2');
  await page.evaluate(() => window.__vv.openRoom('299'));
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await expect(page.locator('.vv-sheet__note')).toContainText('Hueco sin habitación asignada');
  await expect(page.locator('.vv-arc--open')).toBeVisible();
  const enabled = await page.locator('.vv-arc [data-action]:enabled').count();
  expect(enabled).toBe(0);
  const titles = await page.locator('.vv-arc [data-action]').evaluateAll((nodes) => nodes.map((n) => n.getAttribute('title')));
  titles.forEach((t) => expect(t).toContain('Hueco sin habitación asignada'));
  await closeOverlays();
});

// F149.4: un hueco puede contener otra sala (303 → HOTEL1). Pulsar el número
// del hueco debe abrir la ficha de la sala asignada, no la de «sin asignar».
test('un hueco con otra sala asignada abre la ficha de esa sala', async () => {
  await boot('?floor=3');
  const info = await page.evaluate(() => window.__vv.roomAt('303'));
  test.skip(!info, 'la posición 303 no tiene sala asignada en este entorno');
  expect(info.roomId).toBeGreaterThan(0);
  await page.evaluate(() => window.__vv.openRoom('303'));
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await expect(page.locator('.vv-sheet h2')).toHaveText(info.code);
  await expect(page.locator('.vv-sheet__note')).toHaveCount(0);
  await expect(page.locator('.vv-sheet')).toContainText('Posición en el plano');
  const enabled = await page.locator('.vv-arc [data-action]:enabled').count();
  expect(enabled).toBeGreaterThan(0);
  await page.screenshot({ path: path.join(SHOTS, 'f1494-slot-assigned.png') });
  await closeOverlays();
});

test('el cono de la cámara apunta hacia donde mira y es visible', async () => {
  await boot('?floor=2');
  const check = await page.evaluate(() => {
    const group = window.__vv.scene.getObjectByName('camera-C3');
    const cone = group && group.getObjectByName('camera-cone-C3');
    if (!cone) return null;
    const cam = window.__vv.cameras(2).find((c) => c.slot === 'C3');
    const dir = window.VVCameraMap.direction(cam);
    const offset = cone.position.clone().normalize();
    return {
      dot: offset.x * dir.x + offset.y * dir.y + offset.z * dir.z,
      opacity: cone.material.opacity,
      pick: Boolean(cone.userData.pick),
      apexAtDome: cone.position.length() > 0,
    };
  });
  expect(check).not.toBeNull();
  // La base ancha queda en el sentido de la mirada (antes iba al revés).
  expect(check.dot).toBeGreaterThan(0.99);
  expect(check.opacity).toBeGreaterThanOrEqual(0.25);
  expect(check.pick).toBe(true);
  expect(check.apexAtDome).toBe(true);
});

test('la etiqueta CH abre el directo y el cono también', async () => {
  await boot('?floor=2');
  const cam = await page.evaluate(() => window.__vv.cameras(2).find((c) => c.slot === 'C3'));
  await page.locator('.vv-label--camera', { hasText: 'CH 03' }).click();
  await expect(page.locator('.vv-camera-popup--open')).toBeVisible();
  await expect(page.locator('.vv-camera-popup--open img'))
    .toHaveAttribute('src', new RegExp('hc=' + cam.cameraId + '$'));
  await page.keyboard.press('Escape');
  await expect(page.locator('.vv-camera-popup img')).toHaveCount(0);

  const point = await page.evaluate(() => window.__vv.screenPoint('camera-cone-C3'));
  expect(point).not.toBeNull();
  await page.mouse.click(point.x, point.y);
  await expect(page.locator('.vv-camera-popup--open')).toBeVisible();
  await page.screenshot({ path: path.join(SHOTS, 'f1492-camera-cones.png') });
  await page.keyboard.press('Escape');
});

test('el ascensor numera las plantas 2, 3 y 4', async () => {
  await boot('?floor=2');
  await page.evaluate(() => window.__vv.elevator().open());
  await expect(page.locator('.vv-elevator--open')).toBeVisible();
  await expect(page.locator('.vv-elevator [data-display-floor]')).toHaveText('2');
  for (const floor of [2, 3, 4]) {
    await expect(page.locator(`.vv-elevator [data-floor="${floor}"] .vv-elevator__digit`)).toHaveText(String(floor));
  }
  await expect(page.locator('.vv-elevator')).not.toContainText('PB');
  await page.keyboard.press('Escape');
});

test('el plano ocupa más pantalla en escritorio', async () => {
  await boot('?floor=2');
  const box = await page.locator('.vv-scene-shell').boundingBox();
  expect(box.width).toBeGreaterThan(1040);
  expect(box.height).toBeGreaterThan(780);
  const dist = await page.evaluate(() => {
    const c = window.__vv.camera;
    const t = window.__vv.rig().controls.target;
    return Math.hypot(c.position.x - t.x, c.position.y - t.y, c.position.z - t.z);
  });
  expect(dist).toBeLessThan(41);
});

test('en móvil el plano ocupa casi toda la pantalla', async () => {
  const ctx = await page.context().browser().newContext({ viewport: { width: 390, height: 844 }, ignoreHTTPSErrors: true });
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  await ctx.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  const m = await ctx.newPage();
  await m.goto(`${WEB}/viavalentia?floor=2`);
  await m.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await m.waitForTimeout(1000);
  const box = await m.locator('.vv-scene-shell').boundingBox();
  expect(box.x).toBeLessThanOrEqual(1);
  expect(box.width).toBeGreaterThan(388);
  expect(box.height).toBeGreaterThan(844 * 0.88);
  await m.screenshot({ path: path.join(SHOTS, 'f1492-mobile-fullscreen.png') });
  await ctx.close();
});

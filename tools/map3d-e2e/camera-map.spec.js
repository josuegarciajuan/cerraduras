// camera-map.spec.js — F149.1 fase 16.
// Cinco cámaras por planta con su canal real (`CH nn`), la frontal mirando al
// ascensor y el directo abriendo el `hotel_camera_id` correcto.
const { test, expect } = require('@playwright/test');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

const EXPECTED = {
  2: ['CH 01', 'CH 02', 'CH 03', 'CH 04', 'CH 05'],
  3: ['CH 06', 'CH 07', 'CH 08', 'CH 09', 'CH 10'],
  4: ['CH 11', 'CH 12', 'CH 13', 'CH 14', 'CH 15'],
};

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

for (const floor of [2, 3, 4]) {
  test(`planta ${floor}: cinco cámaras numeradas con su canal real`, async () => {
    await boot('?floor=' + floor);
    const cams = await page.evaluate((f) => window.__vv.cameras(f), floor);
    expect(cams).toHaveLength(5);
    const labels = cams.map((c) => c.channelLabel).sort();
    expect(labels).toEqual(EXPECTED[floor]);
    cams.forEach((c) => {
      expect(c.assigned).toBe(true);
      expect(Number.isInteger(c.cameraId)).toBe(true);
      expect(c.channelNumber).toBeGreaterThan(0);
    });
    const visible = await page.evaluate(() => [...document.querySelectorAll('.vv-label--camera')]
      .filter((e) => getComputedStyle(e).display !== 'none')
      .map((e) => e.textContent).sort());
    expect(visible).toEqual(EXPECTED[floor]);
  });
}

test('la cámara frontal (C3) apunta al ascensor en las tres plantas', async () => {
  for (const floor of [2, 3, 4]) {
    await boot('?floor=' + floor);
    const check = await page.evaluate((f) => {
      const cams = window.__vv.cameras(f);
      const c3 = cams.find((c) => c.slot === 'C3');
      const plan = { core: { x0: 0.4, x1: 6.8, z0: 3.2, z1: 10.8 } };
      return {
        hasTarget: Boolean(c3 && c3.target),
        faces: window.VVCameraMap.facesElevator(c3, plan, 0.95),
        dot: window.VVCameraMap.dotTowards(c3, window.VVCameraMap.elevatorTarget(plan)),
      };
    }, floor);
    expect(check.hasTarget).toBe(true);
    expect(check.faces).toBe(true);
    expect(check.dot).toBeGreaterThan(0.95);
  }
});

test('clicar el domo de una cámara abre su hotel_camera_id', async () => {
  await boot('?floor=2');
  const cam = await page.evaluate(() => window.__vv.cameras(2).find((c) => c.slot === 'C3'));
  const point = await page.evaluate(() => window.__vv.screenPoint('camera-hit-C3'));
  expect(point).not.toBeNull();
  await page.mouse.click(point.x, point.y);
  const popup = page.locator('.vv-camera-popup--open');
  await expect(popup).toBeVisible();
  const img = popup.locator('img');
  await expect(img).toHaveAttribute('src', new RegExp('hc=' + cam.cameraId + '$'));
  await expect(popup.locator('.vv-camera-popup__head')).toContainText('CH 03');
  await page.screenshot({ path: path.join(SHOTS, 'f1491-camera-live.png') });
  await page.keyboard.press('Escape');
  await expect(page.locator('.vv-camera-popup img')).toHaveCount(0);
});

test('la ficha de habitación abre el directo de sus cámaras por id', async () => {
  await boot('?floor=2');
  await page.waitForFunction(() => window.__vv.visual('201') !== null, null, { timeout: 15000 });
  await page.evaluate(() => window.__vv.openSheet('201'));
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await expect(page.locator('.vv-sheet__body')).toContainText(/CH \d{2}/);
  await page.locator('.vv-sheet [data-camera]').first().click();
  await expect(page.locator('.vv-camera-popup--open img')).toHaveAttribute('src', /almacen-live\?hc=\d+/);
  await page.keyboard.press('Escape');
  await page.locator('.vv-sheet [data-close]').click();
});

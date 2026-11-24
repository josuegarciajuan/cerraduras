// explore-reset.spec.js — F149.6 (fase 22).
// 1) «Explorar habitaciones» lista las salas en orden numérico (01 → 20).
// 2) Al pulsar una sala se enfoca; un clic en cualquier punto vacío (o Esc)
//    devuelve la maqueta a la vista normal de la planta actual.
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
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
  return page.evaluate(() => ({
    x: window.__vv.camera.position.x,
    y: window.__vv.camera.position.y,
    z: window.__vv.camera.position.z,
  }));
}

async function openExplore() {
  await page.keyboard.press('Control+k');
  await expect(page.locator('#vv-explore')).toBeVisible();
  await expect(page.locator('.vv-roomlist__item').first()).toBeVisible();
}

async function closeExplore() {
  await page.keyboard.press('Escape');
  await expect(page.locator('#vv-explore')).toBeHidden();
}

/** Primer punto del canvas donde no hay nada pulsable ni overlay encima. */
async function emptyPoint() {
  return page.evaluate(() => {
    const canvas = document.querySelector('#vv-stage canvas');
    if (!canvas) return null;
    const r = canvas.getBoundingClientRect();
    for (let gy = 0.2; gy < 0.95; gy += 0.05) {
      for (let gx = 0.05; gx < 0.62; gx += 0.03) {
        const x = r.left + r.width * gx;
        const y = r.top + r.height * gy;
        if (document.elementFromPoint(x, y) !== canvas) continue;
        if (!window.__vv.pick(x, y)) return { x, y };
      }
    }
    return null;
  });
}

function cameraSnapshot() {
  return page.evaluate(() => ({
    x: window.__vv.camera.position.x,
    y: window.__vv.camera.position.y,
    z: window.__vv.camera.position.z,
  }));
}

function near(a, b, tol) {
  return Math.hypot(a.x - b.x, a.y - b.y, a.z - b.z) <= (tol || 0.8);
}

test('el listado de Explorar va en orden numérico desde la 01', async () => {
  await boot('?floor=2');
  await openExplore();
  const codes = await page.locator('.vv-roomlist__code').evaluateAll((nodes) => nodes.map((n) => {
    const span = n.querySelector('.vv-roomlist__assigned');
    const text = n.textContent || '';
    return (span ? text.replace(span.textContent, '') : text).trim();
  }));
  expect(codes.length).toBeGreaterThan(15);
  const numbers = codes.map((c) => Number(String(c).match(/^\d+/)[0]));
  const sorted = numbers.slice().sort((a, b) => a - b);
  expect(numbers).toEqual(sorted);
  expect(numbers[0]).toBe(201);
  await page.screenshot({ path: `${SHOTS}/f1496-explore-order.png` });
  await closeExplore();
});

test('elegir una sala enfoca y un clic en vacío vuelve a la vista normal', async () => {
  const base = await boot('?floor=2');
  // El foco de cámara lo produce la selección (listado o búsqueda): el clic en
  // el rótulo 3D abre la ficha sin moverse.
  await openExplore();
  await page.locator('.vv-roomlist__item').first().click();
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  // La cámara se ha acercado (deja de coincidir con la vista general).
  await page.waitForTimeout(900);
  const focused = await cameraSnapshot();
  expect(near(focused, base, 0.6)).toBe(false);

  const point = await emptyPoint();
  expect(point).not.toBeNull();
  await page.mouse.click(point.x, point.y);
  await expect(page.locator('.vv-sheet--open')).toHaveCount(0);
  await expect(page.locator('.vv-arc--open')).toHaveCount(0);
  await expect.poll(() => page.evaluate(() => window.__vv.selected)).toBeNull();
  await page.waitForTimeout(1200);
  const back = await cameraSnapshot();
  expect(near(back, base, 1.2)).toBe(true);
  await page.screenshot({ path: `${SHOTS}/f1496-back-to-overview.png` });
});

test('Esc también devuelve a la vista normal', async () => {
  const base = await boot('?floor=2');
  await page.locator('.vv-label--room').nth(2).click();
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.locator('.vv-sheet--open')).toHaveCount(0);
  await page.waitForTimeout(1200);
  const back = await cameraSnapshot();
  expect(near(back, base, 1.2)).toBe(true);
  await expect.poll(() => page.evaluate(() => window.__vv.selected)).toBeNull();
});

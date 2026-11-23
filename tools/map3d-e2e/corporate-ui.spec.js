// corporate-ui.spec.js — F149.1 fase 13.
// Identidad corporativa: fachada local, canvas transparente, panel Explorar y
// cámara estable (giro horizontal, zoom acotado, sin paneo).
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const AxeBuilder = require('@axe-core/playwright').default;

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

test('la fachada local se sirve y el canvas es transparente', async () => {
  await boot('');
  const info = await page.evaluate(() => {
    const stats = window.__vv.stats();
    const img = performance.getEntriesByType('resource')
      .filter((r) => /viavalentia\/media\/fachada\.webp/.test(r.name));
    return {
      alpha: stats.alpha,
      background: stats.background,
      canvasBg: getComputedStyle(document.querySelector('.vv-stage canvas')).backgroundColor,
      backdrop: getComputedStyle(document.querySelector('.vv-backdrop')).backgroundImage,
      foto: img.length,
      fotoBytes: img.length ? img[0].transferSize : 0,
    };
  });
  expect(info.alpha).toBe(0);
  expect(info.background).toBe(null);
  expect(info.canvasBg).toMatch(/rgba\(0, 0, 0, 0\)|transparent/);
  expect(info.backdrop).toContain('fachada.webp');
  expect(info.foto).toBeGreaterThan(0);
});

test('no hay referencias runtime a viavalentia.com', async () => {
  const html = await page.content();
  expect(html).not.toContain('viavalentia.com/wp-content');
});

test('el panel Explorar abre, lista y cierra sin tapar la maqueta', async () => {
  await boot('?floor=2');
  await expect(page.locator('#vv-explore')).toBeHidden();
  await page.click('#vv-explore-toggle');
  await expect(page.locator('#vv-explore')).toBeVisible();
  await expect(page.locator('#vv-explore-toggle')).toHaveAttribute('aria-expanded', 'true');
  await expect(page.locator('#vv-explore [data-filter]')).toHaveCount(6);
  await expect(page.locator('#vv-explore .vv-roomlist__item')).toHaveCount(20);
  const counts = await page.locator('#vv-explore [data-filter-count]').allTextContents();
  expect(counts.every((c) => /^\d+$/.test(c.trim()))).toBe(true);
  const box = await page.locator('#vv-scene-shell, .vv-scene-shell').first().boundingBox();
  expect(box.width).toBeGreaterThan(600);
  await page.screenshot({ path: path.join(SHOTS, 'f1491-explore-open.png') });
  await page.keyboard.press('Escape');
  await expect(page.locator('#vv-explore')).toBeHidden();
});

test('no queda el minimapa ni botones de planta fuera del ascensor', async () => {
  await boot('?floor=2');
  await expect(page.locator('.vv-minimap')).toHaveCount(0);
  await expect(page.locator('.vv-floors')).toHaveCount(0);
  await expect(page.locator('[data-floor]')).toHaveCount(0);
});

test('la cámara 3D tiene inclinación fija, zoom acotado y sin paneo', async () => {
  await boot('?floor=2');
  const policy = await page.evaluate(() => {
    const rig = window.__vv.rig();
    const c = rig.controls;
    return {
      minPolar: c.minPolarAngle,
      maxPolar: c.maxPolarAngle,
      minDistance: c.minDistance,
      maxDistance: c.maxDistance,
      pan: c.enablePan,
      tiltLocked: rig.isTiltLocked(),
      zoom: c.enableZoom,
      rotate: c.enableRotate,
    };
  });
  expect(policy.tiltLocked).toBe(true);
  expect(policy.minPolar).toBeCloseTo(policy.maxPolar, 6);
  expect(policy.pan).toBe(false);
  expect(policy.zoom).toBe(true);
  expect(policy.rotate).toBe(true);
  expect(policy.maxDistance).toBeGreaterThan(policy.minDistance);
});

test('arrastrar en vertical no cambia la inclinación y el paneo no mueve el objetivo', async () => {
  await boot('?floor=2');
  const before = await page.evaluate(() => ({
    polar: window.__vv.rig().controls.getPolarAngle(),
    target: window.__vv.rig().controls.target.toArray(),
  }));
  const box = await page.locator('#vv-stage canvas').boundingBox();
  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
  await page.mouse.down();
  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2 + 220, { steps: 12 });
  await page.mouse.up();
  await page.waitForTimeout(600);
  const afterVertical = await page.evaluate(() => window.__vv.rig().controls.getPolarAngle());
  expect(Math.abs(afterVertical - before.polar)).toBeLessThan(0.02);

  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
  await page.mouse.down({ button: 'right' });
  await page.mouse.move(box.x + box.width / 2 - 180, box.y + box.height / 2, { steps: 10 });
  await page.mouse.up({ button: 'right' });
  await page.waitForTimeout(500);
  const afterPan = await page.evaluate(() => window.__vv.rig().controls.target.toArray());
  expect(afterPan[0]).toBeCloseTo(before.target[0], 2);
  expect(afterPan[2]).toBeCloseTo(before.target[2], 2);
});

test('sin violaciones graves de accesibilidad con el panel abierto', async () => {
  await boot('?floor=2');
  await page.click('#vv-explore-toggle');
  await page.waitForTimeout(300);
  const results = await new AxeBuilder({ page }).analyze();
  const serious = results.violations.filter((v) => ['serious', 'critical'].includes(v.impact));
  expect(serious.map((v) => v.id)).toEqual([]);
});

test('el móvil usa la bandeja inferior sin tapar toda la maqueta', async () => {
  const ctx = await page.context().browser().newContext({ viewport: { width: 390, height: 844 }, ignoreHTTPSErrors: true });
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  await ctx.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  const m = await ctx.newPage();
  await m.goto(`${WEB}/viavalentia?floor=2`);
  await m.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await m.waitForTimeout(1000);
  await m.screenshot({ path: path.join(SHOTS, 'f1491-mobile-closed.png') });
  await m.click('#vv-explore-toggle');
  await m.waitForTimeout(300);
  const box = await m.locator('#vv-explore').boundingBox();
  expect(box.height).toBeLessThan(844 * 0.78);
  await m.screenshot({ path: path.join(SHOTS, 'f1491-mobile-explore.png') });
  await ctx.close();
});

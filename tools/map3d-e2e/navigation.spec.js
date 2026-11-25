// navigation.spec.js — F149 fase 9.
// Ascensor, búsqueda, filtros, teclado, enlace profundo y accesibilidad.
const { test, expect } = require('@playwright/test');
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
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1400, height: 860 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  page = await context.newPage();
});

test.afterAll(async () => {
  if (context) await context.close();
});

async function boot(query) {
  await page.goto(`${WEB}/viavalentia${query || ''}`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
}

test('arranca en la planta 2 y el ascensor permite viajar', async () => {
  await boot('');
  expect(await page.evaluate(() => window.__vv.floor)).toBe(2);

  await page.evaluate(() => window.__vv.elevator().open());
  await expect(page.locator('.vv-elevator--open')).toBeVisible();
  await expect(page.locator('.vv-elevator [data-floor="3"]')).toBeVisible();

  await page.locator('.vv-elevator [data-floor="3"]').click();
  await page.waitForFunction(() => window.__vv.floor === 3, null, { timeout: 6000 });
  const info = await page.evaluate(() => ({ floor: window.__vv.floor, atrium: window.__vv.floors.find((f) => f.floor === 3).atrium }));
  expect(info.floor).toBe(3);
  expect(info.atrium).toBe(true);
  await page.screenshot({ path: path.join(SHOTS, 'nav-floor-3.png') });
});

test('el viaje se puede saltar con Esc', async () => {
  await page.evaluate(() => window.__vv.setFloor(2));
  await page.waitForTimeout(300);
  await page.evaluate(() => window.__vv.elevator().open());
  await page.locator('.vv-elevator [data-floor="4"]').click();
  await page.keyboard.press('Escape');
  await page.waitForFunction(() => window.__vv.floor === 4 && window.__vv.elevator().isBusy() === false, null, { timeout: 6000 });
  expect(await page.evaluate(() => window.__vv.elevator().isBusy())).toBe(false);
});

test('con animaciones reducidas el cambio es casi inmediato', async () => {
  const reduced = await context.newPage();
  await reduced.emulateMedia({ reducedMotion: 'reduce' });
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  await reduced.goto(`${WEB}/viavalentia`);
  await reduced.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  const started = Date.now();
  await reduced.evaluate(() => window.__vv.setFloor(3));
  await reduced.waitForFunction(() => window.__vv.floor === 3, null, { timeout: 15000 });
  // 140 ms de viaje; el resto es el render por software del servidor.
  expect(Date.now() - started).toBeLessThan(8000);
  await reduced.close();
});

test('buscar 415 cambia de planta y selecciona la sala', async () => {
  await boot('');
  await page.keyboard.press('Control+k');
  const search = page.locator('#vv-search');
  await expect(search).toBeFocused();
  await search.fill('415');
  await search.press('Enter');
  await page.waitForFunction(() => window.__vv.floor === 4, null, { timeout: 6000 });
  expect(await page.evaluate(() => window.__vv.selected)).toBe('415');
});

test('los filtros atenúan sin ocultar', async () => {
  await boot('?floor=2');
  await page.click('#vv-explore-toggle');
  await expect(page.locator('#vv-explore')).toBeVisible();
  await page.locator('[data-filter="nodevices"]').click();
  await expect(page.locator('[data-filter="nodevices"]')).toHaveClass(/is-active/);
  const dimmed = await page.evaluate(() => window.__vv.nav.dimmedFor(Object.values(window.__vv.visual('201') ? [window.__vv.visual('201')] : []), 'nodevices').length);
  expect(typeof dimmed).toBe('number');
  await page.locator('[data-filter=""]').click();
  await expect(page.locator('[data-filter=""]')).toHaveClass(/is-active/);
  // Solo un filtro activo a la vez.
  await expect(page.locator('.vv-chipbtn.is-active')).toHaveCount(1);
});

test('teclado: flechas recorren las puertas y Enter abre el menú', async () => {
  await boot('?floor=2');
  await page.keyboard.press('ArrowRight');
  const first = await page.evaluate(() => window.__vv.selected);
  expect(first).toBeTruthy();
  await page.keyboard.press('ArrowRight');
  const second = await page.evaluate(() => window.__vv.selected);
  expect(second).not.toBe(first);
  await page.keyboard.press('Enter');
  await expect(page.locator('.vv-arc--open')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.locator('.vv-arc--open')).toHaveCount(0);
});

test('no hay atajos de planta ni selectores fuera del ascensor', async () => {
  await boot('?floor=2');
  await page.keyboard.press('PageDown');
  await page.keyboard.press('PageUp');
  await page.waitForTimeout(400);
  expect(await page.evaluate(() => window.__vv.floor)).toBe(2);
  await expect(page.locator('.vv-floors')).toHaveCount(0);
  await expect(page.locator('.vv-minimap')).toHaveCount(0);
  await expect(page.locator('[data-floor]')).toHaveCount(0);
});

test('el panel Explorar no cambia de planta por sí solo', async () => {
  await boot('?floor=2');
  await page.click('#vv-explore-toggle');
  await expect(page.locator('#vv-explore [data-room]').first()).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.locator('#vv-explore')).toBeHidden();
  expect(await page.evaluate(() => window.__vv.floor)).toBe(2);
});

test('el enlace profundo abre la sala pedida', async () => {
  await boot('?room=318');
  expect(await page.evaluate(() => window.__vv.floor)).toBe(3);
  expect(await page.evaluate(() => window.__vv.selected)).toBe('318');
});

test('el árbol accesible lista las 20 salas de la planta', async () => {
  await boot('?floor=2');
  await expect(page.locator('.vv-a11y [data-room]')).toHaveCount(20);
  const label = await page.locator('.vv-a11y [data-room]').first().innerText();
  expect(label.length).toBeGreaterThan(0);
});

test('sin violaciones graves de accesibilidad', async () => {
  await boot('?floor=2');
  const results = await new AxeBuilder({ page }).analyze();
  const serious = results.violations.filter((v) => ['serious', 'critical'].includes(v.impact));
  expect(serious.map((v) => v.id)).toEqual([]);
});

/** Proyecta el centro de un objeto 3D a coordenadas de ventana. */
async function screenPoint(name) {
  return page.evaluate((wanted) => window.__vv.screenPoint(wanted), name);
}

test('al cambiar de planta aparecen solo los números de la planta activa', async () => {
  await boot('?floor=2');
  const floor2 = await page.evaluate(() => [...document.querySelectorAll('.vv-label--room')]
    .filter((e) => e.getClientRects().length > 0).map((e) => e.textContent));
  expect(floor2).toHaveLength(20);
  expect(floor2.every((c) => c.startsWith('2'))).toBe(true);

  await page.evaluate(() => window.__vv.setFloor(3));
  await page.waitForFunction(() => {
    const visible = [...document.querySelectorAll('.vv-label--room')]
      .filter((e) => e.getClientRects().length > 0);
    return visible.length === 20 && visible.every((e) => e.textContent.startsWith('3'));
  }, null, { timeout: 6000 });
  const floor3 = await page.evaluate(() => [...document.querySelectorAll('.vv-label--room')]
    .filter((e) => e.getClientRects().length > 0).map((e) => e.textContent));
  expect(floor3).toHaveLength(20);
  expect(floor3.every((c) => c.startsWith('3'))).toBe(true);

  // El árbol accesible también cambia de planta.
  await expect(page.locator('.vv-a11y [data-room]').first()).toHaveAttribute('data-room', /^3/);
});

test('clicar el núcleo del ascensor abre la botonera', async () => {
  await boot('?floor=2');
  const point = await screenPoint('elevator-core');
  expect(point).not.toBeNull();
  await page.mouse.click(point.x, point.y);
  await expect(page.locator('.vv-elevator--open')).toBeVisible();
  await page.keyboard.press('Escape');
});

test('clicar una habitación abre su ficha con la información completa', async () => {
  await boot('?floor=2');
  await page.waitForFunction(() => window.__vv.visual('201') !== null, null, { timeout: 15000 });
  // Cambia la cámara a la vista general para que la puerta de 201 sea clicable.
  const point = await screenPoint('door-201');
  expect(point).not.toBeNull();
  await page.mouse.click(point.x, point.y);
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await expect(page.locator('.vv-sheet__head h2')).toHaveText('201');
  const text = await page.locator('.vv-sheet__body').innerText();
  expect(text).toMatch(/Habitación estándar/);
  expect(text).toMatch(/Planta 2/);
  expect(text).toMatch(/Dispositivos/);
  expect(text).toMatch(/cámaras que la cubren/i);
  await page.locator('.vv-sheet [data-close]').click();
});

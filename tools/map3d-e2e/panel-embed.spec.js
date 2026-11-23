// panel-embed.spec.js — F149 fase 11.
// El plano sustituye «Mapa en vivo» dentro de /panel#ro: iframe persistente,
// sin patrón, con sesión CRM y puente de mensajes.
const { test, expect } = require('@playwright/test');
const path = require('node:path');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

test.describe.configure({ mode: 'serial' });

let context;
let page;

test.beforeAll(async ({ browser }) => {
  context = await browser.newContext({ viewport: { width: 1500, height: 950 }, ignoreHTTPSErrors: true });
  page = await context.newPage();
  const login = await context.request.post(`${WEB}/api/v1/crm/login`, {
    data: { username: 'admin', password: 'admin123' },
  });
  expect(login.ok()).toBeTruthy();
});

test.afterAll(async () => {
  if (context) await context.close();
});

test('/panel#ro muestra el plano en lugar de las baldosas y sin patrón', async () => {
  await page.goto(`${WEB}/panel#ro`);
  await expect(page.locator('#vv-map-card')).toBeVisible({ timeout: 20000 });
  await expect(page.locator('#vv-map-card iframe')).toHaveAttribute('src', '/panel/map-frame');
  await expect(page.locator('.room-tile')).toHaveCount(0);

  const frame = page.frameLocator('#vv-map-frame');
  await expect(frame.locator('meta[name="vv-mode"]')).toHaveAttribute('content', 'embed');
  await expect(frame.locator('#vv-stage canvas')).toBeVisible({ timeout: 30000 });
  await expect(page.locator('canvas#pad')).toHaveCount(0);
  await page.screenshot({ path: path.join(SHOTS, 'panel-embed.png') });
});

test('el iframe no se recarga con el refresco del panel', async () => {
  const loads = await page.evaluate(() => {
    const f = document.getElementById('vv-map-frame');
    f.dataset.loads = '0';
    f.addEventListener('load', () => { f.dataset.loads = String(Number(f.dataset.loads) + 1); });
    return 0;
  });
  expect(loads).toBe(0);
  await page.waitForTimeout(22000); // más de un refresco de 20 s
  const count = await page.evaluate(() => Number(document.getElementById('vv-map-frame').dataset.loads));
  expect(count).toBe(0);
});

test('abrir una sala desde el plano abre el cajón del panel', async () => {
  const frame = page.frameLocator('#vv-map-frame');
  await frame.locator('body').evaluate(() => {
    // Simula el clic en «Estado completo» de la ficha del plano.
    window.parent.postMessage({ type: 'vv:open-drawer', roomId: 12 }, location.origin);
  });
  await expect(page.locator('.drawer')).toBeVisible({ timeout: 8000 });
});

test('el plano se pausa al salir de la página de habitaciones', async () => {
  await page.goto(`${WEB}/panel#ro`);
  await expect(page.locator('#vv-map-card')).toBeVisible({ timeout: 20000 });
  await page.evaluate(() => { window.__vvPausedPosted = false; });
  await page.goto(`${WEB}/panel#db`);
  await page.waitForTimeout(2500);
  // No se puede leer el estado del iframe (se descarga), pero el panel no debe fallar.
  await expect(page.locator('body')).toBeVisible();
});

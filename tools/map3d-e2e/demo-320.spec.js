// demo-320.spec.js — F149.1 fase 17.
// `?demo=320`: habitación ocupada, iluminada y operable **sin** escrituras.
const { test, expect } = require('@playwright/test');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

test.describe.configure({ mode: 'serial' });

let context;
let page;
let writes;

test.beforeAll(async ({ browser }) => {
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  page = await context.newPage();
  writes = [];
  page.on('request', (req) => {
    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(req.method())) writes.push(req.method() + ' ' + req.url());
  });
});

test.afterAll(async () => { if (context) await context.close(); });

test('la demo entra en la planta 3 con la habitación ocupada', async () => {
  await page.goto(`${WEB}/viavalentia?demo=320`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await page.waitForTimeout(1500);
  const info = await page.evaluate(() => ({
    floor: window.__vv.floor,
    demo: window.__vv.demo(),
    visual: window.__vv.visual('320'),
    badge: !document.getElementById('vv-demo-badge').hidden,
    label: [...document.querySelectorAll('.vv-label--room')].find((e) => e.textContent === '320')?.className,
  }));
  expect(info.floor).toBe(3);
  expect(info.demo.enabled).toBe(true);
  expect(info.demo.assignment).not.toBeNull();
  expect(info.demo.view.status).toBe('OCCUPIED');
  expect(info.badge).toBe(true);
  expect(info.visual.stateName).toBe('OCUPADA');
  expect(info.visual.monigote.pos).toBe('INSIDE');
  expect(info.visual.light.on).toBe(true);
  expect(info.label).toMatch(/vv-label--occupied/);
  await page.screenshot({ path: path.join(SHOTS, 'f1491-demo-320.png') });
});

test('la ficha muestra el aviso de demostración y las acciones completas', async () => {
  await page.evaluate(() => window.__vv.openSheet('320'));
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await expect(page.locator('.vv-sheet__head h2')).toHaveText('320');
  await expect(page.locator('.vv-demo-banner')).toContainText(/demostración/i);
  await expect(page.locator('.vv-sheet [data-act="unlock"]')).toBeEnabled();
  await expect(page.locator('.vv-sheet [data-act="light"]')).toBeEnabled();
  await expect(page.locator('.vv-sheet [data-act="occupations"]')).toBeEnabled();
});

test('apagar y encender la luz es local y visible', async () => {
  await page.click('.vv-sheet [data-act="light"]');
  await page.waitForTimeout(500);
  let visual = await page.evaluate(() => window.__vv.visual('320').light);
  expect(visual.on).toBe(false);
  await expect(page.locator('.vv-toast--show')).toContainText(/Simulación/);
  await page.click('.vv-sheet [data-act="light"]');
  await page.waitForTimeout(500);
  visual = await page.evaluate(() => window.__vv.visual('320').light);
  expect(visual.on).toBe(true);
});

test('abrir la cerradura mueve la puerta y vuelve a cerrarla', async () => {
  await page.evaluate(() => window.__vv.interaction().doUnlock({ code: '320' }));
  await page.waitForTimeout(350);
  let door = await page.evaluate(() => window.__vv.visual('320').door);
  expect(door.open).toBe(true);
  await page.waitForTimeout(2000);
  door = await page.evaluate(() => window.__vv.visual('320').door);
  expect(door.open).toBe(false);
});

test('las ocupaciones demo se abren sin llamar a la API', async () => {
  await page.click('.vv-sheet [data-act="occupations"]');
  await expect(page.locator('.vv-modal--open')).toBeVisible();
  const text = await page.locator('.vv-modal__body').innerText();
  expect(text).toMatch(/OCCUPIED|ocupad/i);
  await page.keyboard.press('Escape');
});

test('la demo no ha generado ninguna escritura', async () => {
  expect(writes).toEqual([]);
});

test('sin el parámetro demo no se simula la habitación', async () => {
  await page.goto(`${WEB}/viavalentia?floor=3`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await page.waitForTimeout(1200);
  const info = await page.evaluate(() => ({
    demo: window.__vv.demo().enabled,
    badge: document.getElementById('vv-demo-badge').hidden,
  }));
  expect(info.demo).toBe(false);
  expect(info.badge).toBe(true);
});

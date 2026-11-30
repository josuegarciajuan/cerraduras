// occupations.spec.js — F149.11.
// El emergente «👥 Ocupaciones» del plano: periodo explícito (30 días por
// defecto), filtros, estados vacíos honestos y cronología en el detalle.
// Todo sobre `?demo=320`, que no hace ninguna escritura.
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
  await page.goto(`${WEB}/viavalentia?demo=320`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await page.waitForTimeout(1200);
});

test.afterAll(async () => { if (context) await context.close(); });

async function openOccupations() {
  await page.evaluate(() => window.__vv.openSheet('320'));
  await expect(page.locator('.vv-sheet--open')).toBeVisible();
  await page.click('.vv-sheet [data-act="occupations"]');
  await expect(page.locator('.vv-modal--open')).toBeVisible();
  await page.waitForSelector('.vv-occ, .vv-occ-empty');
}

test('el listado abre con un periodo explícito y muestra el historial', async () => {
  await openOccupations();
  await expect(page.locator('#vv-occ-range')).toHaveValue('30d');
  await expect(page.locator('.vv-occ')).toHaveCount(3);
  await expect(page.locator('#vv-occ-summary')).toContainText(/30 días/);
  await expect(page.locator('#vv-occ-summary')).toContainText(/3 ocupaciones/);
  // Las filas hablan en castellano, no con el código crudo.
  await expect(page.locator('.vv-occ__status').first()).toHaveText('Ocupada');
  await page.screenshot({ path: path.join(SHOTS, 'f14911-occupations-list.png') });
});

test('el selector de periodo acota el historial', async () => {
  await page.selectOption('#vv-occ-range', 'today');
  await expect(page.locator('.vv-occ')).toHaveCount(1);
  await expect(page.locator('#vv-occ-summary')).toContainText(/Hoy/);

  await page.selectOption('#vv-occ-range', '7d');
  await expect(page.locator('.vv-occ')).toHaveCount(2);

  await page.selectOption('#vv-occ-range', 'all');
  await expect(page.locator('.vv-occ')).toHaveCount(3);
});

test('los filtros de estado y de vídeo se combinan', async () => {
  await page.selectOption('#vv-occ-range', '30d');
  await page.selectOption('#vv-occ-status', 'COMPLETED');
  await expect(page.locator('.vv-occ')).toHaveCount(2);
  await expect(page.locator('.vv-occ__status').first()).toHaveText('Completada');

  await page.check('#vv-occ-video');
  await expect(page.locator('.vv-occ')).toHaveCount(2);
  await expect(page.locator('.vv-occ__video')).toHaveCount(2);

  await page.selectOption('#vv-occ-origin', 'SENSORS');
  await expect(page.locator('.vv-occ')).toHaveCount(1);

  await page.uncheck('#vv-occ-video');
  await page.selectOption('#vv-occ-status', '');
  await page.selectOption('#vv-occ-origin', '');
  await expect(page.locator('.vv-occ')).toHaveCount(3);
});

test('sin resultados explica el filtro y permite ampliar', async () => {
  await page.selectOption('#vv-occ-status', 'ENTRY_NOT_CONFIRMED');
  await expect(page.locator('.vv-occ')).toHaveCount(0);
  await expect(page.locator('.vv-occ-empty')).toContainText(/filtros/i);
  await page.click('.vv-occ-empty [data-widen]');
  await expect(page.locator('.vv-occ')).toHaveCount(3);
  await expect(page.locator('#vv-occ-range')).toHaveValue('all');
  await expect(page.locator('#vv-occ-status')).toHaveValue('');
});

test('el detalle expande la cronología dentro del emergente', async () => {
  await page.locator('.vv-occ__head').first().click();
  const body = page.locator('.vv-occ__body').first();
  await expect(body).toBeVisible();
  await expect(body).toContainText(/Credencial|Entrada|Presencia/);
  await expect(page.locator('.vv-occ__head').first()).toHaveAttribute('aria-expanded', 'true');
  await page.locator('.vv-occ__head').first().click();
  await expect(page.locator('.vv-occ__head').first()).toHaveAttribute('aria-expanded', 'false');
});

test('el emergente se cierra con Escape y no genera escrituras', async () => {
  await page.keyboard.press('Escape');
  await expect(page.locator('.vv-modal--open')).toHaveCount(0);
  expect(writes).toEqual([]);
});

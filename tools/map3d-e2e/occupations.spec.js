// occupations.spec.js — F149.11.
//
// El emergente «👥 Ocupaciones» del plano: periodo explícito (30 días por
// defecto), filtros, estados vacíos honestos, paginación y cronología con
// clips dentro del propio emergente.
//
// La API se intercepta para que la prueba no dependa de que un hueco tenga
// sala asignada ni del histórico real de la base. Así además se comprueba el
// contrato: el plano **siempre** manda `from`/`to` salvo en «Todas».
const { test, expect } = require('@playwright/test');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

const ROOM_ID = 9999;

test.describe.configure({ mode: 'serial' });

let context;
let page;
let writes;
let calls;
let failuresLeft;
let nextCursor;

function item(id, over) {
  return Object.assign({
    id: id,
    room_id: ROOM_ID,
    room_code: 'PRUEBA',
    status: 'COMPLETED',
    status_label: 'Completada',
    origin: 'CREDENTIAL',
    opened_at: '2026-11-29T09:00:00Z',
    closed_at: '2026-11-29T09:30:00Z',
    open: false,
    duration_seconds: 1800,
    participants: [{ display_label: 'Huésped' }],
    video: { state: 'SAVED', clips: 1, saved: 1 },
    attention: [],
  }, over || {});
}

function filterItems(query) {
  return [
    item(7001),
    item(7002, { status: 'OCCUPIED', status_label: 'Ocupada', closed_at: null, open: true, origin: 'SENSORS', video: { state: 'NO_CAMERA', clips: 0, saved: 0 } }),
    item(7003, { status: 'MANUALLY_CLOSED', status_label: 'Cerrada manualmente', origin: 'MANUAL' }),
  ].filter((o) => {
    if (query.get('status') && o.status !== query.get('status')) return false;
    if (query.get('origin') && o.origin !== query.get('origin')) return false;
    if (query.get('with_video') === '1' && !(o.video && o.video.saved > 0)) return false;
    return true;
  });
}

test.beforeAll(async ({ browser }) => {
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  page = await context.newPage();
  writes = [];
  calls = [];
  failuresLeft = 0;
  nextCursor = null;

  page.on('request', (req) => {
    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(req.method())) writes.push(req.method() + ' ' + req.url());
  });

  await page.route(`**/api/v1/rooms/${ROOM_ID}/occupations*`, async (route) => {
    const url = new URL(route.request().url());
    calls.push(url.searchParams.toString());
    if (failuresLeft > 0) {
      failuresLeft--;
      await route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ error: { code: 'boom', message: 'fallo simulado' } }) });
      return;
    }
    const rows = filterItems(url.searchParams);
    const cursor = url.searchParams.get('cursor');
    let next = null;
    if (nextCursor && !cursor) {
      next = nextCursor;
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ room_id: ROOM_ID, items: rows.slice(0, 2), next_cursor: next, server_ts: '2026-11-30T12:00:00Z' }),
      });
      return;
    }
    const pageRows = cursor ? [item(7004, { opened_at: '2026-11-20T08:00:00Z' })] : rows;
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ room_id: ROOM_ID, items: pageRows, next_cursor: null, server_ts: '2026-11-30T12:00:00Z' }),
    });
  });

  await page.route('**/api/v1/room-occupations/*', async (route) => {
    const id = route.request().url().split('/').pop();
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        occupation: {
          id: Number(id),
          status: 'COMPLETED',
          status_label: 'Completada',
          origin: 'CREDENTIAL',
          duration_seconds: 1800,
          participants: [{ display_label: 'Huésped' }],
          events: [
            { event_type: 'CREDENTIAL_ACCEPTED', occurred_at: '2026-11-29T09:00:00Z', clips: [] },
            { event_type: 'DOOR_OPENED', occurred_at: '2026-11-29T09:00:02Z', clips: [] },
            { event_type: 'DOOR_CLOSED', occurred_at: '2026-11-29T09:00:09Z', clips: [] },
            {
              event_type: 'ENTRY_CONFIRMED',
              direction: 'ENTRY',
              occurred_at: '2026-11-29T09:00:05Z',
              clips: [{ id: 1, camera_label: 'CH 01', duration_s: 15, video_url: '/api/v1/hotel-camera-clips/1/video', poster_url: null }],
            },
            // F200: dos reportes idénticos consecutivos se muestran en una fila.
            { event_type: 'PRESENCE_CONFIRMED', direction: 'ENTRY', confidence: 'HIGH', occurred_at: '2026-11-29T09:00:06Z', clips: [] },
            { event_type: 'PRESENCE_CONFIRMED', direction: 'ENTRY', confidence: 'HIGH', occurred_at: '2026-11-29T09:20:00Z', clips: [] },
            { event_type: 'VACANCY_CONFIRMED', occurred_at: '2026-11-29T09:30:00Z', clips: [] },
          ],
          legacy_events: [
            { id: 90, event_type: 'ENTRY', trigger: 'ENTRY', occurred_at: '2026-11-29T09:00:01Z', clips: [] },
          ],
        },
        server_ts: '2026-11-30T12:00:00Z',
      }),
    });
  });

  await page.goto(`${WEB}/viavalentia?floor=2`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
  await page.waitForTimeout(800);
});

test.afterAll(async () => { if (context) await context.close(); });

async function openOccupations() {
  await page.evaluate((id) => window.__vv.interaction().openOccupations(id, 'PRUEBA'), ROOM_ID);
  await expect(page.locator('.vv-modal--open')).toBeVisible();
  await page.waitForSelector('.vv-occ, .vv-occ-empty, .vv-occ-error');
}

test('el listado envía siempre un periodo y pinta el historial', async () => {
  await openOccupations();
  const q = new URLSearchParams(calls[calls.length - 1]);
  expect(q.get('from')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  expect(q.get('to')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  expect(q.get('limit')).toBe('20');
  expect(q.has('status')).toBe(false);

  await expect(page.locator('#vv-occ-range')).toHaveValue('30d');
  await expect(page.locator('.vv-occ')).toHaveCount(3);
  await expect(page.locator('#vv-occ-summary')).toContainText(/30 días/);
  await expect(page.locator('#vv-occ-summary')).toContainText(/3 ocupaciones/);
  // Etiqueta del servidor, no el código crudo.
  await expect(page.locator('.vv-occ__status').first()).toHaveText('Completada');
  await expect(page.locator('.vv-occ__meta').first()).toContainText(/Credencial/);
  await expect(page.locator('.vv-occ__meta').first()).toContainText(/30 min/);
  await page.screenshot({ path: path.join(SHOTS, 'f14911-occupations-list.png') });
});

test('el selector de periodo acota y «Todas» no manda fechas', async () => {
  await page.selectOption('#vv-occ-range', 'today');
  await expect(page.locator('.vv-occ')).toHaveCount(3);
  let q = new URLSearchParams(calls[calls.length - 1]);
  expect(q.get('from')).toBe(q.get('to'));

  await page.selectOption('#vv-occ-range', '7d');
  q = new URLSearchParams(calls[calls.length - 1]);
  const from = new Date(q.get('from') + 'T00:00:00Z');
  const to = new Date(q.get('to') + 'T00:00:00Z');
  expect(Math.round((to - from) / 86400000)).toBe(6);

  await page.selectOption('#vv-occ-range', 'all');
  q = new URLSearchParams(calls[calls.length - 1]);
  expect(q.has('from')).toBe(false);
  expect(q.has('to')).toBe(false);
  expect(q.get('limit')).toBe('20');
});

test('los filtros de estado, origen y vídeo viajan en la query', async () => {
  await page.selectOption('#vv-occ-range', '30d');
  await page.selectOption('#vv-occ-status', 'COMPLETED');
  await expect(page.locator('.vv-occ')).toHaveCount(1);
  let q = new URLSearchParams(calls[calls.length - 1]);
  expect(q.get('status')).toBe('COMPLETED');

  await page.check('#vv-occ-video');
  await expect(page.locator('.vv-occ')).toHaveCount(1);
  await expect(page.locator('.vv-occ__video')).toHaveCount(1);
  q = new URLSearchParams(calls[calls.length - 1]);
  expect(q.get('with_video')).toBe('1');

  await page.selectOption('#vv-occ-status', '');
  await page.uncheck('#vv-occ-video');
  await page.selectOption('#vv-occ-origin', 'SENSORS');
  await expect(page.locator('.vv-occ')).toHaveCount(1);
  await expect(page.locator('.vv-occ__status')).toHaveText('Ocupada');
  q = new URLSearchParams(calls[calls.length - 1]);
  expect(q.get('origin')).toBe('SENSORS');
  expect(q.has('with_video')).toBe(false);
  expect(q.has('status')).toBe(false);
});

test('sin resultados explica el filtro y permite ampliar', async () => {
  await page.selectOption('#vv-occ-origin', '');
  await page.selectOption('#vv-occ-status', 'ENTRY_NOT_CONFIRMED');
  await expect(page.locator('.vv-occ')).toHaveCount(0);
  await expect(page.locator('.vv-occ-empty')).toContainText(/filtros/i);
  await page.click('.vv-occ-empty [data-widen]');
  await expect(page.locator('#vv-occ-range')).toHaveValue('all');
  await expect(page.locator('#vv-occ-status')).toHaveValue('');
  await expect(page.locator('.vv-occ')).toHaveCount(3);
});

test('«Cargar más» pagina con el cursor sin rehacer lo visible', async () => {
  nextCursor = 'page-2';
  await page.selectOption('#vv-occ-range', '30d');
  await expect(page.locator('.vv-occ')).toHaveCount(2);
  await expect(page.locator('#vv-occ-more')).toBeVisible();
  await page.click('#vv-occ-more');
  await expect(page.locator('.vv-occ')).toHaveCount(3);
  const q = new URLSearchParams(calls[calls.length - 1]);
  expect(q.get('cursor')).toBe('page-2');
  await expect(page.locator('#vv-occ-more')).toBeHidden();
  nextCursor = null;
});

test('el detalle expande la cronología y reproduce los clips dentro', async () => {
  await page.selectOption('#vv-occ-range', '30d');
  await expect(page.locator('.vv-occ').first()).toBeVisible();
  await page.locator('.vv-occ__head').first().click();
  const body = page.locator('.vv-occ__body').first();
  await expect(body).toBeVisible();
  await expect(body).toContainText(/Credencial aceptada/);
  // F199: el evento de puerta declara su estado físico, no una dirección inventada.
  await expect(body).toContainText(/Puerta abierta/);
  await expect(body).toContainText(/Puerta cerrada/);
  await expect(body).toContainText(/Entrada confirmada/);
  // F200: dos reportes idénticos consecutivos ocupan una sola fila con su rango.
  await expect(body).toContainText(/Presencia confirmada · entrada · 2 veces/);
  await expect(body.locator('.vv-ev--group')).toHaveCount(1);
  const grouped = body.locator('.vv-ev--group').first();
  await expect(grouped).toContainText(/\d{2}\/\d{2}\/\d{4} \d{2}:\d{2} → \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}/);
  await expect(body).toContainText(/anteriores al agrupado/);
  const video = body.locator('video');
  await expect(video).toHaveCount(1);
  await expect(video).toHaveAttribute('src', /hotel-camera-clips\/1\/video/);
  await expect(page.locator('.vv-occ__head').first()).toHaveAttribute('aria-expanded', 'true');
  await page.locator('.vv-occ__head').first().click();
  await expect(page.locator('.vv-occ__head').first()).toHaveAttribute('aria-expanded', 'false');
});

test('un error muestra el motivo y permite reintentar', async () => {
  failuresLeft = 1;
  await page.selectOption('#vv-occ-range', '7d');
  await expect(page.locator('.vv-occ-error')).toBeVisible();
  await expect(page.locator('.vv-occ-error')).toContainText(/fallo simulado|No se pudieron/);
  await page.click('.vv-occ-error [data-retry]');
  await expect(page.locator('.vv-occ')).toHaveCount(3);
});

test('el emergente se cierra con Escape y no genera escrituras', async () => {
  await page.keyboard.press('Escape');
  await expect(page.locator('.vv-modal--open')).toHaveCount(0);
  expect(writes).toEqual([]);
});

// access.spec.js — F149 fase 5.
// Comprueba el acceso: patrón sin sesión, página con sesión de gate y embebido
// con sesión CRM (sin patrón).
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';

function gateSession() {
  return execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`], { encoding: 'utf8' }).trim();
}

test.describe('acceso al plano', () => {
  test('sin sesión de gate se muestra el patrón y nunca la página', async ({ page }) => {
    await page.goto(`${WEB}/viavalentia`);
    await expect(page.locator('canvas#pad')).toBeVisible();
    await expect(page.locator('meta[name="vv-mode"]')).toHaveCount(0);
  });

  test('con sesión de gate se sirve el plano en modo standalone', async ({ context, page }) => {
    const token = gateSession();
    await context.addCookies([
      { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
    ]);
    const errors = [];
    page.on('pageerror', (e) => errors.push(String(e)));
    await page.goto(`${WEB}/viavalentia`);
    await expect(page.locator('meta[name="vv-mode"]')).toHaveAttribute('content', 'standalone');
    await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
    await expect(page.locator('#vv-status')).toContainText(/Planta \d|No se pudo/i, { timeout: 15000 });
    expect(errors).toEqual([]);
    const csrf = await page.locator('meta[name="vv-csrf"]').getAttribute('content');
    expect(csrf).toHaveLength(32);
  });

  test('el embebido del panel usa la sesión CRM y no muestra el patrón', async ({ context, page }) => {
    const login = await context.request.post(`${WEB}/api/v1/crm/login`, {
      data: { username: 'admin', password: 'admin123' },
    });
    expect(login.ok()).toBeTruthy();
    await page.goto(`${WEB}/panel/map-frame`);
    await expect(page.locator('meta[name="vv-mode"]')).toHaveAttribute('content', 'embed');
    await expect(page.locator('canvas#pad')).toHaveCount(0);
  });

  test('el puerto interno no entrega la página sin el token del gate', async ({ request }) => {
    const res = await request.get('http://127.0.0.1:8080/viavalentia', {
      headers: { 'X-VV-Gate-Token': 'falso' },
      failOnStatusCode: false,
    });
    expect(res.status()).toBe(403);
  });
});

// editor.spec.js — F149 fase 10.
// Editor de posiciones: asignar, liberar, publicar con revisión, conflicto 409,
// validación de tipo y sincronización de vínculos.
const { test, expect } = require('@playwright/test');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const WEB = process.env.F149_WEB_BASE || 'https://cerraduras.duckdns.org';
const GATE_DIR = process.env.VV_GATE_DIR || '/root/viavalentia-gate';
const API_DIR = path.resolve(__dirname, '../../api');
const SHOTS = process.env.F149_SHOTS || '/tmp/f149-shots';

const LAYOUT = 't149ed';
const PREFIX = 'T149ED-';

function php(code) {
  return execFileSync('php', ['-r', code], { cwd: API_DIR, encoding: 'utf8' });
}

function setupLayout() {
  php(`
require "src/Support/Autoload.php"; App\\Support\\Config::load(".env");
$pdo = App\\Infrastructure\\Db\\PdoFactory::make();
$pdo->exec("DELETE FROM map_assignment_history WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='${LAYOUT}')");
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='${LAYOUT}')");
$pdo->exec("DELETE FROM map_layouts WHERE code='${LAYOUT}'");
$pdo->exec("DELETE FROM rooms WHERE code LIKE '${PREFIX}%'");
$type = (int) $pdo->query("SELECT id FROM room_types WHERE code='STANDARD' LIMIT 1")->fetchColumn();
foreach (['H01','H02'] as $i => $slot) {
    $code = '${PREFIX}' . (10 + $i);
    $pdo->prepare("INSERT INTO rooms (code, room_type_id, status, floor) VALUES (:c, :t, 'FREE', 2)")
        ->execute([':c' => $code, ':t' => $type]);
}
$pdo->exec("INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
            VALUES ('${LAYOUT}', 'Editor F149', 'viavalentia.v1.json', 1, REPEAT('e', 64), 0)");
echo "ok\\n";
`);
}

function teardownLayout() {
  php(`
require "src/Support/Autoload.php"; App\\Support\\Config::load(".env");
$pdo = App\\Infrastructure\\Db\\PdoFactory::make();
$pdo->exec("DELETE FROM map_assignment_history WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='${LAYOUT}')");
$pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='${LAYOUT}')");
$pdo->exec("DELETE FROM map_layouts WHERE code='${LAYOUT}'");
$pdo->exec("DELETE FROM rooms WHERE code LIKE '${PREFIX}%'");
echo "ok\\n";
`);
}

function layoutState() {
  return php(`
require "src/Support/Autoload.php"; App\\Support\\Config::load(".env");
$pdo = App\\Infrastructure\\Db\\PdoFactory::make();
$rev = (int) $pdo->query("SELECT revision FROM map_layouts WHERE code='${LAYOUT}'")->fetchColumn();
$rows = $pdo->query("SELECT a.slot_key, r.code FROM map_slot_assignments a
  JOIN map_layouts l ON l.id=a.layout_id LEFT JOIN rooms r ON r.id=a.room_id
  WHERE l.code='${LAYOUT}'")->fetchAll(PDO::FETCH_KEY_PAIR);
echo json_encode(['revision' => $rev, 'slots' => $rows]);
`);
}

test.describe.configure({ mode: 'serial' });

let context;
let page;

test.beforeAll(async ({ browser }) => {
  setupLayout();
  // El editor exige el rol de edición: con viewer no se crea `window.__vv.editor`.
  const token = execFileSync('node', [`${GATE_DIR}/bin/test-issue.js`, '--role=editor'], { encoding: 'utf8' }).trim();
  context = await browser.newContext({ viewport: { width: 1400, height: 900 }, ignoreHTTPSErrors: true });
  await context.addCookies([
    { name: 'vv_session', value: token, domain: new URL(WEB).hostname, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' },
  ]);
  page = await context.newPage();
  page.on('dialog', (d) => d.accept());
  await page.goto(`${WEB}/viavalentia?floor=2&layout=${LAYOUT}`);
  await page.waitForFunction(() => window.__vv && window.__vv.ready === true, null, { timeout: 30000 });
});

test.afterAll(async () => {
  try { teardownLayout(); } catch (e) { /* ignore */ }
  if (context) await context.close();
});

test('el editor abre con las posiciones y la bandeja', async () => {
  await page.evaluate(() => window.__vv.editor().open());
  await expect(page.locator('.vv-editor--open')).toBeVisible();
  await expect(page.locator('.vv-slot')).toHaveCount(25); // 20 salas + 5 cámaras
  await expect(page.locator('.vv-tray-list li[draggable]').first()).toBeVisible();
  await page.screenshot({ path: path.join(SHOTS, 'editor-open.png') });
});

test('asignar una sala a un hueco crea un cambio pendiente', async () => {
  await page.locator('[data-pick="H01"]').click();
  await page.locator('.vv-tray-list li[data-room]').first().click();
  await expect(page.locator('.vv-slot.is-changed')).toHaveCount(1);
  await expect(page.locator('[data-publish]')).toContainText('(1)');
});

test('una posición de cámara rechaza una sala', async () => {
  await page.locator('[data-pick="C1"]').click();
  await page.locator('.vv-tray-list li[data-room]').first().click();
  await expect(page.locator('.vv-toast')).toContainText(/admite una cámara/i);
  await expect(page.locator('[data-publish]')).toContainText('(1)');
});

test('deshacer y rehacer el borrador', async () => {
  await page.locator('[data-undo]').click();
  await expect(page.locator('.vv-slot.is-changed')).toHaveCount(0);
  await page.locator('[data-redo]').click();
  await expect(page.locator('.vv-slot.is-changed')).toHaveCount(1);
});

test('publicar guarda la asignación y sube la revisión', async () => {
  await page.locator('[data-publish]').click();
  await page.waitForFunction(() => {
    const toast = document.querySelector('.vv-toast');
    return toast && /publicado/i.test(toast.textContent || '');
  }, null, { timeout: 10000 });
  const state = JSON.parse(layoutState());
  expect(state.revision).toBe(1);
  expect(Object.keys(state.slots)).toContain('H01');
});

test('liberar un hueco y publicar', async () => {
  await page.evaluate(() => window.__vv.editor().open());
  await page.locator('[data-free="H01"]').click();
  await expect(page.locator('.vv-slot.is-changed')).toHaveCount(1);
  await page.locator('[data-publish]').click();
  await page.waitForFunction(() => {
    const toast = document.querySelector('.vv-toast');
    return toast && /publicado/i.test(toast.textContent || '');
  }, null, { timeout: 10000 });
  const state = JSON.parse(layoutState());
  expect(state.revision).toBe(2);
  expect(Object.keys(state.slots)).not.toContain('H01');
});

test('un conflicto 409 recarga y conserva el borrador', async () => {
  await page.evaluate(() => window.__vv.editor().open());
  await page.locator('[data-pick="H02"]').click();
  await page.locator('.vv-tray-list li[data-room]').last().click();
  await expect(page.locator('.vv-slot.is-changed')).toHaveCount(1);

  // Otra persona publica primero (sube la revisión por detrás).
  php(`
require "src/Support/Autoload.php"; App\\Support\\Config::load(".env");
$pdo = App\\Infrastructure\\Db\\PdoFactory::make();
$pdo->exec("UPDATE map_layouts SET revision = revision + 1 WHERE code='${LAYOUT}'");
echo "ok\\n";
`);

  await page.locator('[data-publish]').click();
  await expect(page.locator('.vv-toast')).toContainText(/otra persona|cambios/i, { timeout: 10000 });
  const rev = JSON.parse(layoutState()).revision;
  expect(rev).toBe(3);
  // El borrador sigue vivo con la revisión nueva.
  await expect(page.locator('[data-publish]')).toContainText('(1)');
});

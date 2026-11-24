/**
 * viavalentia-gate-roles.test.js — F149.5
 *
 * Comprueba la decisión de rol del gate (`ops/viavalentia-gate/lib/roles.js`)
 * y los patrones de sesión: el rol solo puede venir del gate, nunca del
 * navegador, y un patrón compartido degrada a solo lectura.
 *
 * Run: node tests/Unit/viavalentia-gate-roles.test.js
 */

const assert = require('assert');
const path = require('path');

const roles = require(path.join(__dirname, '..', '..', '..', 'ops', 'viavalentia-gate', 'lib', 'roles.js'));

let passed = 0;
let failed = 0;

function check(cond, msg) {
  if (cond) {
    passed++;
    console.log('  ✅ ' + msg);
  } else {
    failed++;
    console.log('  ❌ ' + msg);
  }
}

console.log('viavalentia-gate-roles.test.js (F149.5)');
console.log('='.repeat(60) + '\n');

// ── normalizeRole ────────────────────────────────────────────────────
check(roles.normalizeRole('editor') === 'editor', 'editor se conserva');
check(roles.normalizeRole('viewer') === 'viewer', 'viewer se conserva');
check(roles.normalizeRole('admin') === 'viewer', 'un rol desconocido degrada a viewer');
check(roles.normalizeRole(undefined) === 'viewer', 'undefined degrada a viewer');
check(roles.normalizeRole(null) === 'viewer', 'null degrada a viewer');

// ── resolveRole ──────────────────────────────────────────────────────
check(
  roles.resolveRole({ viewerMatched: true, editorMatched: false, editorConfigured: true }) === 'viewer',
  'patrón de solo lectura → viewer'
);
check(
  roles.resolveRole({ viewerMatched: false, editorMatched: true, editorConfigured: true }) === 'editor',
  'patrón de edición → editor'
);
check(
  roles.resolveRole({ viewerMatched: true, editorMatched: true, editorConfigured: true }) === 'viewer',
  'el mismo patrón para ambos roles → viewer (nunca edición por accidente)'
);
check(
  roles.resolveRole({ viewerMatched: false, editorMatched: true, editorConfigured: false }) === 'viewer',
  'sin hash de editor configurado no hay editor'
);
check(
  roles.resolveRole({ viewerMatched: false, editorMatched: false, editorConfigured: true }) === 'viewer',
  'ningún patrón coincide → viewer (el llamador responde 401)'
);

// ── Contrato del gate: rol derivado de la cookie, cabecera saneada ───
const fs = require('fs');
const server = fs.readFileSync(
  path.join(__dirname, '..', '..', '..', 'ops', 'viavalentia-gate', 'server.js'),
  'utf8'
);
check(server.includes("delete req.headers['x-vv-gate-role']"), 'borra la cabecera de rol del cliente');
check(server.includes("proxyReq.setHeader('X-VV-Gate-Role'"), 'el gate añade su propio rol al proxy');
check(server.includes('roles.resolveRole('), 'el rol se resuelve con la función pura');
check(server.includes('session.issue(GATE_SECRET, SESSION_TTL_DAYS, { role })'), 'la cookie lleva el rol');
check(server.includes("res.cookie('map_session', ''"), 'al entrar o salir se invalida la sesión del mapa');
check(server.includes("app.post('/__gate/logout'"), 'existe cierre de sesión');

// ── La página solo crea el editor si el servidor lo permite ──────────
const main = fs.readFileSync(
  path.join(__dirname, '..', '..', 'public', 'assets', 'viavalentia', 'js', 'main.js'),
  'utf8'
);
check(main.includes("name=\"vv-can-edit\""), 'main.js lee la capacidad de edición');
check(/if \(VVDrafts && canEdit\)/.test(main), 'el editor no se crea sin canEdit');
check(main.includes("fetch('/__gate/logout'"), 'el botón Salir cierra la sesión del gate');
check(/if \(mode !== 'embed'\)/.test(main), 'Salir solo se ofrece en el acceso independiente');

const html = fs.readFileSync(
  path.join(__dirname, '..', '..', 'public', 'viavalentia', 'index.html'),
  'utf8'
);
check(html.includes('{{VV_ROLE}}'), 'la plantilla declara el rol');
check(html.includes('{{VV_CAN_EDIT}}'), 'la plantilla declara la capacidad de edición');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

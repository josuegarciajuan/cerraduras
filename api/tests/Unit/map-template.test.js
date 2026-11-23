/**
 * map-template.test.js — F149 / RF-573.
 *
 * Paridad del validador de la plantilla entre PHP y JS:
 *   - la plantilla real es válida en ambos;
 *   - las 6 plantillas rotas producen exactamente los mismos códigos y rutas.
 *
 * Run: node tests/Unit/map-template.test.js
 */
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

const ROOT = path.resolve(__dirname, '../..');
const VV = require(path.join(ROOT, 'public/assets/viavalentia/js/model/template.js'));

const TEMPLATE = path.join(ROOT, 'config/map/viavalentia.v1.json');
const PHP = path.join(ROOT, 'bin/map-template-check.php');

let passed = 0;
let failed = 0;

function pass(msg) {
  passed++;
  console.log('  ✅ ' + msg);
}

function fail(msg, detail) {
  failed++;
  console.log('  ❌ ' + msg + (detail ? ' — ' + detail : ''));
}

function check(cond, msg, detail) {
  cond ? pass(msg) : fail(msg, detail);
}

function loadJson(file) {
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

function phpValidate(file) {
  try {
    const out = execFileSync('php', [PHP, '--json', file], { encoding: 'utf8' });
    return JSON.parse(out);
  } catch (e) {
    // exit 1 = plantilla inválida, pero la salida JSON es válida
    if (e.stdout) {
      return JSON.parse(e.stdout);
    }
    throw e;
  }
}

function signature(errors) {
  return errors
    .map((e) => `${e.code}@${e.path}`)
    .sort()
    .join('|');
}

function tmpTemplate(name, mutate) {
  const data = loadJson(TEMPLATE);
  mutate(data);
  const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'f149-')), name + '.json');
  fs.writeFileSync(file, JSON.stringify(data, null, 2));
  return file;
}

console.log('map-template.test.js (F149 / RF-573)');
console.log('='.repeat(60) + '\n');

// ── Plantilla real ───────────────────────────────────────────────────
const real = loadJson(TEMPLATE);
const jsErrors = VV.validate(real);
check(jsErrors.length === 0, 'JS: la plantilla real es válida', signature(jsErrors));

const phpReal = phpValidate(TEMPLATE);
check(phpReal.ok === true && phpReal.errors.length === 0, 'PHP: la plantilla real es válida', signature(phpReal.errors || []));
check(phpReal.sha256 && phpReal.sha256.length === 64, 'PHP: sha256 de la plantilla');
check(phpReal.version === real.version, 'PHP: versión de la plantilla');

// Estructura mínima del contrato de datos.
check(real.room_slots.length === 20, 'plantilla: 20 posiciones de habitación');
check(real.camera_slots.length === 5, 'plantilla: 5 posiciones de cámara');
check(real.floors.length === 3, 'plantilla: 3 plantas');
check(real.floors.filter((f) => f.center === 'atrium').length === 2, 'plantilla: plantas 3 y 4 con atrio');
check(
  Object.keys(real.camera_channels).sort().join(',') === '2,3,4',
  'plantilla: canales por planta 2,3,4'
);

// Coberturas: todas las habitaciones con al menos una cámara.
const covered = new Set();
const perFloorCoverage = { direct: 0, pillar: 0, corridor: 0 };
real.camera_slots.forEach((c) => c.covers.forEach((cv) => {
  covered.add(cv.slot);
  perFloorCoverage[cv.coverage] = (perFloorCoverage[cv.coverage] || 0) + 1;
}));
check(covered.size === 20, 'plantilla: las 20 habitaciones están cubiertas');
check(perFloorCoverage.direct === 27, 'plantilla: 27 coberturas directas por planta', JSON.stringify(perFloorCoverage));
check(perFloorCoverage.pillar === 4, 'plantilla: 4 detrás de pilar por planta', JSON.stringify(perFloorCoverage));
check(perFloorCoverage.corridor === 4, 'plantilla: 4 de fondo de pasillo por planta', JSON.stringify(perFloorCoverage));
check(
  Object.values(perFloorCoverage).reduce((a, b) => a + b, 0) === 35,
  'plantilla: 35 vínculos por planta (105 en total)'
);

// Cada planta usa canales distintos.
const allChannels = new Set();
let channelDup = false;
Object.values(real.camera_channels).forEach((map) => {
  Object.values(map).forEach((ch) => {
    if (allChannels.has(ch)) channelDup = true;
    allChannels.add(ch);
  });
});
check(!channelDup && allChannels.size === 15, 'plantilla: 15 canales distintos');

// ── Casos rotos ──────────────────────────────────────────────────────
const cases = [
  ['slot_duplicado', 'H duplicada', (d) => { d.room_slots[1].key = d.room_slots[0].key; }, 'slot_duplicated'],
  ['t_fuera_de_rango', 't fuera de (0,1)', (d) => { d.room_slots[2].t = 1.4; }, 'slot_t_invalid'],
  ['habitacion_sin_cobertura', 'habitación sin cámara', (d) => {
    d.camera_slots.forEach((c) => { c.covers = c.covers.filter((cv) => cv.slot !== 'H09'); });
  }, 'room_not_covered'],
  ['puerta_sobre_pilar', 'puerta sobre pilar', (d) => { d.pillars[0].t = d.room_slots[3].t + 0.005; }, 'door_pillar_overlap'],
  ['canal_ausente', 'canal ausente', (d) => { delete d.camera_channels['3'].C5; }, 'channel_missing'],
  ['objetivo_fuera', 'objetivo fuera del plano', (d) => { d.camera_slots[2].target = { x: 99, y: 1, z: 7 }; }, 'camera_target_outside'],
  ['objetivo_invalido', 'objetivo con coordenadas no numéricas', (d) => { d.camera_slots[2].target = { x: 'a', y: 1, z: 7 }; }, 'camera_target_invalid'],
  ['objetivo_sobre_camara', 'objetivo sobre la propia cámara', (d) => {
    const c = d.camera_slots[2];
    c.target = { x: c.x, y: 1, z: c.z };
  }, 'camera_target_self'],
  ['atrio_sin_barandilla', 'atrio sin barandilla', (d) => { d.furniture.atrium_edge = []; }, 'atrium_without_railing'],
];

cases.forEach(([name, label, mutate, expectedCode]) => {
  const file = tmpTemplate(name, mutate);
  const js = VV.validate(loadJson(file));
  const php = phpValidate(file);
  const sigJs = signature(js);
  const sigPhp = signature(php.errors || []);
  check(js.some((e) => e.code === expectedCode), `JS detecta ${label} (${expectedCode})`, sigJs);
  check(php.ok === false, `PHP rechaza ${label}`, sigPhp || 'ok=true');
  check(sigJs === sigPhp, `paridad PHP⇄JS en ${label}`, `JS[${sigJs}] PHP[${sigPhp}]`);
});

// ── Paridad de la plantilla real ─────────────────────────────────────
check(signature(jsErrors) === signature(phpReal.errors || []), 'paridad PHP⇄JS en la plantilla real');

// ── Helpers de geometría ─────────────────────────────────────────────
const d = VV.dimensions(real);
check(d.length === 28 && d.width === 14, 'dimensiones base 28 × 14 m');
check(Math.abs(VV.alongWall(d, 'A', 0.5) - 14) < 1e-9, 'alongWall A usa la longitud');
check(Math.abs(VV.alongWall(d, 'E', 0.5) - 7) < 1e-9, 'alongWall E usa la anchura');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

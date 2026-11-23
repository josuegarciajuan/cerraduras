/**
 * map-geometry.test.js — F149 / RF-573, RF-577 (fase 6).
 *
 * Geometría pura: muros con huecos, puertas, pilares, atrio, cámaras y la
 * cobertura declarada. Sin navegador ni Three.js.
 *
 * Run: node tests/Unit/map-geometry.test.js
 */
'use strict';

const path = require('path');
const G = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/model/geometry.js'));
const TEMPLATE = require(path.resolve(__dirname, '../../config/map/viavalentia.v1.json'));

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

console.log('map-geometry.test.js (F149 / RF-573, RF-577)');
console.log('='.repeat(60) + '\n');

const floors = G.build(TEMPLATE);
const dims = TEMPLATE.dimensions;

// ── Plantas ───────────────────────────────────────────────────────────
check(floors.length === 3, '3 plantas');
check(floors.map((f) => f.floor).join(',') === '2,3,4', 'plantas 2, 3 y 4');
check(floors[0].center === 'lobby', 'la planta 2 es el lobby');
check(floors[1].center === 'atrium' && floors[2].center === 'atrium', 'las plantas 3 y 4 son atrio');

// ── Puertas ───────────────────────────────────────────────────────────
floors.forEach((floor) => {
  check(floor.rooms.length === 20, `P${floor.floor}: 20 puertas`);
  const codes = floor.rooms.map((r) => r.code);
  check(new Set(codes).size === 20, `P${floor.floor}: códigos únicos`);
  check(codes.every((c) => c.startsWith(String(floor.floor))), `P${floor.floor}: prefijo de planta`);
  const widths = floor.rooms.map((r) => r.door.width);
  check(widths.every((w) => Math.abs(w - dims.door_width) < 1e-9), `P${floor.floor}: todas las puertas del mismo ancho`);

  // Cada puerta está sobre su muro.
  floor.rooms.forEach((r) => {
    const onWall =
      (r.wall === 'A' && Math.abs(r.door.z - 0) < 1e-6) ||
      (r.wall === 'B' && Math.abs(r.door.z - dims.width) < 1e-6) ||
      (r.wall === 'E' && Math.abs(r.door.x - 0) < 1e-6) ||
      (r.wall === 'S' && Math.abs(r.door.x - dims.length) < 1e-6);
    if (!onWall) fail(`P${floor.floor}: ${r.code} no está sobre su muro`);
  });
  check(true, `P${floor.floor}: puertas sobre el muro correcto`);

  // Normales hacia el pasillo.
  const normalsOk = floor.rooms.every((r) =>
    (r.wall === 'A' && r.door.nz === 1) ||
    (r.wall === 'B' && r.door.nz === -1) ||
    (r.wall === 'E' && r.door.nx === 1) ||
    (r.wall === 'S' && r.door.nx === -1));
  check(normalsOk, `P${floor.floor}: normales de puerta hacia el pasillo`);

  // Sin solapes entre puertas del mismo muro.
  ['A', 'B', 'E', 'S'].forEach((wall) => {
    const doors = floor.rooms.filter((r) => r.wall === wall)
      .map((r) => (wall === 'A' || wall === 'B' ? r.door.x : r.door.z))
      .sort((a, b) => a - b);
    let overlap = false;
    for (let i = 1; i < doors.length; i++) {
      if (doors[i] - doors[i - 1] < dims.door_width - 1e-6) overlap = true;
    }
    check(!overlap, `P${floor.floor}: muro ${wall} sin puertas solapadas`);
  });
});

// ── Muros con huecos ──────────────────────────────────────────────────
floors.forEach((floor) => {
  check(floor.walls.length >= 4, `P${floor.floor}: segmentos de muro calculados`, String(floor.walls.length));
  const lengths = floor.walls.reduce((acc, w) => acc + w.length, 0);
  const expected = dims.length * 2 + dims.width * 2 - 20 * dims.door_width;
  check(Math.abs(lengths - expected) < 0.5, `P${floor.floor}: longitud de muro total descontando puertas`, `${lengths.toFixed(2)} vs ${expected.toFixed(2)}`);
  check(floor.walls.every((w) => w.length > 0), `P${floor.floor}: sin segmentos de longitud 0`);
});

// ── Pilares ───────────────────────────────────────────────────────────
check(TEMPLATE.pillars.length === 4, '4 pilares por planta');
floors.forEach((floor) => {
  check(floor.pillars.length === 4, `P${floor.floor}: 4 pilares en la geometría`);
  // Cada pilar queda entre dos puertas (sin pisarlas).
  floor.pillars.forEach((p) => {
    const wall = p.z === 0 ? 'A' : (Math.abs(p.z - dims.width) < 1e-6 ? 'B' : null);
    if (!wall) return;
    const doors = floor.rooms.filter((r) => r.wall === wall).map((r) => r.door.x);
    const minDist = Math.min(...doors.map((x) => Math.abs(x - p.x)));
    check(minDist > dims.door_width / 2, `P${floor.floor}: ${p.id} no pisa ninguna puerta`, minDist.toFixed(2));
  });
});

// ── Atrio ─────────────────────────────────────────────────────────────
check(floors[0].atrium === null, 'la planta 2 no tiene atrio');
check(floors[1].atrium !== null && floors[2].atrium !== null, 'las plantas 3 y 4 tienen atrio');
check(floors[1].railings.length === 4, 'el atrio tiene 4 lados de barandilla');
const a = floors[1].atrium;
check(a.x1 > a.x0 && a.z1 > a.z0, 'el atrio tiene área');
check(a.x0 > floors[1].core.x1 && a.x1 < floors[1].service.x0, 'el atrio queda entre el núcleo y el servicio');
check(floors[0].railings.length === 0, 'el lobby no tiene barandilla');

// ── Núcleo y servicio ─────────────────────────────────────────────────
floors.forEach((floor) => {
  check(floor.coreDoors.length === 2, `P${floor.floor}: 2 puertas de ascensor`);
  floor.coreDoors.forEach((d) => {
    check(d.z > floor.core.z0 && d.z < floor.core.z1, `P${floor.floor}: ${d.id} dentro del núcleo`);
  });
  check(floor.service.x1 <= dims.length + 1e-6 && floor.service.z1 <= dims.width + 1e-6, `P${floor.floor}: servicio dentro del plano`);
});

// ── Cámaras y cobertura ───────────────────────────────────────────────
floors.forEach((floor) => {
  check(floor.cameras.length === 5, `P${floor.floor}: 5 cámaras`);
  check(floor.cameras.every((c) => c.channel), `P${floor.floor}: cada cámara tiene canal`);
  check(floor.cameras.every((c) => c.y > 1.5 && c.y < dims.height + 0.5), `P${floor.floor}: cámaras a altura de techo`);
  const report = G.coverageReport(floor);
  check(report.length === 35, `P${floor.floor}: 35 coberturas declaradas`);
  const bad = report.filter((r) => !r.ok);
  check(bad.length === 0, `P${floor.floor}: coberturas geométricamente plausibles`, JSON.stringify(bad.slice(0, 3)));
  const direct = report.filter((r) => r.coverage === 'direct').length;
  const pillar = report.filter((r) => r.coverage === 'pillar').length;
  const corridor = report.filter((r) => r.coverage === 'corridor').length;
  check(direct === 27 && pillar === 4 && corridor === 4, `P${floor.floor}: 27 directas / 4 pilar / 4 pasillo`, `${direct}/${pillar}/${corridor}`);
  // Todas las habitaciones cubiertas.
  const covered = new Set(report.map((r) => r.slot));
  check(covered.size === 20, `P${floor.floor}: las 20 habitaciones están cubiertas`);
});

// ── Determinismo ──────────────────────────────────────────────────────
check(JSON.stringify(G.build(TEMPLATE)) === JSON.stringify(floors), 'la geometría es determinista');

// ── Errores ───────────────────────────────────────────────────────────
let threw = false;
try {
  G.buildFloor(TEMPLATE, 9);
} catch (e) {
  threw = /floor_not_in_template/.test(String(e.message));
}
check(threw, 'planta inexistente → error explícito');

// ── Convención de yaw ─────────────────────────────────────────────────
const c1 = floors[0].cameras.find((c) => c.slot === 'C1');
const h05 = floors[0].rooms.find((r) => r.slot === 'H05');
check(G.doorInFrustum(c1, h05.door, 40), 'C1 ve H05 (mismo lado)');
const h11 = floors[0].rooms.find((r) => r.slot === 'H11');
check(!G.doorInFrustum(c1, h11.door, 5), 'C1 no ve H11 (detrás)');

// ── F149.1: objetivo explícito de la cámara frontal ──────────────────
const c3 = floors[0].cameras.find((c) => c.slot === 'C3');
check(!!(c3 && c3.target), 'C3 conserva el objetivo explícito del ascensor');
check(c3.target.x === 6.8 && Math.abs(c3.target.z - 7) < 1e-9, 'el objetivo de C3 es el centro de las puertas');
check(floors.every((f) => {
  const c = f.cameras.find((x) => x.slot === 'C3');
  return c && c.target && c.target.x === c3.target.x;
}), 'las tres plantas comparten el objetivo de C3');
const c1t = floors[0].cameras.find((c) => c.slot === 'C1');
check(c1t.target === null, 'las cámaras sin objetivo quedan con target nulo');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

/**
 * room-map.test.js — F149.4.
 *
 * Traducción entre el número de hueco del plano y la sala realmente asignada:
 * pulsar `303` debe abrir `HOTEL1`, no la ficha de «hueco sin asignar».
 *
 * Run: node tests/Unit/room-map.test.js
 */
'use strict';

const path = require('path');
const M = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/model/room-map.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('room-map.test.js (F149.4)');
console.log('='.repeat(60) + '\n');

const floors = [
  {
    floor: 3,
    rooms: [
      { slot: 'H18', code: '303' },
      { slot: 'H17', code: '304' },
      { slot: 'H19', code: '302' },
    ],
  },
  {
    floor: 2,
    rooms: [{ slot: 'H18', code: '203' }],
  },
];

const assignments = [
  { floor: 3, slot_key: 'H18', kind: 'ROOM', room_code: 'HOTEL1', room_id: 489 },
  { floor: 3, slot_key: 'H17', kind: 'ROOM', room_code: '304', room_id: 1234 },
  { floor: 2, slot_key: 'H18', kind: 'ROOM', room_code: '203', room_id: 1213 },
  { floor: 3, slot_key: 'C1', kind: 'CAMERA', room_code: null, room_id: null, camera_id: 9 },
  { floor: 3, slot_key: 'H19', kind: 'ROOM', room_code: null, room_id: null },
];

const map = M.create(assignments, floors);

// ── Hueco → sala ─────────────────────────────────────────────────────
const at303 = map.roomAt('303');
check(Boolean(at303), 'el hueco 303 tiene sala asignada');
check(at303 && at303.code === 'HOTEL1', 'el hueco 303 contiene HOTEL1');
check(at303 && at303.roomId === 489, 'el hueco 303 apunta al id 489');
check(at303 && at303.slot === 'H18', 'el hueco 303 es la posición H18');
check(map.roomAt('302') === null, 'un hueco sin sala devuelve null');
check(map.roomAt('299') === null, 'un hueco inexistente devuelve null');

// ── Sala → hueco ─────────────────────────────────────────────────────
check(map.positionFor('HOTEL1') === '303', 'HOTEL1 se dibuja en el hueco 303');
check(map.positionFor('303') === '303', 'un hueco se resuelve a sí mismo');
check(map.positionFor('DESCONOCIDA') === 'DESCONOCIDA', 'un código sin posición no se inventa');
check(map.floorFor('HOTEL1') === 3, 'la planta de HOTEL1 es la 3');
check(map.slotFor('HOTEL1') === 'H18', 'la posición física de HOTEL1 es H18');

// ── Código real ──────────────────────────────────────────────────────
check(map.roomCodeFor('303') === 'HOTEL1', 'roomCodeFor(303) = HOTEL1');
check(map.roomCodeFor('HOTEL1') === 'HOTEL1', 'roomCodeFor es idempotente con la sala');
check(map.roomCodeFor('304') === '304', 'una sala en su propio hueco no cambia');
check(map.roomCodeFor('302') === '302', 'un hueco vacío conserva su número');

// ── id interno ───────────────────────────────────────────────────────
check(map.roomIdFor('303') === 489, 'roomIdFor(303) = 489');
check(map.roomIdFor('HOTEL1') === 489, 'roomIdFor(HOTEL1) = 489');
check(map.roomIdFor('302') === null, 'roomIdFor de un hueco vacío es null');
check(map.roomIdFor('999') === null, 'roomIdFor de un código inexistente es null');

// ── Asignación por planta y hueco ────────────────────────────────────
check(map.isAssignedPosition('303') === true, '303 está marcado como asignado');
check(map.isAssignedPosition('302') === false, '302 está marcado como vacío');
check(map.roomIdFor('203') === 1213, 'el mismo hueco en otra planta resuelve su sala');
check(map.positionFor('203') === '203', 'una sala en su propio hueco no se desplaza');

// ── Entradas incompletas no rompen el mapa ───────────────────────────
const partial = M.create([
  { floor: 3, slot_key: 'H18', kind: 'CAMERA', camera_id: 9 },
  { floor: 3, slot_key: 'H18', kind: 'ROOM' },
  { floor: 3, slot_key: 'NOEXISTE', kind: 'ROOM', room_code: 'X', room_id: 1 },
], floors);
check(Object.keys(partial.positions()).length === 0, 'las cámaras y filas incompletas no crean asignaciones de sala');
check(partial.roomIdFor('303') === null, 'sin sala asignada el hueco sigue vacío');

const empty = M.create([], []);
check(empty.roomCodeFor('303') === '303', 'sin datos el hueco se conserva');
check(empty.roomIdFor('303') === null, 'sin datos no hay id');

console.log('\nPassed: ' + passed + ' | Failed: ' + failed);
process.exit(failed === 0 ? 0 : 1);

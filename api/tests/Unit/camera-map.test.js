/**
 * camera-map.test.js — F149.1 / RF-593, RF-594.
 *
 * Resolución cámara visual → canal → `hotel_camera_id`, etiqueta `CH nn`,
 * orientación y cámara frontal al ascensor.
 *
 * Run: node tests/Unit/camera-map.test.js
 */
'use strict';

const path = require('path');
const C = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/model/camera-map.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('camera-map.test.js (F149.1 / RF-593, RF-594)');
console.log('='.repeat(60) + '\n');

// ── Canales ──────────────────────────────────────────────────────────
check(C.channelNumber('hotel-realm-ch9') === 9, 'extrae el número de canal');
check(C.channelNumber('hotel-realm-ch15') === 15, 'canales de dos cifras');
check(C.channelNumber('CH3') === null, 'sin patrón no inventa canal');
check(C.channelNumber(null) === null, 'null no rompe');
check(C.channelLabel(9) === 'CH 09', 'etiqueta con dos cifras');
check(C.channelLabel(15) === 'CH 15', 'etiqueta de canal alto');
check(C.channelLabel(null) === 'CH —', 'sin canal muestra raya');

// ── Resolución con asignación real ───────────────────────────────────
const assignments = [
  { floor: 3, slot_key: 'C3', kind: 'CAMERA', camera_id: 9, camera_code: 'hotel-realm-ch9' },
  { floor: 3, slot_key: 'C2', kind: 'CAMERA', camera_id: 7, camera_code: 'hotel-realm-ch7' },
  { floor: 2, slot_key: 'C3', kind: 'CAMERA', camera_id: 3, camera_code: 'hotel-realm-ch3' },
  { floor: 2, slot_key: 'H01', kind: 'ROOM', room_id: 201, room_code: '201' },
];

const camera3 = { slot: 'C3', channel: 'hotel-realm-ch9', x: 10.9, y: 2.4, z: 7, yawDeg: 180, pitchDeg: -12, fovDeg: 115, covers: [] };
const resolved = C.resolve(camera3, 3, assignments);
check(resolved.cameraId === 9, 'C3 de la planta 3 resuelve su id real');
check(resolved.channelNumber === 9, 'C3 de la planta 3 conserva su canal');
check(resolved.channelLabel === 'CH 09', 'la etiqueta visible es CH 09');
check(resolved.assigned === true, 'marca la cámara como asignada');
check(resolved.cameraCode === 'hotel-realm-ch9', 'conserva el código del canal');

const otherFloor = C.resolve(camera3, 2, assignments);
check(otherFloor.cameraId === 3, 'no mezcla la C3 de plantas distintas');

const unassigned = C.resolve({ slot: 'C4', channel: 'hotel-realm-ch10', x: 1, y: 2, z: 1, yawDeg: 0, pitchDeg: -10 }, 3, assignments);
check(unassigned.cameraId === null, 'sin asignación no hay id');
check(unassigned.assigned === false, 'sin asignación no está asignada');
check(unassigned.channelNumber === 10, 'el canal de la plantilla sí se conserva');
check(unassigned.channelLabel === 'CH 10', 'la etiqueta sigue siendo legible');

const noChannel = C.resolve({ slot: 'C1', x: 0, y: 0, z: 0, yawDeg: 0, pitchDeg: 0 }, 3, []);
check(noChannel.channelNumber === null && noChannel.channelLabel === 'CH —', 'sin canal no inventa número');

const floorCameras = C.resolveFloor([
  { slot: 'C1', channel: 'hotel-realm-ch7' },
  { slot: 'C2', channel: 'hotel-realm-ch6' },
  { slot: 'C3', channel: 'hotel-realm-ch9' },
], 3, assignments);
check(floorCameras.length === 3, 'resuelve todas las cámaras de la planta');
check(floorCameras.map((c) => c.channelLabel).join(',') === 'CH 07,CH 06,CH 09', 'las etiquetas siguen el canal de la plantilla');

// ── Orientación ──────────────────────────────────────────────────────
const floorPlan = { core: { x0: 0.4, x1: 6.8, z0: 3.2, z1: 10.8 } };
const target = C.elevatorTarget(floorPlan);
check(target.x === 6.8 && Math.abs(target.z - 7) < 1e-9, 'objetivo del ascensor en el centro de sus puertas');

const withTarget = { slot: 'C3', x: 10.9, y: 2.4, z: 7, yawDeg: 180, pitchDeg: -12, target: { x: 6.8, y: 1.05, z: 7 } };
check(C.facesElevator(withTarget, floorPlan, 0.98) === true, 'C3 con objetivo mira al ascensor');

const yawOnly = { slot: 'C3', x: 10.9, y: 2.4, z: 7, yawDeg: 180, pitchDeg: 0 };
check(C.facesElevator(yawOnly, floorPlan, 0.9) === true, 'yaw 180 también mira al ascensor');

const wrong = { slot: 'C3', x: 10.9, y: 2.4, z: 7, yawDeg: 0, pitchDeg: 0 };
check(C.facesElevator(wrong, floorPlan, 0.9) === false, 'yaw 0 no mira al ascensor');

const dir = C.direction(withTarget);
check(Math.abs(dir.x + 1) < 0.2 && Math.abs(dir.z) < 0.2, 'la dirección apunta hacia -X');

const dot = C.dotTowards(withTarget, { x: 6.8, y: 1.05, z: 7 });
check(dot > 0.98, 'el producto escalar con el ascensor es alto');

check(C.frontCamera([{ slot: 'C1' }, { slot: 'C3' }]).slot === 'C3', 'identifica la cámara frontal');

console.log('\n' + '='.repeat(60));
console.log('Passed: ' + passed);
console.log('Failed: ' + failed);
process.exit(failed === 0 ? 0 : 1);

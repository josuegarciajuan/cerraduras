/**
 * replay-view.test.js — F178: parches del modo Reproducir.
 *
 * Run: node tests/Unit/replay-view.test.js
 */
'use strict';

const path = require('path');

const ROOT = path.resolve(__dirname, '../..');
const RV = require(path.join(ROOT, 'public/assets/viavalentia/js/model/replay-view.js'));
const VV = require(path.join(ROOT, 'public/assets/viavalentia/js/model/room-visual.js'));

let passed = 0;
let failed = 0;
function pass(msg) { passed++; console.log('  ✅ ' + msg); }
function fail(msg, detail) { failed++; console.log('  ❌ ' + msg + (detail ? ' — ' + detail : '')); }
function check(cond, msg, detail) { cond ? pass(msg) : fail(msg, detail); }

console.log('replay-view.test.js (F178)');
console.log('='.repeat(60) + '\n');

function room(extra) {
  return Object.assign({
    room_id: 7,
    code: '301',
    floor: 3,
    slot_key: 'H01',
    status: 'FREE',
    device_state: 'OK',
    live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false },
    occupancy: { state: 'VACANT_CONFIRMED' },
    key_episode: { phase: 'none' },
    light: { installed: true, state: 'OFF', confirmed: true },
    qr: { status: 'NONE' },
    stay: null,
    reservation: { active: false },
    anomalies_open: 0,
    anomalies: [],
    devices: [],
    last_access: null,
    last_denied: null,
  }, extra || {});
}

const T0 = '2026-11-25T10:00:00Z';
const T1 = '2026-11-25T10:01:00Z';
const T2 = '2026-11-25T10:02:00Z';
const T3 = '2026-11-25T10:03:00Z';

const events = [
  { t: T1, room_id: 7, type: 'qr_issued', data: { valid_until: '2026-11-25T14:00:00Z' } },
  { t: T2, room_id: 7, type: 'access', data: { kind: 'QR_VALIDATE', result: 'OK', credential: 'QR' } },
  { t: T2, room_id: 7, type: 'door', data: { value: 'OPEN' } },
  { t: T2, room_id: 7, type: 'stay_entry', data: {} },
  { t: T3, room_id: 7, type: 'light', data: { value: 'ON' } },
];

// Estado inicial.
let map = RV.initialState([room()]);
check(map[7].live.door_state === 'CLOSED', 'estado inicial copiado');
check(map[7] !== room(), 'el estado inicial es una copia (no muta el original)');

// Avance parcial.
let i = RV.advance(map, events, 0, '2026-11-25T10:01:30Z');
check(i === 1, 'aplica solo los eventos hasta el instante pedido');
check(map[7].qr.status === 'SCANNABLE', 'QR emitido → pendiente de leer');
check(map[7].stay === null, 'todavía no hay entrada');

// Avance completo.
i = RV.advance(map, events, i, '2026-11-25T10:04:00Z');
check(i === events.length, 'aplica el resto');
check(map[7].live.door_state === 'OPEN', 'puerta abierta');
check(map[7].live.last_open_at === T2, 'se guarda la marca de apertura');
check(map[7].stay && map[7].stay.guest_inside === true, 'huésped dentro');
check(map[7].light.state === 'ON', 'luz encendida');

// La vista resultante se dibuja con el mismo modelo.
let visual = VV.derive(map[7], Date.parse('2026-11-25T10:04:00Z'));
// F149.8: con la puerta abierta el monigote queda en el umbral, con «?».
check(visual.figure.kind === 'THRESHOLD', 'la figura espera en el umbral con la puerta abierta');
check(visual.figure.question === true, 'el umbral lleva interrogante');
check(visual.stateName === 'OCUPADA', 'estado OCUPADA');
check(visual.light.on === true, 'la sala se pinta encendida');
const closedView = JSON.parse(JSON.stringify(map[7]));
closedView.live.door_state = 'CLOSED';
closedView.live.presence_state = 'PRESENT';
const closedVisual = VV.derive(closedView, Date.parse('2026-11-25T10:04:30Z'));
check(closedVisual.figure.kind === 'INSIDE', 'al cerrar con presencia la figura está dentro');

// Saltar en la línea de tiempo reconstruye desde cero.
const atT1 = RV.viewAt([room()], events, '2026-11-25T10:01:10Z');
check(atT1[7].qr.status === 'SCANNABLE' && atT1[7].stay === null, 'salto a T1 reconstruye bien');

// Denegado.
const deniedMap = RV.viewAt([room()], [
  { t: T2, room_id: 7, type: 'access', data: { kind: 'DENIED', result: 'FAIL', credential: 'QR', reason: 'qr_revoked' } },
], T3);
check(deniedMap[7].last_denied && deniedMap[7].last_denied.reason === 'qr_revoked', 'denegado registrado');
const deniedVisual = VV.derive(deniedMap[7], Date.parse(T3));
check(deniedVisual.denied.text === 'QR revocado', 'motivo legible en la figura');

// Salida.
const exitMap = RV.viewAt([room()], [
  { t: T2, room_id: 7, type: 'stay_entry', data: {} },
  { t: T3, room_id: 7, type: 'stay_exit', data: {} },
], '2026-11-25T10:04:00Z');
check(exitMap[7].stay.guest_inside === false, 'salida marca fuera');
check(VV.derive(exitMap[7], Date.parse('2026-11-25T10:04:00Z')).figure.kind === 'NONE', 'sin figura tras salir');

// Anomalías acumulativas (no se duplican al aplicar una vez).
const anomMap = RV.viewAt([room()], [
  { t: T2, room_id: 7, type: 'anomaly', data: { anomaly_type: 'A7', severity: 'HIGH' } },
], T3);
check(anomMap[7].anomalies_open === 1, 'una anomalía cuenta una vez');

// Tipo desconocido no rompe.
const unknown = RV.viewAt([room()], [{ t: T2, room_id: 7, type: 'raro', data: {} }], T3);
check(unknown[7].status === 'FREE', 'un tipo desconocido no cambia nada');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

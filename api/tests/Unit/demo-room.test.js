/**
 * demo-room.test.js — F149.1 / RF-595, RF-596.
 *
 * `?demo=320`: vista ocupada, iluminada y operable, sin escrituras y sin tocar
 * el estado real. También se comprueba que la vista derivada por `VVRoomVisual`
 * sale coherente con el dashboard.
 *
 * Run: node tests/Unit/demo-room.test.js
 */
'use strict';

const path = require('path');
const D = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/model/demo-room.js'));
const V = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/model/room-visual.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('demo-room.test.js (F149.1 / RF-595, RF-596)');
console.log('='.repeat(60) + '\n');

// ── Parseo de la URL ────────────────────────────────────────────────
check(D.parse('?demo=320').enabled === true, '?demo=320 activa la demo');
check(D.parse('?demo=320').roomCode === '320', 'el código es 320');
check(D.parse('').enabled === false, 'sin parámetro no hay demo');
check(D.parse('?demo=').enabled === false, 'demo vacío no vale');
check(D.parse('?demo=201').enabled === false, 'otra habitación no vale');
check(D.parse('?demo=3200').enabled === false, 'código más largo no vale');
check(D.parse('?demo=320&demo=201').enabled === false, 'varios valores no valen');
check(D.parse('?room=320').enabled === false, '?room no activa la demo');

// ── Asignación real ─────────────────────────────────────────────────
const assignments = [
  { floor: 3, slot_key: 'H20', kind: 'ROOM', room_id: 4320, room_code: '320' },
  { floor: 2, slot_key: 'H01', kind: 'ROOM', room_id: 201, room_code: '201' },
];
const assignment = D.assignmentFor(assignments, '320');
check(assignment && assignment.room_id === 4320, 'encuentra la asignación real de 320');
check(D.assignmentFor(assignments, '999') === null, 'sin asignación devuelve null');

// ── Vista demo ──────────────────────────────────────────────────────
const base = {
  code: '320', room_id: 4320, floor: 3, slot_key: 'H20', status: 'FREE',
  device_state: 'OK',
  live: { door_state: 'CLOSED', presence_state: 'ABSENT' },
  light: { installed: false, state: null },
  occupancy: { state: 'VACANT_CONFIRMED' },
  stay: null,
  reservation: { active: false },
  anomalies_open: 0,
};
const view = D.createView(base, assignment, Date.parse('2026-11-23T10:00:00Z'));
check(view.code === '320' && view.room_id === 4320, 'conserva la sala y su id real');
check(view.status === 'OCCUPIED', 'la demo está ocupada');
check(view.stay.guest_inside === true, 'el huésped está dentro');
check(view.light.state === 'ON' && view.light.confirmed === true, 'la luz está encendida y confirmada');
check(view.live.door_state === 'CLOSED', 'la puerta figura cerrada');
check(view.live.presence_state === 'PRESENT', 'hay presencia');
check(view.capabilities.lock === true && view.capabilities.light === true, 'capacidades completas');
check(view.demo.enabled === true && view.demo.label === 'Vista de demostración', 'la vista se identifica como demo');
check(view.demo.realAssignment === true, 'la posición está vinculada al layout real');
check(view.reservation.status === 'DEMO' && /demostración/i.test(view.reservation.guest_name), 'la reserva no muestra datos personales');

// Sin asignación: no se inventa nada.
const orphan = D.createView(base, null, Date.now());
check(orphan.demo.realAssignment === false, 'sin asignación la demo queda marcada como no vinculada');

// ── Inmutabilidad y acciones locales ───────────────────────────────
const original = JSON.stringify(view);
const off = D.applyLight(view, 'OFF', Date.parse('2026-11-23T10:05:00Z'));
check(off.light.state === 'OFF', 'apagar la luz cambia la copia');
check(view.light.state === 'ON', 'la vista original no se muta');
check(JSON.stringify(view) === original, 'el objeto base queda intacto');
const on = D.applyLight(off, 'ON', Date.now());
check(on.light.state === 'ON', 'volver a encender la luz');

const opened = D.applyDoor(view, true, Date.parse('2026-11-23T10:10:00Z'));
check(opened.live.door_state === 'OPEN', 'abrir la puerta es local');
check(opened.live.last_open_at !== null, 'abrir deja marca de apertura');
const closed = D.applyDoor(opened, false, Date.parse('2026-11-23T10:10:02Z'));
check(closed.live.door_state === 'CLOSED', 'cerrar la puerta es local');

// ── Coherencia con el visual compartido ────────────────────────────
const visual = V.derive(view, Date.parse('2026-11-23T10:00:01Z'));
check(visual.stateName === 'OCUPADA', 'el visual la pinta como ocupada');
check(visual.monigote.pos === 'INSIDE', 'el monigote está dentro');
check(visual.light.on === true, 'el visual enciende la linterna');
// F178: la ocupación se representa con la figura dentro y las aristas rojas.
check(visual.ring.kind === 'none', 'sin anillo: lo cuenta la figura');
check(visual.figure.kind === 'INSIDE', 'figura femenina dentro');
check(visual.presence.kind === 'LATCHED', 'presencia enganchada (aristas rojas)');
check(visual.noDevices === false, 'la demo no es una sala sin dispositivos');

const visualOff = V.derive(off, Date.parse('2026-11-23T10:05:01Z'));
check(visualOff.light.on === false, 'al apagar, el visual apaga la linterna');
check(visualOff.stateName === 'OCUPADA', 'apagar la luz no desocupa la sala');

// ── Historial demo ─────────────────────────────────────────────────
check(D.events(Date.now()).items.length >= 1, 'la cronología demo no está vacía');
check(D.occupations(Date.now()).items.length === 3, 'la demo tiene tres ocupaciones de ejemplo');

// F149.11: la demo respeta el mismo periodo y filtros que la API.
const fixed = new Date(2026, 10, 30, 12, 0, 0).getTime();
const allOps = D.occupations(fixed, {});
check(allOps.items.length === 3, 'sin fechas devuelve todo el historial demo');
check(allOps.items[0].status_label === 'Ocupada', 'la primera fila trae su etiqueta legible');
check(Array.isArray(allOps.items[0].participants), 'la primera fila trae participantes');

const todayOps = D.occupations(fixed, { from: '2026-11-30', to: '2026-11-30' });
check(todayOps.items.length === 1, '«Hoy» deja solo la ocupación abierta de hoy');

const weekOps = D.occupations(fixed, { from: '2026-11-24', to: '2026-11-30' });
check(weekOps.items.length === 2, '7 días incluye la ocupación de hace dos días');
const monthOps = D.occupations(fixed, { from: '2026-11-01', to: '2026-11-30' });
check(monthOps.items.length === 3, '30 días incluye la ocupación de hace tres semanas');

const statusOps = D.occupations(fixed, { status: 'COMPLETED' });
check(statusOps.items.length === 2, 'el filtro por estado funciona en la demo');

const videoOps = D.occupations(fixed, { with_video: '1' });
check(videoOps.items.length === 2, 'el filtro «solo con vídeo» funciona en la demo');
check(videoOps.next_cursor === null, 'la demo no pagina');

console.log('\n' + '='.repeat(60));
console.log('Passed: ' + passed);
console.log('Failed: ' + failed);
process.exit(failed === 0 ? 0 : 1);

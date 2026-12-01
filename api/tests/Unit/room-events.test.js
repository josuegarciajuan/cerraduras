/**
 * room-events.test.js — F178: diferencias entre vistas para los avisos.
 *
 * Run: node tests/Unit/room-events.test.js
 */
'use strict';

const path = require('path');

const ROOT = path.resolve(__dirname, '../..');
const VV = require(path.join(ROOT, 'public/assets/viavalentia/js/model/room-visual.js'));
const Events = require(path.join(ROOT, 'public/assets/viavalentia/js/model/room-events.js'));

let passed = 0;
let failed = 0;
function pass(msg) { passed++; console.log('  ✅ ' + msg); }
function fail(msg, detail) { failed++; console.log('  ❌ ' + msg + (detail ? ' — ' + detail : '')); }
function check(cond, msg, detail) { cond ? pass(msg) : fail(msg, detail); }

console.log('room-events.test.js (F178)');
console.log('='.repeat(60) + '\n');

const NOW = Date.parse('2026-11-25T12:00:00Z');

function baseView(extra) {
  return Object.assign({
    room_id: 1,
    code: '201',
    floor: 2,
    slot_key: 'H01',
    status: 'FREE',
    device_state: 'OK',
    live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false },
    occupancy: { state: 'VACANT_CONFIRMED' },
    key_episode: { phase: 'none' },
    light: { installed: true, state: 'OFF', confirmed: true, pending_confirmation: false },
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

function pair(before, after) {
  return {
    prev: { view: baseView(before), visual: VV.derive(baseView(before), NOW) },
    next: { view: baseView(after), visual: VV.derive(baseView(after), NOW) },
  };
}

function types(list) { return list.map((e) => e.type); }

// Sin vista previa no hay avisos.
check(Events.diff(null, { view: baseView(), visual: VV.derive(baseView(), NOW) }).length === 0,
  'la primera vista no genera avisos');

// Puerta.
let p = pair(
  { live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false } },
  { live: { door_state: 'OPEN', presence_state: 'PRESENT', door_stale: false, presence_stale: false } }
);
let evts = Events.diff(p.prev, p.next);
check(types(evts).includes('door-open'), 'abrir puerta → aviso');
check(evts.find((e) => e.type === 'door-open').text === 'Puerta abierta', 'texto en español');

// Luz.
p = pair({}, { light: { installed: true, state: 'ON', confirmed: true } });
evts = Events.diff(p.prev, p.next);
check(types(evts).includes('light-on'), 'luz encendida → aviso');

// Presencia.
p = pair({}, { occupancy: { state: 'OCCUPIED' } });
evts = Events.diff(p.prev, p.next);
check(types(evts).includes('presence-on'), 'presencia confirmada → aviso');
check(types(evts).includes('figure-inside'), 'figura dentro → aviso');

// F195: los momentos clave avisan de la comprobación, no de «presencia dudosa».
p = pair({}, {
  occupancy: { state: 'EXIT_VERIFY', deadline_at: '2026-11-25T12:00:10Z' },
  live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false, last_close_at: '2026-11-25T11:59:55Z' },
});
evts = Events.diff(p.prev, p.next);
check(types(evts).includes('presence-check-exit'), 'salida → aviso de comprobación');
check(!types(evts).includes('presence-uncertain'), 'ya no se avisa de «presencia dudosa»');
p = pair({}, {
  occupancy: { state: 'DOOR_OPEN', deadline_at: null },
  live: { door_state: 'OPEN', presence_state: 'PRESENT', door_stale: false, presence_stale: false, last_open_at: '2026-11-25T11:59:58Z' },
});
evts = Events.diff(p.prev, p.next);
check(types(evts).includes('presence-check-entry'), 'entrada → aviso de comprobación');
p = pair({ occupancy: { state: 'OCCUPANCY_UNCERTAIN' } }, {
  occupancy: { state: 'OCCUPANCY_UNCERTAIN' },
  live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: true, presence_stale: true },
});
evts = Events.diff(p.prev, p.next);
check(!types(evts).includes('presence-uncertain'), 'ocupación incierta antigua no genera aviso');

// Acceso OK.
p = pair({ key_episode: { phase: 'none' } }, {
  key_episode: { phase: 'pending', occurred_at: '2026-11-25T11:59:50Z', credential_type: 'NFC' },
  last_access: { occurred_at: '2026-11-25T11:59:50Z', result: 'OK', kind: 'OPEN' },
});
evts = Events.diff(p.prev, p.next);
check(types(evts).includes('access-ok'), 'acceso OK → aviso');
check(evts.find((e) => e.type === 'access-ok').text === 'Ficha leída', 'NFC se muestra como ficha');

// Acceso denegado.
p = pair({}, {
  last_denied: { occurred_at: '2026-11-25T11:59:58Z', reason: 'qr_revoked', credential: 'QR' },
});
evts = Events.diff(p.prev, p.next);
check(types(evts).includes('access-denied'), 'acceso denegado → aviso');
check(evts.find((e) => e.type === 'access-denied').text.includes('QR revocado'), 'motivo legible');

// Anomalías y dispositivos.
p = pair({ anomalies_open: 0, anomalies: [] }, {
  anomalies_open: 1,
  anomalies: [{ type: 'A7', severity: 'HIGH', detected_at: '2026-11-25T11:59:00Z' }],
});
check(types(Events.diff(p.prev, p.next)).includes('anomaly'), 'anomalía nueva → aviso');

p = pair({ devices: [] }, { devices: [{ kind: 'PRESENCE', online: false, reason: 'no_signal' }] });
check(types(Events.diff(p.prev, p.next)).includes('device-down'), 'dispositivo caído → aviso');

p = pair({ devices: [] }, { devices: [{ kind: 'LOCK', online: true, battery_pct: 12 }] });
check(types(Events.diff(p.prev, p.next)).includes('battery-low'), 'batería baja → aviso');

// Estancia.
p = pair(
  { stay: { status: 'OCCUPIED', guest_inside: true, ends_at: '2026-11-25T12:30:00Z' }, occupancy: { state: 'OCCUPIED' } },
  { stay: { status: 'OVERSTAY', guest_inside: true, ends_at: '2026-11-25T11:50:00Z' }, occupancy: { state: 'OCCUPIED' } }
);
check(types(Events.diff(p.prev, p.next)).includes('room-overstay'), 'pasarse de hora → aviso');

// QR.
p = pair({ qr: { status: 'SCANNABLE' } }, { qr: { status: 'REVOKED' } });
check(types(Events.diff(p.prev, p.next)).includes('qr-revoked'), 'QR revocado → aviso');

// Sin cambios no hay ruido.
p = pair({}, {});
check(Events.diff(p.prev, p.next).length === 0, 'sin cambios no hay avisos');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

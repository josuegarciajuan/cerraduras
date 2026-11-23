/**
 * room-visual.test.js — F149 / RF-577 (fase 7).
 *
 * Paridad con el croquis de `/dashboard`: el plano usa la misma tabla de
 * estados y la misma función de posición del monigote.
 *
 * Run: node tests/Unit/room-visual.test.js
 */
'use strict';

const path = require('path');

const ROOT = path.resolve(__dirname, '../..');
const VV = require(path.join(ROOT, 'public/assets/viavalentia/js/model/room-visual.js'));
const Croquis = require(path.join(ROOT, 'public/assets/croquis-logic.js'));
const States = require(path.join(ROOT, 'public/assets/dashboard-states.js'));

let passed = 0;
let failed = 0;

function pass(msg) { passed++; console.log('  ✅ ' + msg); }
function fail(msg, detail) { failed++; console.log('  ❌ ' + msg + (detail ? ' — ' + detail : '')); }
function check(cond, msg, detail) { cond ? pass(msg) : fail(msg, detail); }

console.log('room-visual.test.js (F149 / RF-577)');
console.log('='.repeat(60) + '\n');

const NOW = Date.parse('2026-11-23T12:00:00Z');

function baseView(extra) {
  return Object.assign({
    room_id: 1,
    code: '201',
    floor: 2,
    slot_key: 'H01',
    status: 'FREE',
    device_state: 'OK',
    capabilities: { lock: true, light: true, door: true, presence: true, camera: true },
    live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false },
    occupancy: { state: 'VACANT_CONFIRMED', deadline_at: null },
    key_episode: { phase: 'none' },
    light: { installed: true, state: 'OFF', confirmed: true, pending_confirmation: false },
    qr: { status: 'NONE' },
    stay: null,
    reservation: { active: false },
    anomalies_open: 0,
    exit_deadline: null,
    last_access: null,
  }, extra || {});
}

// ── Tabla compartida ─────────────────────────────────────────────────
check(Object.keys(States.STATES).length === 22, 'la tabla compartida tiene los 22 estados');
check(Object.keys(States.MONIGOTE_POS).length === 7, 'la tabla compartida tiene las 7 posiciones');
const validPos = Object.keys(States.MONIGOTE_POS);
const badPos = Object.entries(States.STATES).filter(([, def]) => !validPos.includes(def.moni));
check(badPos.length === 0, 'todos los estados apuntan a una posición válida', JSON.stringify(badPos.map(([k]) => k)));

const dashboardHtml = require('fs').readFileSync(path.join(ROOT, 'public/dashboard.html'), 'utf8');
check(dashboardHtml.includes('DashboardStates.MONIGOTE_POS'), 'el dashboard usa la tabla compartida');
check(dashboardHtml.includes('DashboardStates.STATES'), 'el dashboard usa los estados compartidos');
check(!/const STATES = \{/.test(dashboardHtml), 'el dashboard no tiene una copia inline de STATES');

// ── Los 7 estados de ocupación coinciden con el dashboard ────────────
const OCC = {
  VACANT_CONFIRMED: null,
  ACCESS_PENDING: null,
  DOOR_OPEN: null,
  ENTRY_VERIFY: null,
  OCCUPIED: null,
  EXIT_VERIFY: null,
  OCCUPANCY_UNCERTAIN: null,
};
Object.keys(OCC).forEach((state) => {
  [false, true].forEach((doorOpen) => {
    const expected = Croquis.resolveStandardMonigote(state, doorOpen);
    const view = baseView({ occupancy: { state, deadline_at: null }, live: { door_state: doorOpen ? 'OPEN' : 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false } });
    const visual = VV.derive(view, NOW);
    check(
      visual.monigote.pos === expected,
      `ocupación ${state}${doorOpen ? ' (puerta abierta)' : ''} → ${expected}`,
      `${visual.monigote.pos} vs ${expected}`
    );
  });
});

// ── Sin dispositivos ─────────────────────────────────────────────────
const noDevices = VV.derive(baseView({ device_state: 'NO_DEVICES', capabilities: {}, occupancy: { state: null } }), NOW);
check(noDevices.noDevices === true, 'sala sin pack se marca como sin dispositivos');
check(noDevices.stateName === 'SIN_CONFIGURAR', 'sala sin pack → estado SIN_CONFIGURAR');
check(noDevices.light.on === false && noDevices.light.installed === false, 'sin dispositivos no hay luz');
check(noDevices.ring.kind === 'none', 'sin dispositivos no hay anillo');
check(noDevices.monigote.pos === 'OUTSIDE', 'sin dispositivos el monigote queda fuera');

// ── Puerta ───────────────────────────────────────────────────────────
const open = VV.derive(baseView({ live: { door_state: 'OPEN', presence_state: 'PRESENT', door_stale: false, presence_stale: false } }), NOW);
check(open.door.open === true && open.door.angle === 80, 'puerta OPEN gira 80°');
check(open.badges.door === 'ABIERTA', 'badge de puerta ABIERTA');

const pulse = VV.derive(baseView({ live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false, last_open_at: '2026-11-23T11:59:59.500Z' } }), NOW);
check(pulse.door.open === true, 'pulso anti-colapso a 1,2 s de la apertura');
const noPulse = VV.derive(baseView({ live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false, last_open_at: '2026-11-23T11:59:57.000Z' } }), NOW);
check(noPulse.door.open === false, 'sin pulso pasados 1,2 s');

const stale = VV.derive(baseView({ live: { door_state: null, presence_state: null, door_stale: true, presence_stale: true } }), NOW);
check(stale.badges.door === 'SIN DATOS', 'sin push de puerta → SIN DATOS');
check(stale.flags.stale === true, 'marca global de datos obsoletos');

// ── Pestillo (QR / llave) ────────────────────────────────────────────
const latch = VV.derive(baseView({ key_episode: { phase: 'pending' } }), NOW);
check(latch.door.latch === true, 'pestillo verde con episodio pendiente');
const latchOld = VV.derive(baseView({ last_access: { occurred_at: '2026-11-23T11:58:00Z', result: 'OK' }, key_episode: { phase: 'idle' } }), NOW);
check(latchOld.door.latch === false, 'el pestillo caduca a los 15 s');

// ── Luz ──────────────────────────────────────────────────────────────
const lightOn = VV.derive(baseView({ light: { installed: true, state: 'ON', confirmed: true } }), NOW);
check(lightOn.light.on === true, 'luz ON');
check(lightOn.badges.light === 'ON', 'badge ON');
const lightPending = VV.derive(baseView({ light: { installed: true, state: 'OFF', confirmed: false, pending_confirmation: true } }), NOW);
check(lightPending.light.unconfirmed === true, 'luz pendiente de confirmación');
check(lightPending.badges.light === 'OFF?', 'badge OFF? cuando no hay telemetría');
const lightUnreach = VV.derive(baseView({ light: { installed: true, state: null, confirmed: false, unreachable: true } }), NOW);
check(lightUnreach.light.unreachable === true, 'luz inalcanzable marcada');
const noLight = VV.derive(baseView({ light: { installed: false, state: null } }), NOW);
check(noLight.badges.light === '—', 'sin bombilla el badge es —');

// ── Anillos de ocupación ─────────────────────────────────────────────
const ringPending = VV.derive(baseView({ occupancy: { state: 'ACCESS_PENDING' } }), NOW);
check(ringPending.ring.kind === 'pending', 'ACCESS_PENDING → anillo girando');
const ringOccupied = VV.derive(baseView({ occupancy: { state: 'OCCUPIED' } }), NOW);
check(ringOccupied.ring.kind === 'occupied', 'OCCUPIED → anillo sólido');
const ringUncertain = VV.derive(baseView({ occupancy: { state: 'OCCUPANCY_UNCERTAIN' } }), NOW);
check(ringUncertain.ring.kind === 'uncertain', 'incierto → anillo partido');
const ringCountdown = VV.derive(baseView({ occupancy: { state: 'EXIT_VERIFY', deadline_at: '2026-11-23T12:00:05Z' } }), NOW);
check(ringCountdown.ring.kind === 'countdown', 'EXIT_VERIFY → cuenta atrás');
check(ringCountdown.ring.progress > 0.7 && ringCountdown.ring.progress < 1, 'la cuenta atrás avanza', String(ringCountdown.ring.progress));

// ── Cuentas atrás ────────────────────────────────────────────────────
check(ringCountdown.countdown.secondsLeft === 5, 'cuenta atrás de 5 s');
const expired = VV.derive(baseView({ exit_deadline: '2026-11-23T11:59:50Z' }), NOW);
check(expired.countdown.expired === true, 'cuenta atrás vencida marcada');

// ── Estados del badge ────────────────────────────────────────────────
check(VV.derive(baseView({ status: 'CLEANING' }), NOW).stateName === 'LIMPIEZA', 'CLEANING → LIMPIEZA');
check(VV.derive(baseView({ status: 'OUT_OF_SERVICE' }), NOW).stateName === 'FUERA_SERVICIO', 'OUT_OF_SERVICE → FUERA_SERVICIO');
check(VV.derive(baseView({ stay: { guest_inside: true } }), NOW).stateName === 'OCUPADA', 'huésped dentro → OCUPADA');
check(VV.derive(baseView({ reservation: { active: true } }), NOW).stateName === 'ESPERANDO_HUESPED', 'reserva activa → ESPERANDO_HUESPED');
check(VV.derive(baseView({ anomalies_open: 2 }), NOW).stateName === 'ANOMALIA_RP', 'anomalías → ANOMALIA_RP');

// ── Cara y opacidad ──────────────────────────────────────────────────
check(VV.derive(baseView({ key_episode: { phase: 'pending' } }), NOW).monigote.face === 'thumbs', 'QR_OK → pulgar');
check(VV.derive(baseView({ occupancy: { state: 'OCCUPIED' } }), NOW).monigote.face === 'happy', 'dentro → cara feliz');
check(VV.derive(baseView({ status: 'OUT_OF_SERVICE' }), NOW).monigote.opacity === 0.3, 'fuera de servicio atenúa el monigote');

// ── Robustez ─────────────────────────────────────────────────────────
check(VV.derive({}, NOW).code === undefined || VV.derive({}, NOW) !== null, 'vista vacía no rompe');
check(VV.derive(baseView({ live: null, occupancy: null, light: null }), NOW) !== null, 'nulos no rompen');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

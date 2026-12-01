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
check(Object.keys(States.STATES).length === 23, 'la tabla compartida tiene los 23 estados (F188 añade ocupación sin confirmar)');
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
check(open.door.open === true && open.door.angle === 95, 'puerta OPEN gira 95°');
check(open.badges.door === 'ABIERTA', 'badge de puerta ABIERTA');

const pulse = VV.derive(baseView({ live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false, last_open_at: '2026-11-23T11:59:59.500Z' } }), NOW);
check(pulse.door.open === true, 'la puerta sigue abierta durante el ciclo visual mínimo');
const noPulse = VV.derive(baseView({ live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false, last_open_at: '2026-11-23T11:59:57.000Z' } }), NOW);
check(noPulse.door.open === false, 'cerrada pasados 1,5 s (ciclo visual completo)');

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

// F197: un reporte histórico con orden posterior sin confirmar no enciende la luz.
const lightOrderPending = VV.derive(baseView({ light: {
  installed: true, state: null, reported_state: 'ON', reported_at: '2026-11-30T10:55:21Z',
  requested_state: 'OFF', verification_status: 'PENDING',
  state_confirmed: false, command_confirmed: false, confirmed: false
} }), NOW);
check(lightOrderPending.light.on === false, 'F197: orden sin confirmar no ilumina la sala');
check(lightOrderPending.light.unconfirmed === true, 'F197: orden sin confirmar marca unconfirmed');
check(lightOrderPending.badges.light === 'ON?', 'F197: badge muestra el reporte con «?»');
check(lightOrderPending.light.state === null, 'F197: el estado actual no afirma ON');

const lightUnreachableTruth = VV.derive(baseView({ light: {
  installed: true, state: null, reported_state: 'ON', requested_state: 'OFF',
  verification_status: 'UNREACHABLE', unreachable: true,
  state_confirmed: false, confirmed: false
} }), NOW);
check(lightUnreachableTruth.light.on === false, 'F197: inalcanzable no ilumina');
check(lightUnreachableTruth.badges.light === 'ON?', 'F197: inalcanzable conserva el reporte como histórico');

const lightConfirmedOff = VV.derive(baseView({ light: {
  installed: true, state: 'OFF', reported_state: 'OFF', requested_state: 'OFF',
  verification_status: 'CONFIRMED', state_confirmed: true, command_confirmed: true, confirmed: true
} }), NOW);
check(lightConfirmedOff.badges.light === 'OFF', 'F197: confirmada apagada sin «?»');
check(lightConfirmedOff.light.on === false, 'F197: confirmada apagada no ilumina');

// ── Anillos de ocupación ─────────────────────────────────────────────
const ringPending = VV.derive(baseView({ occupancy: { state: 'ACCESS_PENDING' } }), NOW);
check(ringPending.ring.kind === 'pending', 'ACCESS_PENDING → anillo girando');
// F178: la ocupación se representa con la figura dentro y las aristas rojas,
// no con un anillo sólido.
const ringOccupied = VV.derive(baseView({ occupancy: { state: 'OCCUPIED' } }), NOW);
check(ringOccupied.ring.kind === 'none', 'OCCUPIED → sin anillo (lo cuenta la figura)');
check(ringOccupied.presence.kind === 'LATCHED', 'OCCUPIED → presencia enganchada');
check(ringOccupied.figure.kind === 'INSIDE', 'OCCUPIED → figura dentro');
const ringUncertain = VV.derive(baseView({ occupancy: { state: 'OCCUPANCY_UNCERTAIN' } }), NOW);
check(ringUncertain.ring.kind === 'none', 'incierto → sin anillo');
check(ringUncertain.presence.kind === 'NONE', 'incierto antiguo ya no parpadea (F195)');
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

// ── Figura y opacidad (F178: sin emojis) ─────────────────────────────
const atDoor = VV.derive(baseView({ key_episode: { phase: 'pending', occurred_at: '2026-11-23T11:59:50Z' } }), NOW);
check(atDoor.figure.kind === 'AT_DOOR', 'acceso pendiente → figura en el lector');
check(atDoor.monigote.face !== 'thumbs', 'ya no se dibuja el pulgar');
const pendingStale = VV.derive(baseView({ key_episode: { phase: 'pending', occurred_at: '2026-11-23T11:00:00Z' } }), NOW);
check(pendingStale.figure.kind === 'NONE', 'pendiente caducado (>90 s) → sin figura');
check(pendingStale.door.latch === false, 'pendiente caducado no enciende el pestillo');
const inside = VV.derive(baseView({ occupancy: { state: 'OCCUPIED' } }), NOW);
check(inside.figure.kind === 'INSIDE', 'ocupada → figura dentro');
const free = VV.derive(baseView({ occupancy: { state: 'VACANT_CONFIRMED' } }), NOW);
check(free.figure.kind === 'NONE', 'libre → sin figura');

// ── Secuencia del umbral (F149.8) ────────────────────────────────────
const openOccupied = VV.derive(baseView({
  occupancy: { state: 'OCCUPIED' },
  live: { door_state: 'OPEN', presence_state: 'PRESENT', door_stale: false, presence_stale: false },
}), NOW);
check(openOccupied.figure.kind === 'THRESHOLD', 'puerta abierta con ocupación → umbral');
check(openOccupied.figure.question === true, 'el umbral muestra el interrogante');
check(openOccupied.figure.pos === 'THRESHOLD', 'la figura declara su posición de umbral');
check(openOccupied.monigote.pos === 'WAITING', 'la semántica del croquis se conserva');

const openExit = VV.derive(baseView({
  occupancy: { state: 'EXIT_VERIFY' },
  live: { door_state: 'OPEN', presence_state: 'PRESENT', door_stale: false, presence_stale: false },
}), NOW);
check(openExit.figure.kind === 'THRESHOLD', 'puerta abierta desocupando → umbral');

const openAccess = VV.derive(baseView({
  occupancy: { state: 'ACCESS_PENDING' },
  live: { door_state: 'OPEN', presence_state: 'ABSENT', door_stale: false, presence_stale: false },
}), NOW);
check(openAccess.figure.kind === 'THRESHOLD', 'acceso con puerta abierta → umbral con «?»');

const closedExitNoPresence = VV.derive(baseView({ occupancy: { state: 'EXIT_VERIFY' } }), NOW);
check(closedExitNoPresence.figure.kind === 'NONE', 'puerta cerrada sin presencia → desaparece');

const closedExitPresence = VV.derive(baseView({
  occupancy: { state: 'EXIT_VERIFY' },
  live: { door_state: 'CLOSED', presence_state: 'PRESENT', door_stale: false, presence_stale: false },
}), NOW);
check(closedExitPresence.figure.kind === 'INSIDE', 'puerta cerrada con presencia → dentro');

const closedEntryVerify = VV.derive(baseView({
  occupancy: { state: 'ENTRY_VERIFY' },
  live: { door_state: 'CLOSED', presence_state: 'PRESENT', door_stale: false, presence_stale: false },
}), NOW);
check(closedEntryVerify.figure.kind === 'INSIDE', 'se entra, hay presencia y se cierra → dentro');

const occupiedStable = VV.derive(baseView({ occupancy: { state: 'OCCUPIED' } }), NOW);
check(occupiedStable.figure.kind === 'INSIDE', 'habitación ocupada → claramente dentro');
check(occupiedStable.figure.question === false, 'la figura de dentro no lleva interrogante');
check(VV.derive(baseView({ status: 'OUT_OF_SERVICE' }), NOW).monigote.opacity === 0.3, 'fuera de servicio atenúa el monigote');

// ── Pestillo solo con acceso OK ──────────────────────────────────────
const deniedLatch = VV.derive(baseView({
  last_access: { occurred_at: '2026-11-23T11:59:55Z', result: 'FAIL', kind: 'DENIED' },
  key_episode: { phase: 'idle' },
}), NOW);
check(deniedLatch.door.latch === false, 'un acceso denegado no enciende el pestillo');

// ── Hueco sin habitación ─────────────────────────────────────────────
const unassigned = VV.derive({ unassigned: true }, NOW, { unassigned: true });
check(unassigned.slotType === 'UNASSIGNED', 'hueco sin asignar marcado');
check(unassigned.light.installed === false && unassigned.figure.visible === false, 'sin figura ni luz');
check(unassigned.monigote.visible === false, 'sin monigote por defecto');

// ── Estancia: fin real y reloj ───────────────────────────────────────
const stay = VV.derive(baseView({
  occupancy: { state: 'OCCUPIED' },
  stay: {
    status: 'OCCUPIED', guest_inside: true, kind: 'RENTAL_QR',
    ends_at: '2026-11-23T12:30:00Z', entry_confirmed_at: '2026-11-23T11:30:00Z',
  },
}), NOW);
check(stay.stay.remainingMs === 30 * 60 * 1000, 'tiempo restante calculado');
check(stay.stay.showLabel === true, 'alquiler por QR muestra etiqueta');
check(stay.stay.overstay === false, 'aún no se ha pasado');
const overstay = VV.derive(baseView({
  stay: { status: 'OVERSTAY', guest_inside: true, kind: 'RENTAL_QR', ends_at: '2026-11-23T11:50:00Z' },
}), NOW);
check(overstay.stay.overstay === true, 'OVERSTAY marcado');

// ── QR pendiente ─────────────────────────────────────────────────────
check(VV.derive(baseView({ qr: { status: 'SCANNABLE' } }), NOW).qrToken === true, 'QR sin usar → token flotante');
check(VV.derive(baseView({ qr: { status: 'EXPIRED' } }), NOW).qrToken === false, 'QR caducado → sin token');

// ── Acceso denegado y salud de dispositivos ──────────────────────────
const denied = VV.derive(baseView({
  last_denied: { occurred_at: '2026-11-23T11:59:58Z', reason: 'qr_revoked', credential: 'QR' },
}), NOW);
check(denied.denied.text === 'QR revocado', 'motivo denegado en español');
check(denied.denied.fresh === true, 'denegado reciente marcado');
const health = VV.derive(baseView({
  devices: [
    { kind: 'PRESENCE', online: false, last_seen_at: '2026-11-23T10:00:00Z', reason: 'no_signal' },
    { kind: 'LOCK', online: true, battery_pct: 8 },
  ],
}), NOW);
check(health.health.hasDown === true && health.health.down.length === 1, 'dispositivo caído listado');
check(health.health.hasBatteryLow === true && health.health.batteryLow[0].critical === true, 'batería crítica detectada');
// Un hueco sin habitación no tiene dispositivos: la nube «☁?» no debe salir.
const unassignedHealth = VV.derive({
  unassigned: true, code: '415', floor: 4, slot_key: 'H05',
  devices: [{ kind: 'PRESENCE', online: false, reason: 'no_signal' }],
}, NOW, { unassigned: true });
check(unassignedHealth.health.hasDown === false && unassignedHealth.health.hasBatteryLow === false, 'hueco sin habitación sin nube de sensores');
check(unassignedHealth.health.down.length === 0 && unassignedHealth.health.batteryLow.length === 0, 'hueco sin habitación sin lista de caídos');
const anomalies = VV.derive(baseView({ anomalies_open: 1, anomalies: [{ type: 'A7', severity: 'HIGH', detected_at: '2026-11-23T11:50:00Z' }] }), NOW);
check(anomalies.anomalies[0].name === 'Puerta abierta sin presencia', 'anomalía con nombre legible');

// ── F188: veredicto de ocupación ─────────────────────────────────────
const unverifiable = VV.derive(baseView({
  occupancy_truth: { verdict: 'UNVERIFIABLE', reason: 'presence_stale' },
  occupancy: { state: 'OCCUPIED', deadline_at: null },
  live: { door_state: 'CLOSED', presence_state: 'PRESENT', door_stale: true, presence_stale: true },
}), NOW);
check(unverifiable.stateName === 'OCUPACION_SIN_CONFIRMAR', 'PRESENT caducado → ocupación sin confirmar');
check(unverifiable.figure.kind === 'NONE', 'PRESENT caducado no pinta monigote dentro');
check(unverifiable.monigote.pos === 'OUTSIDE', 'el monigote no se resuelve por el estado bruto OCCUPIED');
check(unverifiable.presence.kind === 'NONE', 'PRESENT caducado no enciende aristas (F195)');
check(unverifiable.occupancyTruth.verdict === 'UNVERIFIABLE', 'el veredicto viaja al cliente');

const contradiction = VV.derive(baseView({
  occupancy_truth: { verdict: 'CONTRADICTION', reason: 'open_stay_but_vacant_confirmed' },
  stay: { status: 'OVERSTAY', guest_inside: true, kind: 'STAY', entry_confirmed_at: '2026-11-26T12:48:35Z' },
  occupancy: { state: 'VACANT_CONFIRMED', deadline_at: null },
}), NOW);
check(contradiction.figure.kind === 'NONE', 'estancia abierta + vacío confirmado no pinta dentro');
check(contradiction.stateName === 'OCUPACION_SIN_CONFIRMAR', 'contradicción visible como sin confirmar');

const confirmed = VV.derive(baseView({
  occupancy_truth: { verdict: 'OCCUPIED_CONFIRMED', reason: 'fresh_presence' },
  occupancy: { state: 'OCCUPIED', deadline_at: null },
  live: { door_state: 'CLOSED', presence_state: 'PRESENT', door_stale: false, presence_stale: false },
}), NOW);
check(confirmed.figure.kind === 'INSIDE', 'presencia fresca sí pinta dentro');
check(confirmed.stateName === 'OCUPADA', 'presencia fresca queda como ocupada');
check(confirmed.figure.pos === 'INSIDE', 'posición INSIDE confirmada');

const vacantWithStay = VV.derive(baseView({
  occupancy_truth: { verdict: 'VACANT_CONFIRMED', reason: 'occupancy_vacant_confirmed' },
  stay: { status: 'OVERSTAY', guest_inside: true, kind: 'STAY' },
  occupancy: { state: 'VACANT_CONFIRMED', deadline_at: null },
}), NOW);
check(vacantWithStay.figure.kind === 'NONE', 'vacío confirmado ignora una estancia abierta');

const stuck = VV.derive(baseView({
  occupancy_truth: { verdict: 'SENSOR_STUCK', reason: 'door_open_too_long' },
  occupancy: { state: 'DOOR_OPEN', deadline_at: null },
  live: { door_state: 'OPEN', presence_state: 'ABSENT', door_stale: true, presence_stale: true },
}), NOW);
check(stuck.figure.kind === 'NONE', 'puerta atascada sin datos no pinta monigote');

// ── F195: aristas rojas solo en los momentos clave ───────────────────
const entryOpen = VV.derive(baseView({
  occupancy: { state: 'DOOR_OPEN', deadline_at: null },
  live: { door_state: 'OPEN', presence_state: 'ASSENT', door_stale: false, presence_stale: false, last_open_at: '2026-11-23T11:59:55Z' },
}), NOW);
check(entryOpen.presence.kind === 'VERIFYING_ENTRY', 'puerta abierta → comprobando entrada (parpadea)');
check(entryOpen.presence.until === NOW + 15000, 'la ventana de entrada se acota al abrir', String(entryOpen.presence.until));

const entryVerify = VV.derive(baseView({
  occupancy: { state: 'ENTRY_VERIFY', deadline_at: '2026-11-23T12:00:10Z' },
  live: { door_state: 'CLOSED', presence_state: 'PRESENT', door_stale: false, presence_stale: false },
}), NOW);
check(entryVerify.presence.kind === 'VERIFYING_ENTRY', 'ENTRY_VERIFY → comprobando entrada');
check(entryVerify.presence.until === Date.parse('2026-11-23T12:00:10Z'), 'la ventana usa el deadline del motor');

const exitVerify = VV.derive(baseView({
  occupancy: { state: 'EXIT_VERIFY', deadline_at: '2026-11-23T12:00:12Z' },
  live: { door_state: 'CLOSED', presence_state: 'ABSENT', door_stale: false, presence_stale: false, last_close_at: '2026-11-23T11:59:52Z' },
}), NOW);
check(exitVerify.presence.kind === 'VERIFYING_EXIT', 'puerta cerrada → comprobando si queda alguien');
check(exitVerify.presence.edges === true, 'el momento clave enciende las aristas');

const occupiedSteady = VV.derive(baseView({
  occupancy: { state: 'OCCUPIED', deadline_at: null },
  live: { door_state: 'CLOSED', presence_state: 'PRESENT', door_stale: false, presence_stale: false },
}), NOW);
check(occupiedSteady.presence.kind === 'LATCHED', 'ocupada estable → sin parpadeo permanente');
check(occupiedSteady.presence.until === null, 'sin ventana de parpadeo en ocupada');

const staleDoorOpen = VV.derive(baseView({
  occupancy: { state: 'DOOR_OPEN', deadline_at: null },
  live: { door_state: 'OPEN', presence_state: null, door_stale: true, presence_stale: true },
}), NOW);
check(staleDoorOpen.presence.kind === 'NONE', 'puerta abierta sin datos frescos no parpadea');

const pendingOnly = VV.derive(baseView({ occupancy: { state: 'ACCESS_PENDING', deadline_at: null } }), NOW);
check(pendingOnly.presence.kind === 'NONE', 'acceso pendiente sin puerta abierta no parpadea');

const noDevicesEdges = VV.derive(baseView({ device_state: 'NO_DEVICES', occupancy: { state: 'DOOR_OPEN' }, live: { door_state: 'OPEN' } }), NOW);
check(noDevicesEdges.presence.kind === 'NONE', 'sala sin dispositivos sin aristas');

// ── Robustez ─────────────────────────────────────────────────────────
check(VV.derive({}, NOW).code === undefined || VV.derive({}, NOW) !== null, 'vista vacía no rompe');
check(VV.derive(baseView({ live: null, occupancy: null, light: null }), NOW) !== null, 'nulos no rompen');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

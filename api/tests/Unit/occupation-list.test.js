/**
 * occupation-list.test.js — F149.11 (listado de ocupaciones del plano).
 *
 * El fallo original: el plano pedía `/occupations` sin `from`/`to` y el
 * servidor devolvía solo «abiertas + hoy», así que el emergente salía vacío.
 * Aquí se comprueba que el periodo siempre viaja, que las etiquetas no
 * dependen de códigos crudos y que el mensaje vacío distingue filtros de
 * historial inexistente.
 *
 * Run: node tests/Unit/occupation-list.test.js
 */
'use strict';

const path = require('path');
const OL = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/model/occupation-list.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('occupation-list.test.js (F149.11)');
console.log('='.repeat(60) + '\n');

// ── Periodo por defecto ──────────────────────────────────────────────
check(OL.DEFAULT_RANGE === '30d', 'el periodo por defecto es 30 días');
check(OL.normalizeRange('') === '30d', 'un periodo vacío cae en 30 días');
check(OL.normalizeRange('basura') === '30d', 'un periodo desconocido cae en 30 días');
check(OL.normalizeRange('all') === 'all', 'all se conserva');

const now = new Date(2026, 10, 30, 15, 58, 0);
check(OL.localDate(now) === '2026-11-30', 'la fecha local es YYYY-MM-DD');

const today = OL.rangeParams('today', now);
check(today.from === '2026-11-30' && today.to === '2026-11-30', 'hoy envía el mismo día como rango');

const week = OL.rangeParams('7d', now);
check(week.from === '2026-11-24' && week.to === '2026-11-30', '7 días cubre 6 días atrás + hoy');

const month = OL.rangeParams('30d', now);
check(month.from === '2026-11-01' && month.to === '2026-11-30', '30 días cubre 29 días atrás + hoy');

const all = OL.rangeParams('all', now);
check(Object.keys(all).length === 0, '«Todas» no envía fechas');

// Cambio de mes y de año.
const jan = OL.rangeParams('7d', new Date(2027, 0, 3, 9, 0, 0));
check(jan.from === '2026-12-28' && jan.to === '2027-01-03', 'el rango cruza el cambio de año');

const leap = OL.rangeParams('7d', new Date(2028, 2, 1, 9, 0, 0));
check(leap.from === '2028-02-24', 'el rango respeta el año bisiesto');

// ── Query del endpoint ───────────────────────────────────────────────
const q = OL.buildQuery({ range: '30d', now: now }, null);
check(q.limit === '20', 'el tamaño de página es 20');
check(q.from === '2026-11-01' && q.to === '2026-11-30', 'la query lleva siempre from y to');
check(q.status === undefined && q.origin === undefined, 'sin filtros no se envían claves vacías');
check(q.with_video === undefined, 'sin vídeo no se envía with_video');

const qf = OL.buildQuery({ range: '7d', status: 'OCCUPIED', origin: 'CREDENTIAL', withVideo: true, now: now }, 42);
check(qf.status === 'OCCUPIED', 'el estado viaja');
check(qf.origin === 'CREDENTIAL', 'el origen viaja');
check(qf.with_video === '1', 'solo con vídeo viaja como 1');
check(qf.cursor === '42', 'el cursor de paginación viaja');

const qall = OL.buildQuery({ range: 'all', status: '', origin: '', withVideo: false }, null);
check(qall.from === undefined && qall.to === undefined, '«Todas» no envía fechas al servidor');
check(qall.limit === '20', '«Todas» conserva el límite');

// Los filtros vacíos de un select no se envían aunque lleguen como ''.
check(Object.keys(qf).indexOf('cursor') >= 0, 'la clave cursor existe cuando se pagina');
check(OL.buildQuery({ range: '30d', now: now }, '').cursor === undefined, 'un cursor vacío no se envía');

// ── Etiquetas ────────────────────────────────────────────────────────
check(OL.statusLabel({ status: 'OCCUPIED', status_label: 'Ocupada' }) === 'Ocupada', 'usa la etiqueta del servidor');
check(OL.statusLabel({ status: 'MANUALLY_CLOSED' }) === 'Cerrada manualmente', 'etiqueta de respaldo conocida');
check(OL.statusLabel({ status: 'RARO' }) === 'RARO', 'un estado desconocido no se pierde');
check(OL.statusLabel({}) === '—', 'sin estado devuelve guion');

check(OL.statusKind({ status: 'OCCUPIED' }) === 'occupied', 'ocupada tiene color propio');
check(OL.statusKind({ status: 'UNCERTAIN' }) === 'attention', 'incierta pide atención');
check(OL.statusKind({ status: 'COMPLETED' }) === 'closed', 'completada es cerrada');
check(OL.statusKind({ status: 'X' }) === 'closed', 'un estado raro no rompe el estilo');

check(OL.originLabel('CREDENTIAL') === 'Credencial', 'origen credencial');
check(OL.originLabel('SENSORS') === 'Sensores', 'origen sensores');
check(OL.originLabel('MANUAL') === 'Manual', 'origen manual');
check(OL.originLabel(null) === '—', 'sin origen devuelve guion');

check(OL.durationLabel(null) === '—', 'sin duración devuelve guion');
check(OL.durationLabel(45) === '45 s', 'segundos');
check(OL.durationLabel(600) === '10 min', 'minutos');
check(OL.durationLabel(7500) === '2 h 05 min', 'horas y minutos');
check(OL.durationLabel(86400 * 3 + 7200) === '3 d 2 h', 'días y horas');
check(OL.durationLabel(-5) === '—', 'una duración negativa no se muestra');

check(OL.eventLabel('CREDENTIAL_ACCEPTED') === 'Credencial aceptada', 'catálogo de eventos alineado con el panel');
check(OL.eventLabel('VACANCY_CONFIRMED') === 'Habitación completamente vacía', 'el cierre tiene texto legible');
check(OL.eventLabel('OTRO') === 'Otro', 'un evento desconocido se humaniza, no desaparece');

// F149.11.1: la API entrega `event_type`, no `type`.
check(OL.eventType({ event_type: 'DOOR_MOVEMENT' }) === 'DOOR_MOVEMENT', 'lee event_type del servidor');
check(OL.eventType({ type: 'ENTRY' }) === 'ENTRY', 'acepta type por compatibilidad');
check(OL.eventType({ event_type: 'DOOR_MOVEMENT', type: 'OTRO' }) === 'DOOR_MOVEMENT', 'event_type manda');
check(OL.eventType('PRESENCE_CONFIRMED') === 'PRESENCE_CONFIRMED', 'acepta la cadena directa');
check(OL.eventType(null) === '', 'sin evento no hay tipo');

check(OL.eventLabel({ event_type: 'DOOR_MOVEMENT' }) === 'Movimiento de puerta', 'la fila del servidor se traduce');
// F199: el evento de puerta dice su estado físico, no una dirección inventada.
check(OL.eventLabel({ event_type: 'DOOR_OPENED' }) === 'Puerta abierta', 'la apertura se rotula con su estado');
check(OL.eventLabel({ event_type: 'DOOR_CLOSED' }) === 'Puerta cerrada', 'el cierre se rotula con su estado');
// F199.1: una fila histórica usa el estado de su evento de presencia vinculado.
check(OL.eventLabel({ event_type: 'DOOR_MOVEMENT', door_state: 'OPEN' }) === 'Puerta abierta', 'la fila histórica de apertura se rotula');
check(OL.eventLabel({ event_type: 'DOOR_MOVEMENT', door_state: 'CLOSED' }) === 'Puerta cerrada', 'la fila histórica de cierre se rotula');
check(OL.eventLabel({ event_type: 'DOOR_MOVEMENT', door_state: null }) === 'Movimiento de puerta', 'sin evidencia no se inventa el estado');
check(OL.eventLabel({ event_type: 'PRESENCE_CONFIRMED', direction: 'ENTRY' }) === 'Presencia confirmada', 'presencia confirmada con sentido');
check(OL.eventLabel({ event_type: 'ACCESS_DENIED' }) === 'Access denied', 'un tipo nuevo se humaniza');
check(OL.eventLabel({ event_type: 'ENTRY' }) === 'Entrada', 'los eventos de cámara previos al agrupado se traducen');
check(OL.eventLabel({ event_type: 'MOVEMENT' }) === 'Movimiento', 'el movimiento previo se traduce');
check(OL.eventLabel({}) === '—', 'sin tipo devuelve guion');

check(OL.directionLabel('ENTRY') === 'entrada', 'sentido de entrada');
check(OL.directionLabel('EXIT') === 'salida', 'sentido de salida');
check(OL.directionLabel('UNKNOWN') === '', 'un sentido desconocido no se pinta');
check(OL.directionLabel(null) === '', 'sin sentido no se pinta');

// ── Fechas y resumen de fila ─────────────────────────────────────────
check(OL.formatDateTime(null) === '—', 'sin fecha devuelve guion');
check(OL.formatDateTime('2026-11-30T09:05:00Z').length === 16, 'la fecha se formatea dd/mm/yyyy hh:mm');
const local = new Date(2026, 10, 30, 9, 5, 0);
check(OL.formatDateTime(local.toISOString()) === '30/11/2026 09:05', 'la hora se muestra en local');

const row = OL.rowView({
  id: 7,
  status: 'OCCUPIED',
  origin: 'CREDENTIAL',
  opened_at: '2026-11-30T09:00:00Z',
  closed_at: null,
  open: true,
  duration_seconds: 600,
  participants: [{}, {}],
  video: { state: 'SAVED', saved: 1 },
});
check(row.statusLabel === 'Ocupada', 'la fila usa la etiqueta legible');
check(row.when.indexOf('→ abierta') > 0, 'una ocupación abierta se anuncia como abierta');
check(row.duration === '10 min', 'la fila lleva duración legible');
check(row.participants === 2, 'la fila cuenta participantes');
check(row.hasVideo === true, 'la fila marca que hay vídeo');

const noVideo = OL.rowView({ id: 8, status: 'COMPLETED', closed_at: '2026-11-30T10:00:00Z', video: { state: 'NO_CAMERA' } });
check(noVideo.hasVideo === false, 'sin cámara no se marca vídeo');

// ── Mensajes ─────────────────────────────────────────────────────────
check(OL.countLabel(0) === '0 ocupaciones', 'cero se lee en plural');
check(OL.countLabel(1) === '1 ocupación', 'uno en singular');
check(OL.countLabel(37) === '37 ocupaciones', 'varias en plural');

check(OL.emptyMessage({ range: '30d' }).indexOf('30 días') >= 0, 'el vacío nombra el periodo');
check(OL.emptyMessage({ range: 'all' }).indexOf('no tiene ocupaciones') >= 0, 'sin historial lo dice claro');
check(OL.emptyMessage({ range: '30d', status: 'OCCUPIED' }).indexOf('filtros') >= 0, 'con filtros avisa de los filtros');
check(OL.canWiden({ range: '30d' }) === true, 'se puede ampliar un periodo parcial');
check(OL.canWiden({ range: 'all' }) === false, 'sin filtros ni periodo no hay nada que ampliar');
check(OL.canWiden({ range: 'all', origin: 'MANUAL' }) === true, 'un filtro activo permite ampliar');

console.log('\nPassed: ' + passed + ' | Failed: ' + failed);
process.exit(failed === 0 ? 0 : 1);

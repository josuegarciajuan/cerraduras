/**
 * occupation-events.test.js — F200 (agrupación de eventos repetidos).
 *
 * La cronología de una ocupación mostraba una fila por cada «Presencia
 * confirmada». Aquí se comprueba que solo se agrupan las series consecutivas
 * idénticas (tipo + sentido + confianza), que la fila conserva la primera y la
 * última hora, y que un evento con vídeo nunca se agrupa.
 *
 * Run: node tests/Unit/occupation-events.test.js
 */
'use strict';

const path = require('path');
const OE = require(path.resolve(__dirname, '../../public/assets/occupation-events.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('occupation-events.test.js (F200)');
console.log('='.repeat(60) + '\n');

function ev(type, at, extra) {
  return Object.assign({ event_type: type, occurred_at: at }, extra || {});
}

// ── Contrato del módulo ──────────────────────────────────────────────
check(typeof OE.group === 'function', 'expone group()');
check(typeof OE.keyOf === 'function', 'expone keyOf()');
check(typeof OE.hasVideo === 'function', 'expone hasVideo()');

// ── Listas vacías y eventos aislados ─────────────────────────────────
check(OE.group(null).length === 0, 'sin lista no hay filas');
check(OE.group([]).length === 0, 'una lista vacía no genera filas');
check(OE.group('x').length === 0, 'un valor que no es lista se ignora');

const one = OE.group([ev('PRESENCE_CONFIRMED', '2026-11-30T09:00:00Z', { direction: 'ENTRY' })]);
check(one.length === 1, 'un evento aislado ocupa una fila');
check(one[0].grouped === false, 'un evento aislado no está agrupado');
check(one[0].count === 1, 'un evento aislado cuenta 1');
check(one[0].firstAt === '2026-11-30T09:00:00Z' && one[0].lastAt === '2026-11-30T09:00:00Z', 'primera y última hora iguales');
check(one[0].event.event_type === 'PRESENCE_CONFIRMED', 'la fila conserva el evento original');

// ── Serie consecutiva idéntica ───────────────────────────────────────
const series = OE.group([
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:00:00Z', { direction: 'ENTRY', confidence: 'HIGH' }),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:10:00Z', { direction: 'ENTRY', confidence: 'HIGH' }),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:40:00Z', { direction: 'ENTRY', confidence: 'HIGH' })
]);
check(series.length === 1, 'tres eventos idénticos consecutivos ocupan una fila');
check(series[0].count === 3, 'la fila dice cuántas veces se repitió');
check(series[0].grouped === true, 'la serie se marca como agrupada');
check(series[0].firstAt === '2026-11-30T09:00:00Z', 'la fila conserva la primera hora');
check(series[0].lastAt === '2026-11-30T09:40:00Z', 'la fila conserva la última hora');
check(series[0].events.length === 3, 'la fila conserva todos los eventos de la serie');
check(series[0].event === series[0].events[0], 'el evento de cabecera es el primero');

// ── Cortes de la serie ───────────────────────────────────────────────
const byType = OE.group([
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:00:00Z'),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:01:00Z'),
  ev('DOOR_OPENED', '2026-11-30T09:02:00Z'),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:03:00Z')
]);
check(byType.length === 3, 'un tipo distinto corta la serie');
check(byType[0].count === 2 && byType[1].count === 1 && byType[2].count === 1, 'los conteos respetan el corte');

const byDirection = OE.group([
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:00:00Z', { direction: 'ENTRY' }),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:01:00Z', { direction: 'EXIT' })
]);
check(byDirection.length === 2, 'un sentido distinto corta la serie');

const byConfidence = OE.group([
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:00:00Z', { confidence: 'HIGH' }),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:01:00Z', { confidence: 'LOW' })
]);
check(byConfidence.length === 2, 'una confianza distinta corta la serie');

const noMerge = OE.group([
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:00:00Z'),
  ev('DOOR_OPENED', '2026-11-30T09:01:00Z'),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:02:00Z')
]);
check(noMerge.length === 3, 'los eventos iguales no consecutivos no se mezclan');

// ── Normalización de dimensiones ─────────────────────────────────────
const normalized = OE.group([
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:00:00Z', { direction: 'entry', confidence: 'High' }),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:01:00Z', { direction: ' ENTRY ', confidence: 'HIGH' })
]);
check(normalized.length === 1 && normalized[0].count === 2, 'sentido y confianza se comparan normalizados');

// ── El vídeo impide agrupar ──────────────────────────────────────────
const clip = [{ id: 1, video_url: '/v.mp4' }];
const withVideo = OE.group([
  ev('DOOR_OPENED', '2026-11-30T09:00:00Z', { clips: clip }),
  ev('DOOR_OPENED', '2026-11-30T09:01:00Z', { clips: clip })
]);
check(withVideo.length === 2, 'dos eventos con vídeo no se agrupan');
check(withVideo[0].grouped === false && withVideo[1].grouped === false, 'cada evento con vídeo conserva su fila');

const pendingClip = OE.group([
  ev('DOOR_OPENED', '2026-11-30T09:00:00Z', { clips: [{ id: 2, status: 'PENDING' }] }),
  ev('DOOR_OPENED', '2026-11-30T09:01:00Z', { clips: [{ id: 3, status: 'PENDING' }] })
]);
check(pendingClip.length === 2, 'un clip en preparación también impide agrupar');

const videoSplits = OE.group([
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:00:00Z'),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:01:00Z'),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:02:00Z', { clips: clip }),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:03:00Z'),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:04:00Z')
]);
check(videoSplits.length === 3, 'un evento con vídeo parte la serie en dos');
check(videoSplits[0].count === 2 && videoSplits[1].count === 1 && videoSplits[2].count === 2, 'los tramos conservan sus conteos');
check(videoSplits[1].grouped === false, 'el evento con vídeo queda solo');

// ── Casos límite ─────────────────────────────────────────────────────
check(OE.group([null]).length === 1, 'un evento nulo no rompe la lista');
check(OE.group([null, null]).length === 2, 'dos nulos no se agrupan entre sí');
check(OE.group([{}]).length === 1, 'un evento sin tipo ocupa su fila');
check(OE.group([{}, {}]).length === 2, 'los eventos sin tipo no se agrupan');

const triggerOnly = OE.group([
  { trigger: 'ENTRY', occurred_at: '2026-11-30T09:00:00Z' },
  { trigger: 'ENTRY', occurred_at: '2026-11-30T09:01:00Z' }
]);
check(triggerOnly.length === 2, 'un evento sin event_type cae en filas individuales');

const p199 = OE.group([
  ev('DOOR_OPENED', '2026-11-30T09:00:00Z'),
  ev('DOOR_OPENED', '2026-11-30T09:00:05Z'),
  ev('DOOR_CLOSED', '2026-11-30T09:00:09Z'),
  ev('DOOR_CLOSED', '2026-11-30T09:00:14Z')
]);
check(p199.length === 2, 'F199: aperturas y cierres se agrupan por su propio estado físico');
check(p199[0].count === 2 && p199[1].count === 2, 'aperturas y cierres no se mezclan');

// ── Conservación de datos ────────────────────────────────────────────
const mixed = OE.group([
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:00:00Z', { direction: 'ENTRY' }),
  ev('PRESENCE_CONFIRMED', '2026-11-30T09:01:00Z', { direction: 'ENTRY' }),
  ev('VACANCY_VERIFY_STARTED', '2026-11-30T10:00:00Z'),
  ev('VACANCY_CONFIRMED', '2026-11-30T10:01:00Z')
]);
check(mixed.reduce((n, r) => n + r.count, 0) === 4, 'ningún evento se pierde al agrupar');
check(mixed[0].firstAt === '2026-11-30T09:00:00Z' && mixed[0].lastAt === '2026-11-30T09:01:00Z', 'el rango de la serie es exacto');

// ── Utilidades ───────────────────────────────────────────────────────
check(OE.hasVideo({ clips: clip }) === true, 'hasVideo detecta clips');
check(OE.hasVideo({ clips: [] }) === false, 'un array vacío no es vídeo');
check(OE.hasVideo({}) === false, 'sin clips no hay vídeo');
check(OE.keyOf(ev('DOOR_OPENED', 'x')) === 'DOOR_OPENED|||', 'la clave incluye tipo y dimensiones vacías');
check(OE.keyOf(ev('DOOR_OPENED', 'x', { clips: clip })) === '', 'un evento con vídeo no es agrupable');
check(OE.keyOf({}) === '', 'un evento sin tipo no es agrupable');
// F199.1: el estado físico de la puerta forma parte de la serie.
check(
  OE.keyOf({ event_type: 'DOOR_MOVEMENT', direction: 'UNKNOWN', confidence: 'UNKNOWN', door_state: 'OPEN' })
    !== OE.keyOf({ event_type: 'DOOR_MOVEMENT', direction: 'UNKNOWN', confidence: 'UNKNOWN', door_state: 'CLOSED' }),
  'una apertura y un cierre históricos no se agrupan'
);

console.log('\nPassed: ' + passed + ' | Failed: ' + failed);
process.exit(failed === 0 ? 0 : 1);

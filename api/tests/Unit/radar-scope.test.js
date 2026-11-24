#!/usr/bin/env node
'use strict';

/**
 * F125/F135 — Radar Studio: detección bruta separada de la política.
 *
 * Pure logic only: no DOM, no network, no DB, no Tuya.
 *
 * Run: node api/tests/Unit/radar-scope.test.js
 */

const path = require('path');
const RadarScope = require(path.join(__dirname, '..', '..', 'public', 'assets', 'radar-scope.js'));

let passed = 0;
let failed = 0;

function check(name, cond) {
  if (cond) {
    passed++;
    console.log('  \u2705 ' + name);
  } else {
    failed++;
    console.error('  \u274c ' + name);
  }
}

// ─── Rampa de sensibilidad ───────────────────────────────────────────────
check('sens 0 → azul', RadarScope.sensitivityColor(0) === '#448aff');
check('sens 5 → verde', RadarScope.sensitivityColor(5) === '#00e676');
check('sens 9 → rojo', RadarScope.sensitivityColor(9) === '#ff5252');
check('etiqueta máxima', RadarScope.sensitivityLabel(9) === 'Máxima');

// ─── Formato y escala ────────────────────────────────────────────────────
check('formatM', RadarScope.formatM(1.5) === '1.50 m');
check('formatM inválido', RadarScope.formatM(null) === '—');
check('scaleFor usa axes', RadarScope.scaleFor({ axes: { max_m: 3.5 } }) === 3.5);
check('scaleFor acota mínimo', RadarScope.scaleFor({ axes: { max_m: 0.2 } }) === 1.5);
check('pxPerM', Math.abs(RadarScope.pxPerM({ axes: { max_m: 2 } }) - 84) < 0.001);

// ─── Presencia bruta ─────────────────────────────────────────────────────
const present = RadarScope.presenceVisual({ raw: { state: 'PRESENT' }, stats: { motion_recent: true } });
check('PRESENT → verde', present.state === 'PRESENT' && present.tone === 'ok');
const stale = RadarScope.presenceVisual({ raw: { state: 'PRESENT', stale: true }, stats: {} });
check('stale → sin datos', stale.state === 'STALE' && stale.tone === 'bad');
const motion = RadarScope.presenceVisual({ raw: { state: 'ABSENT' }, stats: { motion_recent: true } });
check('movimiento sin presencia → ámbar', motion.state === 'MOTION' && motion.tone === 'warn');
const absent = RadarScope.presenceVisual({ raw: { state: 'ABSENT' }, stats: { motion_recent: false } });
check('ABSENT → dim', absent.state === 'ABSENT' && absent.tone === 'dim');

// ─── Distancia actual ────────────────────────────────────────────────────
const fresh = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true, last_distance: 2.76, last_distance_age_s: 2 },
});
check('PRESENT usa distancia explícita', fresh.subtitle.indexOf('2.76 m') >= 0);
check('PRESENT incluye edad', fresh.ageSeconds === 1);
check('PRESENT devuelve lastDistance', fresh.lastDistance === 2.76);
const freshNoDistance = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: false },
});
check('PRESENT sin distancia → no disponible', freshNoDistance.subtitle.indexOf('distancia no disponible') >= 0);

// ─── F142.2: eco fuera de la zona ────────────────────────────────────────
const outOfZone = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true, last_distance: 3.21, last_distance_age_s: 1 },
  settings: { maximum_range: 1.5 },
  assessment: { zone: 'outside' },
  presence_decision: { outcome: 'protected', effective_presence: 'ABSENT' },
  range_evaluation: { status: 'out_of_range', reason: 'distance_above_maximum_range' },
  decision_age_seconds: 1,
});
check('F142.2 banner dice fuera de la zona',
  outOfZone.subtitle.indexOf('FUERA DE LA ZONA') >= 0 && outOfZone.subtitle.indexOf('3.21 m') >= 0);
check('F142.2 banner conserva la zona configurada', outOfZone.subtitle.indexOf('zona 1.50 m') >= 0);
const outBadge = RadarScope.operationalModel({
  presence_decision: { outcome: 'protected', effective_presence: 'ABSENT' },
  range_evaluation: { status: 'out_of_range', reason: 'distance_above_maximum_range' },
  decision_age_seconds: 1,
});
check('F142.2 badge operativo → FUERA DE ALCANCE', outBadge.state === 'OUT_OF_RANGE' && outBadge.tone === 'bad');

// ─── Banner principal: SOLO sensor (F135) ────────────────────────────────
const presentBlocked = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true, last_distance: 2.8, last_distance_age_s: 1 },
  presence_decision: { outcome: 'blocked', outcome_reason: 'no_context', effective_presence: 'ABSENT' },
  range_evaluation: { status: 'unverified', reason: 'marker_already_used' },
});
check('decisión bloqueada NO cambia el banner de detección',
  presentBlocked.state === 'PRESENT' && presentBlocked.title === 'TE DETECTA'
  && presentBlocked.tone === 'ok');

const presentStaleDecision = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true, last_distance: 2.8, last_distance_age_s: 1 },
  presence_decision: { outcome: 'unverified', effective_presence: 'ABSENT', event_at: '2020-01-01 00:00:00' },
  range_evaluation: { status: 'unverified', reason: 'zero_dp9' },
});
check('decisión unverified NO cambia el banner de detección',
  presentStaleDecision.title === 'TE DETECTA' && presentStaleDecision.tone === 'ok');

const absentStalePresent = RadarScope.detectionModel({
  raw: { state: 'ABSENT', age_seconds: 1 },
  stats: { motion_recent: false },
  presence_decision: { outcome: 'applied', effective_presence: 'PRESENT' },
});
check('decisión antigua PRESENT no convierte ABSENT en presencia',
  absentStalePresent.state === 'ABSENT' && absentStalePresent.title === 'NO TE DETECTA');

const staleRaw = RadarScope.detectionModel({ raw: { state: 'UNKNOWN', stale: true, age_seconds: 120 }, stats: {} });
check('raw viejo → RADAR SIN REPORTES', staleRaw.state === 'NO_DATA' && staleRaw.title === 'RADAR SIN REPORTES');

const pipelineDown = RadarScope.detectionModel({
  raw: { state: 'UNKNOWN', stale: true, age_seconds: 9000 },
  stats: {},
  pipeline: { enabled: true, healthy: false, state: 'stopped' },
});
check('pipeline caído → INGESTA ZIGBEE DETENIDA',
  pipelineDown.state === 'PIPELINE_DOWN' && pipelineDown.title === 'INGESTA ZIGBEE DETENIDA');

const pipelineDisabled = RadarScope.detectionModel({
  raw: { state: 'UNKNOWN', stale: true, age_seconds: 9000 },
  stats: {},
  pipeline: { enabled: false, healthy: false, state: 'disabled' },
});
check('pipeline deshabilitado no genera aviso de ingesta',
  pipelineDisabled.state === 'NO_DATA' && pipelineDisabled.title === 'RADAR SIN REPORTES');

const nullModel = RadarScope.detectionModel(null);
check('sin scope → SIN DATOS', nullModel.title === 'SIN DATOS' && nullModel.tone === 'dim');

// ─── Política operativa separada (F135) ─────────────────────────────────
const opApplied = RadarScope.operationalModel({
  presence_decision: { apply: true, outcome: 'applied', effective_presence: 'PRESENT' },
});
check('aplicada → APLICADA verde', opApplied.state === 'APPLIED' && opApplied.tone === 'ok');
const opBlocked = RadarScope.operationalModel({
  presence_decision: { apply: false, outcome: 'blocked', outcome_reason: 'no_context', effective_presence: 'ABSENT' },
});
check('bloqueada → BLOQUEADA POR POLÍTICA', opBlocked.state === 'BLOCKED' && opBlocked.tone === 'warn');
check('bloqueada explica la política', opBlocked.detail.indexOf('política') >= 0);
const opUnverified = RadarScope.operationalModel({
  presence_decision: { outcome: 'unverified', outcome_reason: 'zero_dp9', effective_presence: 'ABSENT' },
  range_evaluation: { status: 'unverified', reason: 'zero_dp9' },
});
check('sin DP9 → COMPROBANDO ALCANCE', opUnverified.state === 'UNVERIFIED' && opUnverified.tone === 'warn');
const opDoorFallback = RadarScope.operationalModel({
  presence_decision: { apply: true, outcome: 'applied', effective_presence: 'PRESENT', evidence_reason: 'dp1_without_dp9_door_corroborated' },
  range_evaluation: { status: 'in_range', reason: 'dp1_without_dp9_door_corroborated', distance_m: null },
});
check('fallback por puerta → APLICADA', opDoorFallback.state === 'APPLIED' && opDoorFallback.tone === 'ok');
const opOut = RadarScope.operationalModel({
  presence_decision: { outcome: 'out_of_range', effective_presence: 'ABSENT' },
  range_evaluation: { status: 'out_of_range', reason: 'distance_above_maximum_range', distance_m: 3.2, maximum_range_m: 2.0 },
});
check('fuera de alcance → FUERA DE ALCANCE', opOut.state === 'OUT_OF_RANGE' && opOut.tone === 'bad');
const opMaintainedAbsent = RadarScope.operationalModel({
  presence_decision: { outcome: 'maintained', effective_presence: 'ABSENT' },
});
check('ausencia mantenida → AUSENCIA MANTENIDA', opMaintainedAbsent.state === 'ABSENT' && opMaintainedAbsent.tone === 'dim');
const opNone = RadarScope.operationalModel({});
check('sin decisión → SIN DECISIÓN', opNone.state === 'NONE' && opNone.tone === 'dim');
const opStale = RadarScope.operationalModel({
  decision_age_seconds: 600,
  stale_seconds: 30,
  presence_decision: { outcome: 'unverified', effective_presence: 'ABSENT', event_at: '2020-01-01 00:00:00' },
});
check('decisión antigua → SIN DECISIÓN RECIENTE',
  opStale.state === 'STALE' && opStale.title === 'SIN DECISIÓN RECIENTE');

// ─── Histograma radial ───────────────────────────────────────────────────
const hist = RadarScope.histogram([
  { distance_m: 1.0 }, { distance_m: 1.0 }, { distance_m: 2.0 },
], 0.25);
check('histograma agrupa 1.0 m', hist.bins[1] === 2);
check('histograma agrupa 2.0 m', hist.bins[2] === 1);
check('histograma máximo', hist.max === 2);

// ─── SVG honesto ────────────────────────────────────────────────────────
const baseScope = {
  settings: { maximum_range: 3, minimum_range: 0.6, radar_sensitivity: 7, fading_time: 15.5, detection_delay: 0.1 },
  axes: { max_m: 3.5 },
  stats: {},
  series: [],
  stale_seconds: 30,
  raw: { state: 'ABSENT' },
};
const svg = RadarScope.buildSvg(Object.assign({}, baseScope, { raw: { state: 'ABSENT' } }));
check('SVG contiene svg', svg.indexOf('<svg') === 0);
check('SVG contiene sensor', svg.indexOf('RADAR') >= 0);
check('SVG contiene leyenda honesta', svg.indexOf('no informa ángulo') >= 0);
check('SVG ABSENT pinta anillo rojo tenue', svg.indexOf('#ff5252') >= 0);
const svgPresent = RadarScope.buildSvg(Object.assign({}, baseScope, {
  raw: { state: 'PRESENT' }, stats: { motion_recent: true }, series: [{ distance_m: 1.2 }],
}));
check('SVG con PRESENT pinta glow', svgPresent.indexOf('scope-presence') >= 0);
const svgStale = RadarScope.buildSvg(Object.assign({}, baseScope, { raw: { state: 'UNKNOWN', stale: true } }));
check('SVG STALE pinta anillo gris', svgStale.indexOf('#8a8aa0') >= 0);
const svgOut = RadarScope.buildSvg(Object.assign({}, baseScope, {
  raw: { state: 'PRESENT' }, stats: { motion_recent: true },
  range_evaluation: { status: 'out_of_range', reason: 'distance_above_maximum_range', distance_m: 3.2, maximum_range_m: 2.0 },
}));
check('SVG fuera de alcance no pinta glow verde', svgOut.indexOf('scope-presence') < 0);
check('SVG fuera de alcance marca bloqueo', svgOut.indexOf('scope-range-blocked') >= 0);
check('SVG sin scope devuelve vacío', RadarScope.buildSvg(null) === '');

// ─── Utilidades de decisión ──────────────────────────────────────────────
check('outcomeOf reconoce el resultado final',
  RadarScope.outcomeOf({ outcome: 'pending_absent' }) === 'pending_absent'
  && RadarScope.outcomeOf({ apply: true }) === 'applied'
  && RadarScope.outcomeOf({ apply: false, discard_reason: 'candidate_absent' }) === 'pending_absent');
check('reasonText explica no_context',
  RadarScope.reasonText('no_context').indexOf('política') >= 0);

// ─── F140 · Buffer de detección y eco fuera de alcance ──────────────────
const bufferPayload = {
  window_s: 5,
  history_s: 60,
  maximum_range_m: 2.5,
  thresholds: { probable_pct: 35, strong_pct: 90, door_cycle_pct: 5 },
  level: 'probable',
  reasons: ['probable_activity', 'distance_inside'],
  transitions: 1,
  episodes: 0,
  last_frame_ms: 100000,
  stale_ms: 30000,
  segments: [
    { from_ms: 95000, to_ms: 96000, state: 'absent' },
    { from_ms: 96000, to_ms: null, state: 'present' },
  ],
  history_segments: [
    { from_ms: 40000, to_ms: 70000, state: 'absent' },
    { from_ms: 70000, to_ms: null, state: 'present' },
  ],
  distances: [
    { at_ms: 96500, distance_m: 1.8, zone: 'inside' },
    { at_ms: 97000, distance_m: 3.4, zone: 'outside' },
  ],
  out_of_range: { distance_m: 3.4, beyond_m: 0.9, zone: 'outside', at_ms: 97000, age_s: 3, same_config: true },
  now: { at_ms: 100000, presence_pct: 80, current_episode_s: 4.0 },
};

const bufModel = RadarScope.bufferModel(bufferPayload, 100000);
check('bufferModel existe', !!bufModel);
check('bufferModel presencia 80 %', bufModel.presence_pct === 80);
check('bufferModel tono ok con probable 35', bufModel.tone === 'ok');
check('bufferModel nivel legible', bufModel.levelLabel === 'PROBABLE');
check('bufferModel tramos con color', bufModel.segments[0].color === '#ff5252' && bufModel.segments[1].color === '#00e676');
check('bufferModel anchos suman 100', Math.abs(bufModel.segments.reduce((a, s) => a + s.width_pct, 0) - 100) < 0.01);
check('bufferModel motivos legibles', bufModel.reasons[0].indexOf('actividad') >= 0);

const closedPayload = Object.assign({}, bufferPayload, {
  segments: [
    { from_ms: 95000, to_ms: 98000, state: 'present' },
    { from_ms: 98000, to_ms: null, state: 'absent' },
  ],
});
check('tramo cerrado: 60 % a los 100 s', RadarScope.bufferModel(closedPayload, 100000).presence_pct === 60);
check('al deslizar 2 s el % baja', RadarScope.bufferModel(closedPayload, 102000).presence_pct === 20);
const bufSlide = RadarScope.bufferModel(bufferPayload, 102000);
check('al deslizar el tramo present sigue abierto', bufSlide.segments[bufSlide.segments.length - 1].state === 'present');

const bufGrey = RadarScope.bufferModel(Object.assign({}, bufferPayload, { last_frame_ms: 1000 }), 100000);
check('buffer viejo se pinta en gris', bufGrey.hasData === false && bufGrey.tone === 'dim');
check('buffer viejo sin % falso', bufGrey.presence_pct === 0);

check('bufferModel sin buffer → null', RadarScope.bufferModel(null, 1) === null);
check('bufferModel sin tramos → null', RadarScope.bufferModel({ segments: [] }, 1) === null);

const oorModel = RadarScope.outOfRangeModel(bufferPayload, 102000);
check('eco fuera de alcance con edad', oorModel && oorModel.age_s === 5);
check('eco fuera de alcance con exceso', oorModel && oorModel.beyond_m === 0.9);
check('eco fuera de alcance con texto', oorModel.label.indexOf('3.40 m') >= 0 && oorModel.label.indexOf('alcance 2.50 m') >= 0);
check('sin eco fuera → null', RadarScope.outOfRangeModel({ out_of_range: null }, 1) === null);

const histModel = RadarScope.bufferHistoryModel(bufferPayload, 100000);check('histórico usa history_s', histModel.window_s === 60);
check('histórico con tramos', histModel.segments.length >= 2);

// ─── F140 · Tramos reconstruidos desde intervalos crudos ────────────────
const intervalBuffer = {
  window_s: 5,
  history_s: 60,
  thresholds: { probable_pct: 35, strong_pct: 90, door_cycle_pct: 5 },
  level: 'probable',
  last_frame_ms: 100000,
  stale_ms: 30000,
  first_evidence_ms: 90000,
  intervals: [
    { from_ms: 90000, to_ms: 97000 },
    { from_ms: 97000, to_ms: null },
  ],
  distances: [],
  out_of_range: null,
  now: { at_ms: 100000, presence_pct: 100, current_episode_s: 3 },
};
const ivModel = RadarScope.bufferModel(intervalBuffer, 100000);
check('intervalos: 100 % con presencia continua', ivModel.presence_pct === 100);
check('intervalos: tramo present abierto', ivModel.segments[ivModel.segments.length - 1].state === 'present');
const ivLate = RadarScope.bufferModel(intervalBuffer, 140000);
check('intervalos: tras la frescura todo gris', ivLate.hasData === false && ivLate.tone === 'dim');
const ivOld = RadarScope.bufferModel(Object.assign({}, intervalBuffer, {
  intervals: [{ from_ms: 90000, to_ms: 96000 }],
}), 100000);
check('intervalos: presencia que se escapa baja el %', ivOld.presence_pct === 20 && ivOld.tone === 'warn');
const ivNone = RadarScope.bufferModel(Object.assign({}, intervalBuffer, {
  intervals: [], first_evidence_ms: null, last_frame_ms: 100000,
}), 100000);
check('intervalos: sin evidencia es nodata', ivNone.hasData === false && ivNone.segments[0].state === 'nodata');
check('intervalos: el intervalo cerrado se ve', ivOld.segments.some((s) => s.state === 'present'));

const svgBuffer = RadarScope.buildSvg(Object.assign({}, baseScope, {
  out_of_range: bufferPayload.out_of_range,
}));
check('SVG pinta eco fuera de alcance', svgBuffer.indexOf('scope-out-of-range') >= 0);
check('SVG etiqueta la distancia del eco', svgBuffer.indexOf('eco fuera 3.40 m') >= 0);

// ── F142.1: política DP1/DP9 en el buffer ────────────────────────────────
const shadowBuffer = Object.assign({}, bufferPayload, {
  consistency: {
    status: 'contradicted',
    effective_mode: 'shadow',
    requested_mode: 'shadow',
    sample_count: 9,
    inside_count: 0,
    border_count: 1,
    outside_count: 8,
    outside_fraction: 0.889,
    span_s: 11.5,
    window_s: 15,
    maximum_range_m: 1.5,
    would_signal: 'UNKNOWN',
    effective_signal: 'PRESENT',
    reasons: ['sustained_outside', 'dp1_present', 'shadow_only'],
  },
});
const shadowModel = RadarScope.bufferModel(shadowBuffer, 100000);
check('consistency: existe en el modelo', !!shadowModel.consistency);
check('consistency: etiqueta de contradicción', shadowModel.consistency.label === 'CONTRADICCIÓN SOSTENIDA');
check('consistency: shadow observa', shadowModel.consistency.observing === true);
check('consistency: shadow no aplica', shadowModel.consistency.enforces === false);
check('consistency: porcentaje exterior', shadowModel.consistency.outside_pct === 89);
check('consistency: texto distingue shadow', /todavía no gobierna/.test(shadowModel.consistency.text));
check('consistency: motivos traducidos', shadowModel.consistency.reasons.indexOf('mayoría de lecturas fuera de alcance') >= 0);

const enforcedBuffer = Object.assign({}, bufferPayload, {
  consistency: {
    status: 'contradicted',
    effective_mode: 'enforce',
    requested_mode: 'enforce',
    sample_count: 9,
    inside_count: 0,
    border_count: 0,
    outside_count: 9,
    outside_fraction: 1,
    span_s: 12,
    window_s: 15,
    maximum_range_m: 1.5,
    would_signal: 'UNKNOWN',
    effective_signal: 'UNKNOWN',
    reasons: ['sustained_outside', 'dp1_present', 'enforced'],
  },
});
const enforcedModel = RadarScope.bufferModel(enforcedBuffer, 100000);
check('consistency: enforce aplica', enforcedModel.consistency.enforces === true);
check('consistency: tono de alarma', enforcedModel.consistency.tone === 'bad');
check('consistency: texto de señal desconocida', /DESCONOCIDA/.test(enforcedModel.consistency.text));

const insufficientModel = RadarScope.bufferModel(Object.assign({}, bufferPayload, {
  consistency: { status: 'insufficient', effective_mode: 'shadow', sample_count: 2, outside_fraction: 0.5 },
}), 100000);
check('consistency: insuficiente se explica', /muestras suficientes/.test(insufficientModel.consistency.text));
check('consistency: insuficiente avisa', insufficientModel.consistency.tone === 'warn');

const disabledModel = RadarScope.bufferModel(Object.assign({}, bufferPayload, {
  consistency: { status: 'disabled', effective_mode: 'off', sample_count: 0 },
}), 100000);
check('consistency: desactivada se etiqueta', disabledModel.consistency.label === 'SIN POLÍTICA');
check('consistency: desactivada no alarma', disabledModel.consistency.tone === 'dim');

const noConsistency = RadarScope.bufferModel(Object.assign({}, bufferPayload, { consistency: null }), 100000);
check('consistency: ausente no rompe el modelo', noConsistency.consistency === null);

// ─── F142.3: la DP9 manda en el modelo con distancia fiable ──────────────
const authoritativeModel = RadarScope.bufferModel(Object.assign({}, bufferPayload, {
  consistency: {
    status: 'contradicted',
    effective_mode: 'enforce',
    effective_signal: 'ABSENT',
    authority: 'absent',
    median_distance_m: 3.55,
    median_outside: true,
    sample_count: 8,
    outside_count: 8,
    outside_fraction: 1,
    span_s: 14,
    reasons: ['sustained_outside', 'dp1_present', 'enforced', 'median_outside', 'authority_absent'],
  },
}), 100000);
check('F142.3 contradicción aplicada como ausencia', authoritativeModel.consistency.authoritative_absent === true);
check('F142.3 tono de fallo, no de aviso', authoritativeModel.consistency.tone === 'bad');
check('F142.3 explica que la distancia manda', /AUSENCIA/.test(authoritativeModel.consistency.text));
check('F142.3 muestra la mediana', authoritativeModel.consistency.median_distance_m === 3.55);
check('F142.3 expone la autoridad', authoritativeModel.consistency.authority === 'absent');

const unknownModel = RadarScope.bufferModel(Object.assign({}, bufferPayload, {
  consistency: {
    status: 'contradicted',
    effective_mode: 'enforce',
    effective_signal: 'UNKNOWN',
    authority: 'unknown',
    sample_count: 8,
    outside_count: 8,
    outside_fraction: 1,
  },
}), 100000);
check('F142.3 sin autoridad sigue siendo DESCONOCIDA', unknownModel.consistency.authoritative_absent === false);
check('F142.3 sin autoridad no es tono de fallo', unknownModel.consistency.tone === 'bad');

check('F142.3 motivos nuevos traducidos',
  RadarScope.consistencyReasonText('authority_absent').indexOf('distancia') >= 0
  && RadarScope.consistencyReasonText('median_guard').length > 0);

// ─── F142.3: banner de detección fuera de zona ──────────────────────────
const outsideBanner = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true, last_distance: 4.54, last_distance_age_s: 1 },
  settings: { maximum_range: 1.5 },
  assessment: { zone: 'outside' },
});
check('F142.3 banner no pinta fuera de zona como verde',
  outsideBanner.tone === 'warn' && outsideBanner.title === 'DETECTA FUERA DE ZONA');
check('F142.3 banner conserva la distancia y la zona',
  outsideBanner.subtitle.indexOf('4.54 m') >= 0 && outsideBanner.subtitle.indexOf('zona 1.50 m') >= 0);

const insideBanner = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true, last_distance: 1.1, last_distance_age_s: 1 },
  settings: { maximum_range: 1.5 },
  assessment: { zone: 'inside' },
});
check('F142.3 dentro de zona sigue verde', insideBanner.tone === 'ok' && insideBanner.title === 'TE DETECTA');

// F142.4: invariante del banner. La mediana histórica no puede volver verde
// una distancia actual que el propio banner muestra por encima del máximo.
const currentOutsideMedianInside = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true, last_distance: 2.39, last_distance_age_s: 0 },
  settings: { maximum_range: 2.10 },
  radar: { zone: 'outside' },
  buffer: {
    consistency: {
      authority: 'absent',
      median_distance_m: 1.95,
      median_outside: false,
    },
  },
});
check('F142.4 distancia visible exterior nunca muestra TE DETECTA',
  currentOutsideMedianInside.title === 'DETECTA FUERA DE ZONA'
  && currentOutsideMedianInside.tone === 'warn'
  && currentOutsideMedianInside.subtitle.indexOf('2.39 m') >= 0);

const borderIsOutside = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true },
  settings: { maximum_range: 2.10 },
  radar: { zone: 'border' },
});
check('F142.4 zona border sin distancia visible tampoco queda verde',
  borderIsOutside.title === 'DETECTA FUERA DE ZONA' && borderIsOutside.tone === 'warn');

const medianOutsideNoCurrent = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true },
  settings: { maximum_range: 2.10 },
  buffer: {
    consistency: {
      authority: 'absent',
      median_distance_m: 2.42,
      median_outside: true,
    },
  },
});
check('F142.4 mediana exterior protege el banner si falta distancia actual',
  medianOutsideNoCurrent.title === 'DETECTA FUERA DE ZONA'
  && medianOutsideNoCurrent.subtitle.indexOf('mediana fuera') >= 0);

const outsideSvgWithoutGate = RadarScope.buildSvg({
  raw: { state: 'PRESENT', age_seconds: 1 },
  stats: { motion_recent: true, last_distance: 2.39, last_distance_age_s: 0 },
  settings: { maximum_range: 2.10, minimum_range: 0.6, radar_sensitivity: 6 },
  axes: { max_m: 6 },
  radar: { zone: 'outside' },
  series: [],
});
check('F142.4 croquis sin range_evaluation tampoco pinta halo verde',
  outsideSvgWithoutGate.indexOf('scope-range-blocked') >= 0
  && outsideSvgWithoutGate.indexOf('scope-presence') < 0);

check('consistency: motivo de contradicción traducido en el buffer', RadarScope.bufferReasonText('distance_contradiction').indexOf('señal desconocida') >= 0);

// ─── F125.1.7: la edad del DP1 no rejuvenece un eco DP9 ──────────────────
const evidenceFresh = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 0 },
  stats: { motion_recent: true },
  distance_evidence: { fresh: true, distance_m: 0.94, age_seconds: 2 },
});
check('F125.1.7 evidencia fresca se muestra',
  evidenceFresh.subtitle.indexOf('0.94 m') >= 0 && evidenceFresh.lastDistance === 0.94);

const evidenceExpired = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 0 },
  stats: { motion_recent: true, last_distance: 0.94, last_distance_age_s: 0 },
  distance_evidence: { fresh: false, distance_m: 0.94, age_seconds: 47 },
});
check('F125.1.7 evidencia caducada no pinta distancia',
  evidenceExpired.subtitle.indexOf('0.94') < 0
  && evidenceExpired.subtitle.indexOf('distancia no disponible') >= 0
  && evidenceExpired.lastDistance === null);

const echoWithoutPresence = RadarScope.detectionModel({
  raw: { state: 'ABSENT', age_seconds: 0 },
  stats: { motion_recent: true, last_distance: 0.94, last_distance_age_s: 3 },
  distance_evidence: { fresh: true, distance_m: 0.94, age_seconds: 3 },
});
check('F125.1.7 eco sin presencia se rotula como eco, no como movimiento',
  echoWithoutPresence.title === 'ECO RECIENTE SIN PRESENCIA'
  && echoWithoutPresence.subtitle.indexOf('Último eco a 0.94 m') >= 0
  && echoWithoutPresence.subtitle.indexOf('no confirma presencia') >= 0);

const incident = RadarScope.detectionModel({
  raw: { state: 'ABSENT', age_seconds: 0 },
  stats: { motion_recent: true, last_distance: 0.94, last_distance_age_s: 0 },
  distance_evidence: {
    fresh: false, distance_m: 0.94, age_seconds: 41, marker: 'v1|mwm4iz83|4706|0.940|push',
  },
});
check('F125.1.7 incidente HOTEL1: eco cacheado no aparece como actual',
  incident.subtitle.indexOf('0.94') < 0 && incident.lastDistance === null
  && incident.title === 'ECO RECIENTE SIN PRESENCIA');

const noAge = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 0 },
  stats: { motion_recent: true },
  last_distance: 1.14,
});
check('F125.1.7 distancia sin edad no se acepta', noAge.lastDistance === null
  && noAge.subtitle.indexOf('distancia no disponible') >= 0);

const seriesAge = RadarScope.detectionModel({
  raw: { state: 'PRESENT', age_seconds: 0 },
  stats: { motion_recent: true },
  series: [{ distance_m: 1.14, age_s: 4 }],
});
check('F125.1.7 la serie con edad sigue siendo válida',
  seriesAge.lastDistance === 1.14 && seriesAge.subtitle.indexOf('1.14 m') >= 0);

console.log('\nTotal: ' + passed + ' passed, ' + failed + ' failed');
process.exit(failed === 0 ? 0 : 1);

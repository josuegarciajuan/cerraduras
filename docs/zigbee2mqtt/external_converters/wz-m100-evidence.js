'use strict';

/**
 * F142 — evidencia del WZ-M100 (Wenzhi, `_TZE204_laokfqwu`).
 *
 * Mismo contrato de marcadores que el conversor del ZY-M100-S_2:
 *  - `f107_distance_report` para el DP 9 (target_distance), F108;
 *  - `f107_presence_report` para el DP 1 (presence), F111.
 *
 * Un marcador cambia con cada reporte real, aunque el valor sea igual, y se
 * mantiene idéntico si Zigbee2MQTT republica el estado cacheado por otro
 * atributo. El parser PHP (`RadarDistanceReport`/`RadarPresenceReport`) es
 * común: los dos conversores deben producir marcadores idénticos.
 *
 * Los nombres y datapoints son los de la definición nativa de Zigbee2MQTT para
 * este modelo. Los ajustes conservan el nombre del fabricante (`sensitivity`,
 * `interval_time`); la traducción al vocabulario del sistema la hace el
 * backend con el perfil `wz-m100` de `config/radar-models.json`. Así el
 * sistema funciona igual si este conversor no está cargado.
 */

const exposes = require('zigbee-herdsman-converters/lib/exposes');
const tuya = require('zigbee-herdsman-converters/lib/tuya');

const e = exposes.presets;
const ea = exposes.access;

const SESSION = Date.now().toString(36);
const seen = new Map();
let counter = 0;
let presenceCounter = 0;

function isDuplicate(seq, txn) {
  const key = `${seq ?? ''}|${txn ?? ''}`;
  if (key === '|') return false;
  const now = Date.now();
  for (const [k, expires] of seen) {
    if (expires < now) seen.delete(k);
  }
  if (seen.has(key)) return true;
  seen.set(key, now + 10000);
  return false;
}

function decodeDistance(dp) {
  try {
    const buf = Buffer.isBuffer(dp.data) ? dp.data : Buffer.from(dp.data || []);
    if (buf.length === 4) return buf.readInt32BE(0) / 100;
    if (buf.length === 2) return buf.readInt16BE(0) / 100;
    if (buf.length === 1) return buf.readInt8(0) / 100;
  } catch (_) {
    return null;
  }
  return null;
}

function decodePresence(dp) {
  try {
    const buf = Buffer.isBuffer(dp.data) ? dp.data : Buffer.from(dp.data || []);
    if (buf.length === 1) return buf.readUInt8(0) !== 0;
    if (buf.length === 4) return buf.readUInt32BE(0) !== 0;
  } catch (_) {
    return null;
  }
  return null;
}

const fzDistanceReport = {
  cluster: 'manuSpecificTuya',
  type: [
    'commandDataReport',
    'commandDataResponse',
    'commandActiveStatusReport',
    'commandActiveStatusReportAlt',
  ],
  convert: (model, msg) => {
    const dpValues = msg.data.dpValues || [];
    const distanceDp = dpValues.find((d) => d.dp === 9);
    const presenceDp = dpValues.find((d) => d.dp === 1);
    if (!distanceDp && !presenceDp) return {};
    if (isDuplicate(msg.data.seq, msg.meta && msg.meta.zclTransactionSequenceNumber)) return {};

    const out = {};

    if (presenceDp) {
      const present = decodePresence(presenceDp);
      if (present !== null) {
        presenceCounter += 1;
        out.f107_presence_report = `p1|${SESSION}|${presenceCounter}|${present ? 'PRESENT' : 'ABSENT'}|push`;
      }
    }

    if (distanceDp) {
      const value = decodeDistance(distanceDp);
      if (value !== null && Number.isFinite(value) && value >= 0) {
        counter += 1;
        out.f107_distance_report = `v1|${SESSION}|${counter}|${value.toFixed(3)}|push`;
      }
    }

    return out;
  },
};

const definition = {
  fingerprint: tuya.fingerprint('TS0601', ['_TZE204_laokfqwu']),
  model: 'WZ-M100',
  vendor: 'Wenzhi',
  description: 'Human presence sensor (F142 DP1/DP9 evidence)',
  extend: [tuya.modernExtend.tuyaBase({ dp: true })],
  fromZigbee: [fzDistanceReport],
  exposes: [
    e.illuminance(),
    e.presence(),
    e.numeric('target_distance', ea.STATE).withValueMin(0).withValueMax(10).withValueStep(0.01)
      .withDescription('Distance to target').withUnit('m'),
    e.numeric('sensitivity', ea.STATE_SET).withValueMin(1).withValueMax(9).withValueStep(1)
      .withDescription('sensitivity of the radar'),
    e.numeric('minimum_range', ea.STATE_SET).withValueMin(0).withValueMax(10).withValueStep(0.1)
      .withDescription('minimum detection range').withUnit('m'),
    e.numeric('maximum_range', ea.STATE_SET).withValueMin(0).withValueMax(10).withValueStep(0.1)
      .withDescription('maximum detection range').withUnit('m'),
    e.numeric('interval_time', ea.STATE_SET).withValueMin(1).withValueMax(3600).withValueStep(1)
      .withDescription('interval_time').withUnit('s'),
    e.numeric('detection_delay', ea.STATE_SET).withValueMin(0).withValueMax(10).withValueStep(0.1)
      .withDescription('detection delay').withUnit('s'),
    e.numeric('fading_time', ea.STATE_SET).withValueMin(5).withValueMax(1500).withValueStep(5)
      .withDescription('presence timeout').withUnit('s'),
    e.text('f107_distance_report', ea.STATE).withDescription('F142: identity of the last DP 9 report'),
    e.text('f107_presence_report', ea.STATE).withDescription('F142: identity of the last DP 1 presence report'),
  ],
  meta: {
    tuyaDatapoints: [
      [1, 'presence', tuya.valueConverter.trueFalse1],
      [2, 'sensitivity', tuya.valueConverter.raw],
      [3, 'minimum_range', tuya.valueConverter.divideBy100],
      [4, 'maximum_range', tuya.valueConverter.divideBy100],
      [9, 'target_distance', tuya.valueConverter.divideBy100],
      [103, 'illuminance', tuya.valueConverter.raw],
      [104, 'interval_time', tuya.valueConverter.raw],
      [105, 'detection_delay', tuya.valueConverter.divideBy10],
      [106, 'fading_time', tuya.valueConverter.divideBy10],
    ],
  },
};

module.exports = [definition];

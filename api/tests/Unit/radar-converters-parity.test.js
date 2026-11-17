'use strict';

/**
 * F142 — paridad de marcadores entre conversores de radar.
 *
 * El parser PHP (`RadarPresenceReport`, `RadarDistanceReport`) es único para
 * todos los modelos. Este test carga los dos conversores externos con un
 * Zigbee2MQTT simulado, les pasa las mismas tramas DP 1 y DP 9 y exige que
 * produzcan marcadores con el mismo formato y contenido.
 *
 * Si alguien cambia el concepto del marcador (prefijo, campos, origen), tiene
 * que cambiar los dos conversores a la vez o este test falla.
 *
 * Uso: node tests/Unit/radar-converters-parity.test.js
 */

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const ROOT = path.resolve(__dirname, '..', '..', '..');
const CONVERTERS = {
  'zy-m100': path.join(ROOT, 'docs/zigbee2mqtt/external_converters/zy-m100-distance-evidence.js'),
  'wz-m100': path.join(ROOT, 'docs/zigbee2mqtt/external_converters/wz-m100-evidence.js'),
};

let pass = 0;
let fail = 0;
function ok(label, condition) {
  if (condition) { pass++; console.log(`  ✅ ${label}`); } else { fail++; console.log(`  ❌ ${label}`); }
}
function same(label, actual, expected) {
  const a = JSON.stringify(actual);
  const e = JSON.stringify(expected);
  if (a === e) { pass++; console.log(`  ✅ ${label}`); } else { fail++; console.log(`  ❌ ${label} — expected ${e}, got ${a}`); }
}

// ---- Zigbee2MQTT mínimo para cargar un conversor ----
const builder = () => {
  const b = {
    withDescription: () => b,
    withUnit: () => b,
    withValueMin: () => b,
    withValueMax: () => b,
    withValueStep: () => b,
  };
  return b;
};
const exposes = {
  presets: {
    illuminance: builder,
    presence: builder,
    text: builder,
    numeric: builder,
  },
  access: { STATE: 1, STATE_SET: 3 },
};
const tuya = {
  fingerprint: (model, manufacturers) => ({ model, manufacturers }),
  modernExtend: { tuyaBase: () => ({}) },
  valueConverter: {
    trueFalse1: {}, raw: {}, divideBy100: {}, divideBy10: {},
  },
};

function loadConverter(file) {
  const src = fs.readFileSync(file, 'utf8');
  const module = { exports: {} };
  const fakeRequire = (name) => {
    if (name === 'zigbee-herdsman-converters/lib/exposes') return exposes;
    if (name === 'zigbee-herdsman-converters/lib/tuya') return tuya;
    throw new Error(`require inesperado: ${name}`);
  };
  const fn = new Function('require', 'module', 'exports', '__filename', src);
  fn(fakeRequire, module, module.exports, file);
  const list = module.exports;
  if (!Array.isArray(list) || !list[0]) throw new Error('conversor sin definición: ' + file);
  return list[0];
}

function dp(dp, bytes) {
  return { dp, data: Buffer.from(bytes) };
}

function markerFrame(def, dpValues, seq, txn) {
  const fz = (def.fromZigbee || [])[0];
  if (!fz) return {};
  return fz.convert({}, { data: { dpValues, seq }, meta: { zclTransactionSequenceNumber: txn } }) || {};
}

console.log('F142 · paridad de conversores de radar');
for (const [id, file] of Object.entries(CONVERTERS)) {
  ok(`${id}: el conversor existe`, fs.existsSync(file));
}
if (fail > 0) process.exit(1);

const zy = loadConverter(CONVERTERS['zy-m100']);
const wz = loadConverter(CONVERTERS['wz-m100']);

ok('ZY declara el fabricante del radar de producción', zy.fingerprint.manufacturers.includes('_TZE204_qasjif9e'));
ok('WZ declara su fabricante', wz.fingerprint.manufacturers.includes('_TZE204_laokfqwu'));
ok('los dos son TS0601', zy.fingerprint.model === 'TS0601' && wz.fingerprint.model === 'TS0601');

// Misma trama: DP1 PRESENT y DP9 2,71 m.
const frame = [dp(1, [1]), dp(9, [0, 0, 1, 0x0f])];
const zyOut = markerFrame(zy, frame, 101, 11);
const wzOut = markerFrame(wz, frame, 101, 11);

ok('ZY emite el marcador de presencia', typeof zyOut.f107_presence_report === 'string');
ok('WZ emite el marcador de presencia', typeof wzOut.f107_presence_report === 'string');
ok('ZY emite el marcador de distancia', typeof zyOut.f107_distance_report === 'string');
ok('WZ emite el marcador de distancia', typeof wzOut.f107_distance_report === 'string');

const presenceShape = /^p1\|[a-z0-9]+\|\d+\|(PRESENT|ABSENT)\|(push|unattributed)$/;
const distanceShape = /^v1\|[a-z0-9]+\|\d+\|(\d+\.\d{3})\|(push|query|unattributed)$/;
ok('el marcador de presencia del ZY cumple el formato común', presenceShape.test(zyOut.f107_presence_report));
ok('el marcador de presencia del WZ cumple el formato común', presenceShape.test(wzOut.f107_presence_report));
ok('el marcador de distancia del ZY cumple el formato común', distanceShape.test(zyOut.f107_distance_report));
ok('el marcador de distancia del WZ cumple el formato común', distanceShape.test(wzOut.f107_distance_report));

const splitMarker = (m) => {
  const [, session, counter, value, origin] = m.split('|');
  return { session: Boolean(session), counter: Number(counter), value, origin };
};
const zyPresence = splitMarker(zyOut.f107_presence_report);
const wzPresence = splitMarker(wzOut.f107_presence_report);
same('los dos conversores dicen el mismo estado', wzPresence.value, zyPresence.value);
same('los dos conversores usan el origen push', wzPresence.origin, 'push');
same('los dos conversores numeran con un entero', wzPresence.counter, 1);

const zyDistance = splitMarker(zyOut.f107_distance_report);
const wzDistance = splitMarker(wzOut.f107_distance_report);
same('los dos conversores dan la misma distancia', wzDistance.value, zyDistance.value);
same('la distancia se da con 3 decimales', wzDistance.value, '2.710');

// Trama de ausencia y distancia cero.
const absentFrame = [dp(1, [0]), dp(9, [0, 0, 0, 0])];
const zyAbsent = markerFrame(zy, absentFrame, 102, 12);
const wzAbsent = markerFrame(wz, absentFrame, 102, 12);
same('ausencia: mismo valor en los dos', splitMarker(wzAbsent.f107_presence_report).value, 'ABSENT');
same('ausencia: mismo valor en los dos (ZY)', splitMarker(zyAbsent.f107_presence_report).value, 'ABSENT');
same('distancia 0: mismo valor en los dos', splitMarker(wzAbsent.f107_distance_report).value, '0.000');

// Los ajustes de cada modelo se publican con su nombre nativo: el WZ no debe
// renombrar `sensitivity` a `radar_sensitivity` (lo hace el backend).
const wzNames = (wz.meta.tuyaDatapoints || []).map((row) => row[1]);
const zyNames = (zy.meta.tuyaDatapoints || []).map((row) => row[1]);
ok('el WZ expone sensitivity con el nombre nativo', wzNames.includes('sensitivity'));
ok('el ZY expone radar_sensitivity con el nombre nativo', zyNames.includes('radar_sensitivity'));
ok('el WZ expone interval_time', wzNames.includes('interval_time'));
ok('los dos exponen target_distance', wzNames.includes('target_distance') && zyNames.includes('target_distance'));

const wzDps = Object.fromEntries((wz.meta.tuyaDatapoints || []).map(([n, name]) => [name, n]));
const zyDps = Object.fromEntries((zy.meta.tuyaDatapoints || []).map(([n, name]) => [name, n]));
same('presencia DP1 en los dos', [zyDps.presence, wzDps.presence], [1, 1]);
same('distancia DP9 en los dos', [zyDps.target_distance, wzDps.target_distance], [9, 9]);

console.log(`\n${fail === 0 ? 'OK' : 'FAIL'}: ${pass} passed, ${fail} failed`);
process.exit(fail === 0 ? 0 : 1);

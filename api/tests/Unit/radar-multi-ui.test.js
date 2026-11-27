#!/usr/bin/env node
'use strict';

/**
 * radar-multi-ui.test.js — F181.1.
 *
 * Lógica pura de la consola dual: fusión del roster, selección, textos de
 * señal/salud, decisión fusionada, etiquetas de acción, respuestas tardías y
 * bloqueo por calibración activa del otro radar.
 */

const assert = require('assert');
const UI = require('../../public/assets/radar-multi-ui.js');

let p = 0;
let f = 0;
function same(label, expected, actual) {
  try {
    assert.deepStrictEqual(actual, expected);
    p++;
  } catch (e) {
    f++;
    console.error('FAIL ' + label + ': expected ' + JSON.stringify(expected)
      + ' got ' + JSON.stringify(actual));
  }
}

const A = { device_id: 1638, label: 'Radar puerta', radar_number: 1, signal: 'PRESENT', health: 'ok', age_s: 1, calibrated: true, model: 'wz-m100' };
const B = { device_id: 1642, label: 'Radar fondo', radar_number: 2, signal: 'ABSENT', health: 'ok', age_s: 2, calibrated: false, model: 'wz-m100' };

// ── Etiquetas ────────────────────────────────────────────────────────────
same('label normal', UI.deviceLabel(A), 'Radar puerta');
same('fallback por número', UI.deviceLabel({ device_id: 9, radar_number: 2 }), 'Radar 2');
same('fallback por id', UI.deviceLabel({ device_id: 77 }), 'Radar 77');
same('label vacío usa número', UI.deviceLabel({ device_id: 5, radar_number: 1, label: '  ' }), 'Radar 1');
same('etiqueta corta incluye id', UI.deviceShortLabel(A), 'Radar puerta · dispositivo 1638');
same('orden por radar_number', UI.sortRadars([B, A]).map(r => r.device_id), [1638, 1642]);

// ── Señal y salud ────────────────────────────────────────────────────────
same('presente', UI.signalLabel('PRESENT'), { text: 'PRESENTE', tone: 'ok' });
same('ausente', UI.signalLabel('ABSENT'), { text: 'AUSENTE', tone: 'bad' });
same('desconocido', UI.signalLabel(''), { text: 'SIN DATOS', tone: 'dim' });
same('salud ok', UI.healthLabel('ok'), { text: 'Salud correcta', tone: 'ok' });
same('salud stale', UI.healthLabel('stale'), { text: 'Sin datos recientes', tone: 'warn' });
same('edad segundos', UI.ageLabel(12), 'hace 12 s');
same('edad minutos', UI.ageLabel(185), 'hace 3 min');
same('edad desconocida', UI.ageLabel(null), 'sin reportes');

// ── Fusión del roster ────────────────────────────────────────────────────
let roster = UI.mergeRoster({}, [A, B]);
same('roster tiene dos radares', Object.keys(roster).length, 2);
same('roster conserva A', roster[1638].signal, 'PRESENT');

const scopeLite = [{ device_id: 1638, label: 'Radar puerta', signal: 'PRESENT' }];
roster = UI.mergeRoster(roster, scopeLite);
same('el scope no borra health del live', roster[1638].health, 'ok');
same('el scope no borra la calibración', roster[1638].calibrated, true);
same('el scope no borra la edad', roster[1638].age_s, 1);
same('un string vacío no pisa un valor', UI.mergeRoster({ 1: { device_id: 1, label: 'X' } }, [{ device_id: 1, label: '' }])[1].label, 'X');
same('null no pisa un valor', UI.mergeRoster({ 1: { device_id: 1, age_s: 3 } }, [{ device_id: 1, age_s: null }])[1].age_s, 3);

// ── Selección ────────────────────────────────────────────────────────────
same('selección por defecto: primero', UI.chooseSelected([B, A], 0, 0), 1638);
same('selección conservada', UI.chooseSelected([A, B], 1642, 0), 1642);
same('selección inválida cae a la URL', UI.chooseSelected([A, B], 999, 1642), 1642);
same('selección inválida sin URL cae al primero', UI.chooseSelected([A, B], 999, 0), 1638);
same('sala vacía no selecciona', UI.chooseSelected([], 5, 0), 0);

// ── Tarjetas ─────────────────────────────────────────────────────────────
const card = UI.cardModel(A, 1638);
same('tarjeta señal', card.signal, 'PRESENTE');
same('tarjeta salud', card.health, 'Salud correcta');
same('tarjeta calibrada', card.calibration, 'Calibrado');
same('tarjeta seleccionada', card.selectedText, 'SELECCIONADO PARA CALIBRACIÓN');
same('tarjeta no seleccionada', UI.cardModel(B, 1638).selectedText, 'Toca para seleccionar');
same('tarjeta pendiente', UI.cardModel(B, 1638).calibration, 'Sin calibrar');

// ── Decisión fusionada ───────────────────────────────────────────────────
const fPresent = UI.fusionModel({ signal: 'PRESENT', deciding_device_id: 1638, reasons: ['any_present'] }, [A, B]);
same('fusión presente titula sala ocupada', fPresent.title, 'SALA OCUPADA');
same('fusión presente nombra al radar que decide', fPresent.sub.indexOf('Radar puerta') !== -1, true);
same('fusión presente explica la regla', fPresent.sub.indexOf('basta') !== -1, true);

const fAbsent = UI.fusionModel({ signal: 'ABSENT', deciding_device_id: null }, [A, B]);
same('fusión ausente', fAbsent.title, 'SALA VACÍA');
same('fusión ausente explica los dos radares', fAbsent.sub.indexOf('dos radares') !== -1, true);

const fUnknown = UI.fusionModel({ signal: 'UNKNOWN' }, [A, { ...B, health: 'unavailable', signal: 'UNKNOWN' }]);
same('fusión desconocida', fUnknown.title, 'VACÍO PROTEGIDO');
same('fusión desconocida protege el vacío', fUnknown.sub.indexOf('no se vacía') !== -1, true);

const fDegraded = UI.fusionModel({ signal: 'PRESENT', deciding_device_id: 1638 }, [A, { ...B, health: 'stale' }]);
same('fusión presente con radar degradado avisa', fDegraded.sub.indexOf('revisar') !== -1, true);

// ── Etiquetas de acción ──────────────────────────────────────────────────
same('acción nombra el radar', UI.actionLabel('Aplicar', A), 'Aplicar · Radar puerta');
same('acción con fallback', UI.actionLabel('Aplicar', { device_id: 5, radar_number: 2 }), 'Aplicar · Radar 2');

// ── Respuestas tardías ───────────────────────────────────────────────────
same('respuesta del radar correcto', UI.matchesTarget({ room_id: 201, selected_device_id: 1638 }, { room_id: 201, device_id: 1638 }), true);
same('respuesta de otro radar se descarta', UI.matchesTarget({ room_id: 201, selected_device_id: 1642 }, { room_id: 201, device_id: 1638 }), false);
same('respuesta de otra sala se descarta', UI.matchesTarget({ room_id: 202, selected_device_id: 1638 }, { room_id: 201, device_id: 1638 }), false);
same('respuesta sin identidad se descarta', UI.matchesTarget(null, { room_id: 201, device_id: 1638 }), false);
same('identidad en target_device', UI.matchesTarget({ room_id: 201, target_device: { id: 1638 } }, { room_id: 201, device_id: 1638 }), true);

// ── Bloqueo por calibración activa ───────────────────────────────────────
const busy = UI.busyModel({
  error: 'radar_room_calibration_active',
  active_device_id: 1642,
  active_device_label: 'Radar fondo',
  operation: 'wizard:step_start'
});
same('bloqueo detectado', busy !== null, true);
same('bloqueo nombra el radar', busy.title.indexOf('Radar fondo') !== -1, true);
same('bloqueo explica qué hacer', busy.sub.indexOf('Termínala') !== -1, true);
same('otro error no es bloqueo', UI.busyModel({ error: 'scope_failed' }), null);
same('sin error no es bloqueo', UI.busyModel(null), null);

console.log('\nTotal: ' + p + ' passed, ' + f + ' failed');
process.exit(f === 0 ? 0 : 1);

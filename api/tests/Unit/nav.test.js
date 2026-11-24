/**
 * nav.test.js — F149 / RF-580, RF-586 (fase 9).
 *
 * Orden de teclado, contadores del ascensor, filtros y enlaces profundos.
 *
 * Run: node tests/Unit/nav.test.js
 */
'use strict';

const path = require('path');
const N = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/model/nav.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('nav.test.js (F149 / RF-580, RF-586)');
console.log('='.repeat(60) + '\n');

// ── Orden del perímetro ──────────────────────────────────────────────
const rooms = [
  { code: '205', wall: 'A', t: 0.456 },
  { code: '201', wall: 'E', t: 0.1 },
  { code: '202', wall: 'A', t: 0.088 },
  { code: '210', wall: 'S', t: 0.12 },
  { code: '220', wall: 'E', t: 0.88 },
  { code: '212', wall: 'B', t: 0.923 },
  { code: '211', wall: 'S', t: 0.85 },
  { code: '216', wall: 'B', t: 0.487 },
];
const order = N.keyboardOrder(rooms);
check(order[0] === '201', 'empieza por la esquina del ascensor (muro E)', order[0]);
check(order[1] === '220', 'sigue por el otro lado del muro del ascensor', order[1]);
check(order.indexOf('202') < order.indexOf('205'), 'muro A en orden de t');
check(order.indexOf('210') < order.indexOf('211'), 'muro S en orden de t');
check(order.indexOf('212') < order.indexOf('216'), 'muro B en orden de t');
check(order.length === 8, 'recorre las 8 salas');

const full = [];
for (let i = 1; i <= 20; i++) {
  full.push({ code: String(200 + i), wall: i <= 9 ? 'A' : (i <= 11 ? 'S' : (i <= 19 ? 'B' : 'E')), t: i / 20 });
}
const fullOrder = N.keyboardOrder(full);
check(fullOrder.length === 20 && new Set(fullOrder).size === 20, '20 salas sin duplicados');

// ── Paso cíclico ─────────────────────────────────────────────────────
check(N.step(order, '201', 1) === order[1], 'siguiente desde 201');
check(N.step(order, order[order.length - 1], 1) === '201', 'cíclico al final');
check(N.step(order, '201', -1) === order[order.length - 1], 'anterior cíclico');
check(N.step(order, 'NO-EXISTE', 1) === order[0], 'código desconocido → primero');
check(N.step([], '201', 1) === null, 'lista vacía → null');

// ── Contadores del ascensor ──────────────────────────────────────────
const visuals = [
  { code: '201', floor: 2, flags: { anomaly: true } },
  { code: '202', floor: 2, flags: { stale: true } },
  { code: '203', floor: 2, flags: {} },
  { code: '301', floor: 3, flags: { anomaly: true } },
  { code: '401', floor: 4, flags: {} },
];
const counts = N.floorAlertCounts(visuals);
check(counts[2] === 2, 'planta 2 con 2 alertas', String(counts[2]));
check(counts[3] === 1, 'planta 3 con 1 alerta', String(counts[3]));
check(counts[4] === 0, 'planta 4 sin alertas', String(counts[4]));
check(Object.keys(counts).length === 3, 'solo las 3 plantas');

// ── Filtros ──────────────────────────────────────────────────────────
const occupied = { code: 'X', flags: { guestInside: true } };
const alert = { code: 'Y', flags: { anomaly: true } };
const stale = { code: 'Z', flags: { stale: true } };
const noDev = { code: 'W', noDevices: true, flags: {} };
const plain = { code: 'V', flags: {} };

check(N.matchesFilter(occupied, '') === true, 'sin filtro todo pasa');
check(N.matchesFilter(occupied, 'occupied') === true, 'filtro ocupadas');
check(N.matchesFilter(plain, 'occupied') === false, 'libre no pasa ocupadas');
check(N.matchesFilter(alert, 'alerts') === true && N.matchesFilter(stale, 'alerts') === true, 'alertas incluye anomalía y sin datos');
check(N.matchesFilter(plain, 'alerts') === false, 'sin alertas no pasa');
check(N.matchesFilter(stale, 'nodata') === true && N.matchesFilter(alert, 'nodata') === false, 'sin datos solo obsoletos');
check(N.matchesFilter(noDev, 'nodevices') === true && N.matchesFilter(plain, 'nodevices') === false, 'sin dispositivos');
check(N.matchesFilter(plain, 'desconocido') === true, 'filtro desconocido no filtra');

const dimmed = N.dimmedFor([occupied, plain, noDev], 'occupied');
check(dimmed.length === 2 && dimmed.includes('V') && dimmed.includes('W'), 'atenúa (no oculta) el resto');
check(N.dimmedFor([occupied], '') .length === 0, 'sin filtro no atenúa nada');

const filterList = N.filters();
check(filterList.length === 6, '6 filtros en la interfaz');
check(filterList[0].id === '', 'el primero es «Todas»');

// ── Enlace profundo ──────────────────────────────────────────────────
check(N.parseDeepLink('?room=305').floor === 3, 'la planta se deduce del código');
check(N.parseDeepLink('?room=305').room === '305', 'extrae la sala');
check(N.parseDeepLink('?room=418&floor=4').floor === 4, 'respeta ?floor');
check(N.parseDeepLink('?room=999').room === '999' && N.parseDeepLink('?room=999').floor === null, 'sala inexistente: sin planta');
check(N.parseDeepLink('?room=../../etc').room === null, 'rechaza códigos con caracteres raros');
check(N.parseDeepLink('').room === null && N.parseDeepLink('').floor === null, 'sin parámetros');
check(N.parseDeepLink('?floor=7').floor === null, 'planta fuera de rango se ignora');

// ── F149.5: orden numérico del listado de Explorar ───────────────────
const numeric = N.sortByNumber(['210', '209', '201', '220', '202']);
check(numeric.join(',') === '201,202,209,210,220', 'lista de 01 a 20 en orden numérico', numeric.join(','));
check(N.sortByNumber(['303', 'HOTEL1', '301'])[0] === '301', 'los códigos no numéricos van al final');
check(N.sortByNumber([]).length === 0, 'lista vacía sin error');
const shuffled = ['218', '203', '211', '201', '220'];
check(N.sortByNumber(shuffled).join(',') === '201,203,211,218,220', 'ordena aunque lleguen desordenadas');
check(shuffled.join(',') === '218,203,211,201,220', 'no muta el array de entrada');

// ── Plantas ──────────────────────────────────────────────────────────
check(N.FLOORS.join(',') === '2,3,4', 'plantas 2, 3 y 4');check(N.nextFloor(2, 1) === 3 && N.nextFloor(3, 1) === 4, 'siguiente planta');
check(N.nextFloor(4, 1) === 2, 'cíclico al subir desde 4');
check(N.nextFloor(2, -1) === 4, 'cíclico al bajar desde 2');

// ── F149.1: contadores por filtro (panel Explorar) ───────────────────
const panelVisuals = [
  { code: '201', floor: 2, flags: { guestInside: true }, noDevices: false },
  { code: '202', floor: 2, flags: { anomaly: true }, noDevices: false },
  { code: '203', floor: 2, flags: { stale: true }, noDevices: false },
  { code: '301', floor: 3, flags: {}, noDevices: true },
  { code: '302', floor: 3, flags: {}, noDevices: false, unassigned: true },
];
const filterCounts = N.filterCounts(panelVisuals);
check(filterCounts[''] === 5, 'contador «Todas» cuenta todas las salas');
check(filterCounts.occupied === 1, 'contador de ocupadas');
check(filterCounts.alerts === 2, 'contador de alertas (anomalía + sin datos)');
check(filterCounts.nodata === 1, 'contador de sin datos');
check(filterCounts.nodevices === 1, 'contador de sin dispositivos');
check(filterCounts.unassigned === 1, 'contador de sin asignar');
check(Object.keys(filterCounts).length === N.filters().length, 'hay un contador por filtro');
check(N.filterCounts([])[''] === 0, 'sin salas todo cuenta 0');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

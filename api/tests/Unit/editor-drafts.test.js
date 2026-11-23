/**
 * editor-drafts.test.js — F149 / RF-581 (fase 10).
 *
 * Borrador del editor: asignar, sustituir, liberar, deshacer/rehacer, no
 * duplicar elementos y rebasar tras un 409.
 *
 * Run: node tests/Unit/editor-drafts.test.js
 */
'use strict';

const path = require('path');
const D = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/editor/drafts.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('editor-drafts.test.js (F149 / RF-581)');
console.log('='.repeat(60) + '\n');

const base = [
  { floor: 2, slot_key: 'H01', kind: 'ROOM', room_id: 201, room_code: '201', camera_id: null },
  { floor: 2, slot_key: 'C1', kind: 'CAMERA', room_id: null, camera_id: 4, camera_code: 'hotel-realm-ch1' },
];

// ── Asignación nueva ─────────────────────────────────────────────────
let m = D.create(base);
check(m.count() === 0, 'empieza sin cambios');
check(m.assign({ floor: 2, slot_key: 'H02', kind: 'ROOM', room_id: 202 }) === true, 'asigna una sala libre');
check(m.count() === 1, 'un cambio pendiente');
check(m.list()[0].room_id === 202, 'el cambio guarda la sala');
check(m.current(2, 'H02').room_id === 202, 'current devuelve el borrador');

// ── Sustitución ──────────────────────────────────────────────────────
check(m.assign({ floor: 2, slot_key: 'H01', kind: 'ROOM', room_id: 203 }) === true, 'sustituye el ocupante');
check(m.current(2, 'H01').room_id === 203, 'el borrador manda sobre la base');
check(m.count() === 2, 'dos cambios pendientes');

// ── Volver al estado original no cuenta ──────────────────────────────
const m2 = D.create(base);
m2.assign({ floor: 2, slot_key: 'H01', kind: 'ROOM', room_id: 203 });
check(m2.count() === 1, 'cambio real pendiente');
m2.assign({ floor: 2, slot_key: 'H01', kind: 'ROOM', room_id: 201 });
check(m2.count() === 0, 'volver al valor original deja 0 cambios');

// ── Liberar ──────────────────────────────────────────────────────────
const m3 = D.create(base);
m3.assign({ floor: 2, slot_key: 'H01', kind: 'ROOM', room_id: null });
check(m3.count() === 1, 'liberar cuenta como cambio');
check(m3.current(2, 'H01').room_id === null, 'el hueco queda libre en el borrador');

// ── No duplicar el mismo elemento ────────────────────────────────────
const m4 = D.create(base);
check(m4.assign({ floor: 2, slot_key: 'H02', kind: 'ROOM', room_id: 201 }) === false, 'no permite repetir una sala de la base');
m4.assign({ floor: 2, slot_key: 'H03', kind: 'ROOM', room_id: 205 });
check(m4.assign({ floor: 2, slot_key: 'H04', kind: 'ROOM', room_id: 205 }) === false, 'no permite repetir en el borrador');

// ── Tipo de posición ─────────────────────────────────────────────────
const m5 = D.create(base);
check(m5.assign({ floor: 2, slot_key: 'H05', kind: 'ROOM', room_id: 206, camera_id: 9 }) === false, 'ROOM con cámara se rechaza');
check(m5.assign({ floor: 2, slot_key: 'C2', kind: 'CAMERA', camera_id: 9, room_id: 206 }) === false, 'CAMERA con sala se rechaza');
check(m5.assign({ floor: 2, slot_key: 'C2', kind: 'CAMERA', camera_id: 9 }) === true, 'cámara válida');

// ── Deshacer / rehacer ───────────────────────────────────────────────
const m6 = D.create(base);
m6.assign({ floor: 2, slot_key: 'H02', kind: 'ROOM', room_id: 202 });
m6.assign({ floor: 2, slot_key: 'H03', kind: 'ROOM', room_id: 203 });
check(m6.count() === 2, 'dos cambios');
check(m6.undo() === true && m6.count() === 1, 'deshacer quita el último');
check(m6.redo() === true && m6.count() === 2, 'rehacer lo devuelve');
check(m6.undo() && m6.undo() && m6.undo() === false, 'no se puede deshacer de más');
check(m6.canUndo() === false, 'canUndo coherente');
check(m6.canRedo() === true, 'canRedo tras deshacer');
m6.assign({ floor: 2, slot_key: 'H05', kind: 'ROOM', room_id: 205 });
check(m6.canRedo() === false, 'asignar limpia la pila de rehacer');

// ── Reset ────────────────────────────────────────────────────────────
m6.reset();
check(m6.count() === 0 && m6.canUndo() === false, 'reset vacía el borrador');

// ── Rebase tras 409 ──────────────────────────────────────────────────
const m7 = D.create(base);
m7.assign({ floor: 2, slot_key: 'H02', kind: 'ROOM', room_id: 202 });
const rebased = m7.rebase([
  { floor: 2, slot_key: 'H01', kind: 'ROOM', room_id: 999 },
  { floor: 2, slot_key: 'C1', kind: 'CAMERA', room_id: null, camera_id: 4 },
], 7);
check(rebased.revision === 7, 'rebase adopta la revisión nueva');
check(rebased.pending === 1, 'el borrador se conserva tras el conflicto');
check(m7.current(2, 'H01').room_id === 999, 'la base pasa a ser el estado del servidor');

// ── Aislamiento de la base ───────────────────────────────────────────
const original = JSON.parse(JSON.stringify(base));
D.create(base).assign({ floor: 2, slot_key: 'H01', kind: 'ROOM', room_id: 777 });
check(JSON.stringify(base) === JSON.stringify(original), 'no muta la lista original');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

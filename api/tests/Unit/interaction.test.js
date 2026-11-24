/**
 * interaction.test.js — F149 / RF-578 (fase 8).
 *
 * Máquina de «mantener pulsado», filtrado de acciones por capacidad y luz
 * optimista. Sin DOM ni navegador.
 *
 * Run: node tests/Unit/interaction.test.js
 */
'use strict';

const path = require('path');
const C = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/ui/commands.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('interaction.test.js (F149 / RF-578)');
console.log('='.repeat(60) + '\n');

// ── Mantener pulsado ─────────────────────────────────────────────────
const hold = C.createHold(1200);
check(hold.start(1000) === true, 'inicia la pulsación');
check(hold.isHolding() === true, 'está pulsando');
check(hold.release(1500) === false, 'soltar a 0,5 s no abre');
check(hold.isHolding() === false, 'tras soltar deja de pulsar');

const hold2 = C.createHold(1200);
hold2.start(1000);
check(hold2.release(2300) === true, 'soltar a 1,3 s abre');
check(hold2.release(2400) === false, 'no se dispara dos veces');

const hold3 = C.createHold(1200);
hold3.start(1000);
check(Math.abs(hold3.progress(1600) - 0.5) < 0.01, 'el progreso avanza al 50 %');
check(hold3.elapsed(1800) === 800, 'elapsed cuenta milisegundos');
hold3.cancel();
check(hold3.isHolding() === false && hold3.progress(2000) === 0, 'cancelar reinicia');

const hold4 = C.createHold(1200);
check(hold4.release(1000) === false, 'soltar sin iniciar no abre');
hold4.start(1000);
hold4.reset();
check(hold4.release(3000) === false, 'reset impide disparar');

check(C.HOLD_MS === 1200, 'el umbral por defecto es 1,2 s');

// ── Acciones por capacidad ───────────────────────────────────────────
const full = C.actionsFor({ noDevices: false, capabilities: { lock: true, light: true } }, {});
check(full.length === 4, '4 acciones en una sala completa');
check(full.find((a) => a.id === 'unlock').enabled === true, 'abrir habilitado');
check(full.find((a) => a.id === 'light').enabled === true, 'luz habilitada');
check(full.find((a) => a.id === 'info').enabled === true, 'info siempre');
check(full.find((a) => a.id === 'occupations').enabled === true, 'ocupaciones siempre');

const noDev = C.actionsFor({ noDevices: true, capabilities: {} }, {});
check(noDev.find((a) => a.id === 'unlock').enabled === false, 'sin dispositivos: abrir deshabilitado');
check(noDev.find((a) => a.id === 'unlock').reason.includes('sin dispositivos'), 'motivo explícito');
check(noDev.find((a) => a.id === 'light').enabled === false, 'sin dispositivos: luz deshabilitada');
check(noDev.find((a) => a.id === 'info').enabled === true, 'info sigue disponible');

const readOnly = C.actionsFor({ noDevices: false, capabilities: { lock: true, light: true } }, { readOnly: true });
check(readOnly.find((a) => a.id === 'unlock').enabled === false, 'solo lectura: abrir deshabilitado');
check(readOnly.find((a) => a.id === 'light').enabled === false, 'solo lectura: luz deshabilitada');
check(readOnly.find((a) => a.id === 'info').enabled === true, 'solo lectura: info disponible');

const noLock = C.actionsFor({ noDevices: false, capabilities: { lock: false, light: true } }, {});
check(noLock.find((a) => a.id === 'unlock').enabled === false, 'sin cerradura no se puede abrir');
check(noLock.find((a) => a.id === 'light').enabled === true, 'la luz sigue disponible');

// ── F149.2: hueco sin habitación asignada ────────────────────────────
const unassigned = C.actionsFor({ noDevices: true, unassigned: true, capabilities: {} }, {});
check(unassigned.length === 4, 'el menú del hueco mantiene las 4 acciones');
check(unassigned.every((a) => a.enabled === false), 'hueco sin asignar: todo desactivado');
check(unassigned.every((a) => /sin habitación asignada/i.test(a.reason || '')), 'motivo «sin habitación asignada»');

const assignedNoDev = C.actionsFor({ noDevices: true, capabilities: {} }, {});
check(assignedNoDev.find((a) => a.id === 'info').enabled === true, 'una sala sin dispositivos conserva Info');

// ── Luz optimista ────────────────────────────────────────────────────
const on = C.optimisticLight({ light: { on: true } }, 'OFF');
check(on.previous === 'ON' && on.intended === 'OFF', 'optimista: ON → OFF');
check(on.pending === true, 'queda pendiente de confirmación');
check(JSON.stringify(on.recheckMs) === '[0,1800,5000]', 'revalida a 0/1,8/5 s');

const off = C.optimisticLight({ light: { on: false } }, 'ON');
check(off.previous === 'OFF' && off.intended === 'ON', 'optimista: OFF → ON');
const unknown = C.optimisticLight({}, 'ON');
check(unknown.previous === null, 'sin estado previo queda null');

check(C.shouldRecheck(0, 0) === true, 'primer rechequeo inmediato');
check(C.shouldRecheck(0, 500) === true, 'el primer rechequeo es inmediato');
check(C.shouldRecheck(1, 500) === false, 'no rechequea antes de tiempo');
check(C.shouldRecheck(1, 1800) === true, 'segundo rechequeo a 1,8 s');
check(C.shouldRecheck(2, 5000) === true, 'tercer rechequeo a 5 s');
check(C.shouldRecheck(3, 9000) === false, 'no hay más rechequeos');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

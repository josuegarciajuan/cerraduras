/**
 * lantern-flash-tick.test.js — F196.1.
 *
 * La ráfaga de aristas rojas debe animarse hasta apagarse aunque el estado
 * nuevo ya no pida parpadeo. Antes, si llegaba un `NONE` durante la ráfaga, el
 * ticker del plano se detenía y las aristas quedaban encendidas para siempre.
 *
 * Run: node tests/Unit/lantern-flash-tick.test.js
 */
'use strict';

const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '../..');
const VV = path.join(ROOT, 'public/assets/viavalentia/js');
const LANTERN = fs.readFileSync(path.join(VV, 'scene/room-lantern.js'), 'utf8');
const MAIN = fs.readFileSync(path.join(VV, 'main.js'), 'utf8');

let passed = 0;
let failed = 0;

function pass(msg) { passed++; console.log('  ✅ ' + msg); }
function fail(msg, detail) { failed++; console.log('  ❌ ' + msg + (detail ? ' — ' + detail : '')); }
function check(cond, msg, detail) { cond ? pass(msg) : fail(msg, detail); }

console.log('lantern-flash-tick.test.js (F196.1)');
console.log('='.repeat(60) + '\n');

// ── La linterna expone si la ráfaga sigue viva ───────────────────────
check(/needsTick:\s*\(now\)\s*=>/.test(LANTERN), 'la linterna expone needsTick');
check(/needsTick:[\s\S]{0,160}presenceEdges\.visible/.test(LANTERN),
  'needsTick sigue pidiendo frames mientras las aristas estén visibles');
check(/needsTick:[\s\S]{0,160}edgesUntil/.test(LANTERN), 'needsTick usa la ventana de la ráfaga');
check(/edgesUntil = Math\.max\(edgesUntil, now \+ PRESENCE_EDGE_FLASH_MS\)/.test(LANTERN),
  'flashEdges amplía la ventana (no la acorta)');

// ── El ticker la consulta y no se detiene antes de apagarla ──────────
check(/asset\.lantern\.needsTick/.test(MAIN), 'el ticker consulta needsTick');
check(/const lanternTick =/.test(MAIN), 'el resultado se calcula una vez por sala');
check(/\(v\.presence && v\.presence\.edges\) \|\| \(v\.flags && v\.flags\.anomaly\) \|\| lanternTick/.test(MAIN),
  'needsLantern incluye la ráfaga pendiente');

// ── Sin bucle infinito: la condición caduca ──────────────────────────
check(/if \(now >= edgesUntil\) \{[\s\S]{0,160}presenceEdges\.visible = false/.test(LANTERN),
  'al vencer la ventana las aristas se ocultan');
check(/if \(needMore\) state\.ticker = requestAnimationFrame\(step\);\s*else state\.ticker = null;/.test(MAIN),
  'el ticker se detiene cuando nadie necesita animación');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

/**
 * monigote-geometry.test.js — F149.10.
 *
 * Comprueba que la figura del plano es una silueta única negra y que su escala
 * está acotada para caber dentro de la habitación (1.14 de alto).
 *
 * Run: node tests/Unit/monigote-geometry.test.js
 */
'use strict';

const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '../..');
const FILE = path.join(ROOT, 'public/assets/viavalentia/js/scene/monigote.js');
const src = fs.readFileSync(FILE, 'utf8');

let passed = 0;
let failed = 0;

function pass(msg) { passed++; console.log('  ✅ ' + msg); }
function fail(msg, detail) { failed++; console.log('  ❌ ' + msg + (detail ? ' — ' + detail : '')); }
function check(cond, msg, detail) { cond ? pass(msg) : fail(msg, detail); }

console.log('monigote-geometry.test.js (F149.10)');
console.log('='.repeat(60) + '\n');

// ── Material único ───────────────────────────────────────────────────
const standardMaterials = src.match(/new THREE\.MeshStandardMaterial/g) || [];
check(standardMaterials.length === 1, 'la figura usa un único MeshStandardMaterial', String(standardMaterials.length));
check(/const FIGURE_COLOR = 0x000000;/.test(src), 'el color de la figura es negro puro');
check(/const FIGURE_SCALE = 0\.58;/.test(src), 'la escala está acotada a 0,58');

const oldColors = ['0xd79a72', '0x1e1510', '0x3a2b4d', '0x8f1339', '0x120e15', '0x4a375f'];
oldColors.forEach((color) => {
  check(!src.includes(color), 'sin color de piel, pelo, ropa o zapatos (' + color + ')');
});

['SKIN', 'HAIR', 'BLOUSE', 'SKIRT', 'SHOES', 'BUST'].forEach((name) => {
  check(!new RegExp('\\b' + name + '\\b').test(src), 'sin material de ' + name.toLowerCase());
});

check(!/\bheel\b/i.test(src), 'sin tacones');
check(!/\bbust\b/i.test(src), 'sin piezas de busto separadas');

// ── Silueta femenina simple ─────────────────────────────────────────
check(/LatheGeometry/.test(src), 'el torso usa un perfil de reloj de arena');
check(/userData\.figureBody = true/.test(src), 'los meshes del cuerpo están marcados para las pruebas');
check(/CylinderGeometry\(0\.045, 0\.018, 0\.30/.test(src), 'la coleta forma parte de la silueta');
check(/question\.position\.set\(0, 1\.64, 0\)/.test(src), 'el interrogante cabe bajo el techo');
check(/questionTexture/.test(src), 'el interrogante se dibuja sin recursos externos');
check(/nextKind === 'THRESHOLD'/.test(src), 'el interrogante solo aparece en el umbral');

// ── API conservada ──────────────────────────────────────────────────
check(/setFigure/.test(src) && /setVisible/.test(src), 'la escena conserva setFigure y setVisible');
check(/OFFSETS\.THRESHOLD/.test(src), 'la posición del umbral se conserva');
check(/kind === 'INSIDE'/.test(src), 'la animación de dentro se conserva');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

/**
 * rig-policy.test.js — F149.1 / RF-590.
 *
 * Cámara estable: inclinación fija, sin paneo, zoom acotado y centrado de
 * habitación conservando el azimut.
 *
 * Run: node tests/Unit/rig-policy.test.js
 */
'use strict';

const path = require('path');
const R = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/model/rig-policy.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('rig-policy.test.js (F149.1 / RF-590)');
console.log('='.repeat(60) + '\n');

// ── Política ─────────────────────────────────────────────────────────
check(R.POLICY.enablePan === false, 'el paneo está desactivado');
check(R.POLICY.enableZoom === true, 'el zoom está permitido');
check(R.POLICY.enableRotate === true, 'la rotación horizontal está permitida');
check(R.isTiltLocked() === true, 'la inclinación es fija');
check(R.POLICY.minDistance > 0 && R.POLICY.maxDistance > R.POLICY.minDistance, 'límites de zoom coherentes');

// ── Clamp de distancia ──────────────────────────────────────────────
check(R.clampDistance(1) === R.POLICY.minDistance, 'acerca como máximo al mínimo');
check(R.clampDistance(999) === R.POLICY.maxDistance, 'aleja como máximo al máximo');
check(R.clampDistance(40) === 40, 'dentro de rango no cambia');
check(R.clampDistance('x') === R.POLICY.overviewDistance, 'valor no numérico usa la vista general');

// ── Vista general ───────────────────────────────────────────────────
const dims = { length: 28, width: 14 };
const overview = R.overview(dims);
check(overview.target.x === 14 && overview.target.z === 7, 'la vista general apunta al centro');
const dist = Math.hypot(
  overview.position.x - overview.target.x,
  overview.position.y - overview.target.y,
  overview.position.z - overview.target.z
);
check(Math.abs(dist - R.POLICY.overviewDistance) < 1e-6, 'la distancia de la vista general es la política');
const polar = Math.acos((overview.position.y - overview.target.y) / dist) * 180 / Math.PI;
check(Math.abs(polar - R.POLICY.polarDeg) < 1e-6, 'el ángulo polar es el fijo de la política');
check(overview.position.y > 0, 'la cámara mira desde arriba');

// ── positionFor respeta el polar fijo ──────────────────────────────
const p = R.positionFor({ x: 10, y: 0, z: 5 }, 30, 90);
const d2 = Math.hypot(p.x - 10, p.y, p.z - 5);
const polar2 = Math.acos(p.y / d2) * 180 / Math.PI;
check(Math.abs(d2 - 30) < 1e-6, 'la distancia pedida se conserva');
check(Math.abs(polar2 - R.POLICY.polarDeg) < 1e-6, 'cualquier distancia usa el mismo polar');
check(Math.abs(p.x - 10) < 1e-6, 'azimut 90° deja la cámara alineada en X');
check(p.z > 5, 'azimut 90° coloca la cámara en +Z');

// ── Enfoque de habitación ──────────────────────────────────────────
const camPos = { x: 30, y: 20, z: 20 };
const beforeTarget = { x: 14, y: 0, z: 7 };
const focus = R.focus({ x: 0, z: 7 }, camPos, beforeTarget);
check(focus.target.x === 0 && focus.target.z === 7, 'el foco apunta a la puerta');
check(focus.target.y > 0 && focus.target.y < 2, 'el foco queda a altura de mirada');
const azBefore = R.azimuthOf(camPos, beforeTarget);
const azAfter = R.azimuthOf(focus.position, focus.target);
check(Math.abs(azBefore - azAfter) < 1e-6, 'el centrado conserva el azimut (no gira de golpe)');
const dFocus = Math.hypot(focus.position.x - focus.target.x, focus.position.y - focus.target.y, focus.position.z - focus.target.z);
check(Math.abs(dFocus - R.POLICY.focusDistance) < 1e-6, 'la distancia de foco es la de la política');

// ── F149.2: la vista general encuadra la planta (plano más grande) ──
const wide = R.overview(dims, 1.9);
const wideDist = Math.hypot(
  wide.position.x - wide.target.x,
  wide.position.y - wide.target.y,
  wide.position.z - wide.target.z
);
check(wideDist < 42, 'en pantalla ancha el plano se ve más grande que en F149.1 (42)');
check(R.POLICY.fitPadding < 1, 'el encuadre deja menos aire que la esfera de la planta');
check(wideDist >= R.POLICY.minDistance, 'el encuadre respeta la distancia mínima');
const tall = R.overview(dims, 0.45);
const tallDist = Math.hypot(
  tall.position.x - tall.target.x,
  tall.position.y - tall.target.y,
  tall.position.z - tall.target.z
);
check(tallDist > wideDist, 'en vertical el encuadre se aleja para caber a lo ancho');
check(tallDist <= R.POLICY.maxDistance, 'el encuadre respeta la distancia máxima');
check(R.fitDistance(dims, 1.9) === R.clampDistance(R.fitDistance(dims, 1.9)), 'fitDistance siempre acotada');
check(R.fitDistance(dims, 0) === R.POLICY.overviewDistance, 'sin aspecto válido usa la distancia general');
check(R.POLICY.minDistance <= 12, 'el zoom llega más cerca que antes (plano grande)');

// ── Límites aplicados a una distancia extrema ──────────────────────
const near = R.positionFor({ x: 0, y: 0, z: 0 }, 1, 0);
const nearDist = Math.hypot(near.x, near.y, near.z);
check(Math.abs(nearDist - R.POLICY.minDistance) < 1e-6, 'positionFor también acota la distancia mínima');

console.log('\n' + '='.repeat(60));
console.log('Passed: ' + passed);
console.log('Failed: ' + failed);
process.exit(failed === 0 ? 0 : 1);

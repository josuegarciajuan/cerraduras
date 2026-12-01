/**
 * anomaly-badge.test.js — F196.
 *
 * El aviso de anomalía del plano 3D es un triángulo amarillo con un «!» negro
 * colocado justo encima del rótulo con el nombre de la habitación. La baliza
 * 3D anterior (mástil + esfera magenta + cono) ya no existe.
 *
 * Run: node tests/Unit/anomaly-badge.test.js
 */
'use strict';

const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '../..');
const VV = path.join(ROOT, 'public/assets/viavalentia/js');
const CARD = fs.readFileSync(path.join(VV, 'scene/room-card.js'), 'utf8');
const LANTERN = fs.readFileSync(path.join(VV, 'scene/room-lantern.js'), 'utf8');
const MAIN = fs.readFileSync(path.join(VV, 'main.js'), 'utf8');
const CSS = fs.readFileSync(path.join(ROOT, 'public/assets/viavalentia/viavalentia.css'), 'utf8');

let passed = 0;
let failed = 0;

function pass(msg) { passed++; console.log('  ✅ ' + msg); }
function fail(msg, detail) { failed++; console.log('  ❌ ' + msg + (detail ? ' — ' + detail : '')); }
function check(cond, msg, detail) { cond ? pass(msg) : fail(msg, detail); }

console.log('anomaly-badge.test.js (F196)');
console.log('='.repeat(60) + '\n');

// ── El icono: triángulo amarillo con «!» negro ───────────────────────
check(/ANOMALY_ICON/.test(CARD), 'la tarjeta define el icono de anomalía');
check(/M11 1\.4 21 18\.6H1z/.test(CARD), 'el icono es un triángulo');
check(/fill="currentColor"/.test(CARD), 'el triángulo se pinta con el color del contenedor');
check(/<rect[^>]*fill="#111"/.test(CARD), 'la barra del «!» es negra');
check(/<circle[^>]*fill="#111"/.test(CARD), 'el punto del «!» es negro');
check(!/⚠|&#9888;|[\u26A0]/.test(CARD), 'no se usa el emoji de aviso');
check(!/sphere|magenta|0xd0008a/i.test(CARD), 'la tarjeta no dibuja la baliza antigua');

// ── Posición: justo encima del rótulo ────────────────────────────────
const iAnomaly = CARD.indexOf('root.appendChild(anomaly)');
const iLabel = CARD.indexOf('root.appendChild(label)');
check(iAnomaly > 0 && iLabel > 0, 'la tarjeta añade aviso y rótulo');
check(iAnomaly < iLabel, 'el aviso se inserta antes del rótulo (queda encima)');
check(/vv-anomaly-badge/.test(CARD), 'el aviso tiene clase propia');
check(/setAnomaly\(/.test(CARD), 'la tarjeta expone setAnomaly');
check(/aria-label/.test(CARD) && /role', 'img'/.test(CARD), 'el aviso es accesible (role=img + aria-label)');

// ── Estado: apagado por defecto y encendido con la anomalía ──────────
check(/vv-anomaly-badge--on/.test(CARD), 'el encendido usa una clase, no el atributo hidden');
check(/setAnomaly\(flag, detail\)/.test(MAIN), 'main.js enciende el aviso con flags.anomaly');
check(/anomalies/.test(MAIN) && /anomalías abiertas/.test(MAIN), 'el aviso describe las anomalías abiertas');

// ── CSS ──────────────────────────────────────────────────────────────
check(/\.vv-anomaly-badge\s*\{[^}]*display:\s*none/s.test(CSS), 'el aviso está oculto por defecto');
check(/\.vv-anomaly-badge--on\s*\{[^}]*display:\s*inline-flex/s.test(CSS), 'la clase de encendido lo muestra');
check(/#f2b01e/i.test(CSS), 'el amarillo del triángulo está en la hoja de estilos');

// ── La baliza 3D ya no existe ────────────────────────────────────────
check(!/room-beacon/.test(LANTERN), 'la linterna ya no crea la baliza 3D');
check(!/CylinderGeometry/.test(LANTERN), 'no queda el mástil');
check(!/SphereGeometry/.test(LANTERN), 'no queda la esfera magenta');
check(!/ConeGeometry/.test(LANTERN), 'no queda el cono de la baliza');

console.log('\n' + '='.repeat(60));
console.log(`Passed: ${passed}  Failed: ${failed}`);
process.exit(failed > 0 ? 1 : 0);

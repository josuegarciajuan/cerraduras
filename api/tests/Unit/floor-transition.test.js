/**
 * floor-transition.test.js — F149.1 / RF-591, RF-592.
 *
 * Viaje entre plantas: dirección, duración, fotogramas, movimiento reducido y
 * normalización final. Sin navegador: los grupos son adaptadores planos.
 *
 * Run: node tests/Unit/floor-transition.test.js
 */
'use strict';

const path = require('path');
const T = require(path.resolve(__dirname, '../../public/assets/viavalentia/js/model/floor-transition.js'));

let passed = 0;
let failed = 0;
function pass(m) { passed++; console.log('  ✅ ' + m); }
function fail(m, d) { failed++; console.log('  ❌ ' + m + (d ? ' — ' + d : '')); }
function check(c, m, d) { c ? pass(m) : fail(m, d); }

console.log('floor-transition.test.js (F149.1 / RF-591, RF-592)');
console.log('='.repeat(60) + '\n');

// ── Dirección ────────────────────────────────────────────────────────
check(T.directionOf(2, 3) === 1, '2→3 sube');
check(T.directionOf(4, 3) === -1, '4→3 baja');
check(T.directionOf(3, 3) === 0, 'misma planta no viaja');
check(T.directionOf(2, 4) === 1, '2→4 sube dos plantas');

// ── Plan normal ──────────────────────────────────────────────────────
const run = T.createRun({ from: 2, to: 3 });
check(run.direction === 1, 'run 2→3 dirección arriba');
check(run.durationMs === T.DEFAULT_DURATION_MS, 'duración por defecto 1050 ms');
check(run.distanceY === T.DEFAULT_DISTANCE_Y, 'distancia vertical por defecto');

const start = run.at(0);
check(start.fromY === 0, 'origen empieza en 0');
check(start.toY === -T.DEFAULT_DISTANCE_Y, 'destino empieza por debajo');
check(start.done === false, 'el viaje no ha terminado al inicio');

const mid = run.at(0.5);
check(Math.abs(mid.fromY - T.DEFAULT_DISTANCE_Y * 0.5) < 1e-9, 'a mitad de viaje el origen está a media altura');
check(Math.abs(mid.toY + T.DEFAULT_DISTANCE_Y * 0.5) < 1e-9, 'a mitad de viaje el destino está a media altura');

const end = run.at(1);
check(end.done === true, 't=1 termina');
check(Math.abs(end.fromY - T.DEFAULT_DISTANCE_Y) < 1e-9, 'el origen termina desplazado');
check(Math.abs(end.toY) < 1e-9, 'el destino termina en 0');

const down = T.createRun({ from: 4, to: 3 });
check(down.direction === -1, 'run 4→3 dirección abajo');
check(down.at(0).toY === T.DEFAULT_DISTANCE_Y, 'bajando, el destino entra desde arriba');

const tiny = T.createRun({ from: 3, to: 3 });
check(tiny.at(0).done === true && tiny.durationMs === 0, 'misma planta termina al instante');

// ── Movimiento reducido ──────────────────────────────────────────────
const reduced = T.createRun({ from: 2, to: 4, reducedMotion: true });
check(reduced.durationMs === T.REDUCED_DURATION_MS, 'movimiento reducido usa duración corta');
check(reduced.reducedMotion === true, 'el plan recuerda el modo reducido');

// ── Aplicación a grupos ──────────────────────────────────────────────
function fakeGroups() {
  const g = {};
  [2, 3, 4].forEach((floor) => {
    g[floor] = {
      visible: floor === 2,
      position: { x: 0, y: 0, z: 0 },
      scale: { x: 1, y: 1, z: 1 },
    };
  });
  return g;
}

const groups = fakeGroups();
const done = T.applyFrame(groups, T.createRun({ from: 2, to: 4 }), 0.5);
check(done === false, 'a mitad de viaje no termina');
check(groups[4].visible === true, 'el destino se muestra al empezar');
check(groups[2].position.y > 0, 'el origen se desplaza');
check(groups[4].position.y < 0, 'el destino entra desde abajo');
check(groups[3].visible === false, 'la planta intermedia permanece oculta');

const finished = T.applyFrame(groups, T.createRun({ from: 2, to: 4 }), 1);
check(finished === true, 'el último fotograma cierra el viaje');
check(groups[2].visible === false, 'el origen queda oculto');
check(groups[4].visible === true, 'el destino queda visible');
check(groups[2].position.y === 0 && groups[4].position.y === 0, 'ambas plantas quedan en y=0');
check(groups[2].scale.x === 1 && groups[4].scale.x === 1, 'las escalas se normalizan');

// ── Normalización tras un fallo ──────────────────────────────────────
const broken = fakeGroups();
broken[2].position.y = 3.3;
broken[3].position.y = -2.1;
broken[3].scale.x = 0.5;
T.normalize(broken);
check(broken[2].position.y === 0 && broken[3].position.y === 0, 'normalize deja las plantas en y=0');
check(broken[3].scale.x === 1, 'normalize restaura la escala');

// ── Runner con reloj y frame inyectados ─────────────────────────────
let now = 100;
const ticks = [];
const transition = T.createTransition({
  groups: fakeGroups(),
  requestRender: () => ticks.push('r'),
  clock: () => now,
  frame: (cb) => { now += 100; cb(); },
  durationMs: 500,
  reducedMotion: false,
});
const ok = transition.travel({ from: 2, to: 3 })
  .then((result) => {
    check(result.from === 2 && result.to === 3, 'travel resuelve con origen y destino');
    check(transition.isBusy() === false, 'al terminar deja de estar ocupado');
    check(ticks.length >= 5, 'se pidió repintar durante el viaje');
  });

// El runner 2→2 no anima.
const noop = transition.travel({ from: 3, to: 3 }).then((r) => {
  check(r.skipped === true, 'viaje a la misma planta se salta');
});

Promise.all([ok, noop]).then(() => {
  console.log('\n' + '='.repeat(60));
  console.log('Passed: ' + passed);
  console.log('Failed: ' + failed);
  process.exit(failed === 0 ? 0 : 1);
});

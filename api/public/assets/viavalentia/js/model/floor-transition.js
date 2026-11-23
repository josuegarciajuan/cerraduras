/**
 * floor-transition.js — viaje vertical entre plantas (F149.1 / RF-591, RF-592).
 *
 * Toda la matemática del viaje es pura y comprobable en Node: dirección,
 * duración (con movimiento reducido), posición/escala de cada planta en cada
 * instante y estado final normalizado. `createTransition` solo añade el bucle
 * de animación (inyectable, para pruebas deterministas).
 *
 * Las plantas no se desplazan de forma permanente: al terminar, la oculta queda
 * en `y=0`, escala 1, y la destino en `y=0`. El eje vertical se usa solo durante
 * el viaje.
 *
 * UMD: `window.VVFloorTransition` / `module.exports`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVFloorTransition = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var DEFAULT_DURATION_MS = 1050;
  var DEFAULT_DISTANCE_Y = 5.2;
  var REDUCED_DURATION_MS = 140;

  function easeInOutCubic(t) {
    return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
  }

  function clamp01(t) {
    var n = Number(t);
    if (!isFinite(n) || n < 0) return 0;
    if (n > 1) return 1;
    return n;
  }

  /** +1 si sube, -1 si baja, 0 si no cambia. */
  function directionOf(from, to) {
    var a = Number(from);
    var b = Number(to);
    if (b > a) return 1;
    if (b < a) return -1;
    return 0;
  }

  /**
   * Plan puro de un viaje.
   * @param {{from:number,to:number,distanceY?:number,durationMs?:number,reducedMotion?:boolean}} options
   */
  function createRun(options) {
    var opts = options || {};
    var from = Number(opts.from);
    var to = Number(opts.to);
    var distanceY = opts.distanceY === undefined ? DEFAULT_DISTANCE_Y : Math.abs(Number(opts.distanceY));
    var durationMs = opts.durationMs === undefined ? DEFAULT_DURATION_MS : Math.max(0, Number(opts.durationMs));
    var reduced = opts.reducedMotion === true;
    var direction = directionOf(from, to);
    var duration = reduced || direction === 0 ? (reduced ? REDUCED_DURATION_MS : 0) : durationMs;

    function at(t) {
      var progress = clamp01(t);
      var eased = easeInOutCubic(progress);
      if (direction === 0) {
        return { progress: 1, eased: 1, fromY: 0, toY: 0, fromScale: 1, toScale: 1, done: true };
      }
      // El origen sube/baja y desaparece; el destino entra desde el lado opuesto.
      return {
        progress: progress,
        eased: eased,
        fromY: direction * distanceY * eased,
        toY: direction * -distanceY * (1 - eased),
        fromScale: 1 - 0.03 * eased,
        toScale: 0.97 + 0.03 * eased,
        done: progress >= 1,
      };
    }

    return {
      from: from,
      to: to,
      direction: direction,
      distanceY: distanceY,
      durationMs: duration,
      reducedMotion: reduced,
      at: at,
    };
  }

  function eachGroup(groups, fn) {
    Object.keys(groups || {}).forEach(function (floor) {
      var g = groups[floor];
      if (g) fn(g, Number(floor));
    });
  }

  /** Deja todas las plantas en reposo (y=0, escala 1). */
  function normalize(groups) {
    eachGroup(groups, function (g) {
      if (g.position) g.position.y = 0;
      if (g.scale) {
        g.scale.x = 1;
        g.scale.y = 1;
        g.scale.z = 1;
      }
    });
  }

  /**
   * Aplica un instante del viaje a los adaptadores de grupo.
   * Devuelve `true` cuando el viaje ha terminado.
   */
  function applyFrame(groups, run, t) {
    var destination = groups[run.to];
    var origin = groups[run.from];
    if (!destination || !origin) return true;
    destination.visible = true;
    var frame = run.at(t);
    if (frame.done) {
      origin.visible = false;
      destination.position.y = 0;
      destination.scale.x = 1;
      destination.scale.y = 1;
      destination.scale.z = 1;
      origin.position.y = 0;
      origin.scale.x = 1;
      origin.scale.y = 1;
      origin.scale.z = 1;
      return true;
    }
    origin.position.y = frame.fromY;
    origin.scale.x = frame.fromScale;
    origin.scale.y = 1;
    origin.scale.z = frame.fromScale;
    destination.position.y = frame.toY;
    destination.scale.x = frame.toScale;
    destination.scale.y = 1;
    destination.scale.z = frame.toScale;
    return false;
  }

  /**
   * Runner de animación. `clock` y `frame` se pueden inyectar en pruebas.
   * @param {object} options groups, requestRender, clock, frame, reducedMotion…
   */
  function createTransition(options) {
    var opts = options || {};
    var groups = opts.groups || {};
    var requestRender = opts.requestRender || function () {};
    var clock = opts.clock || function () { return (typeof performance !== 'undefined' ? performance.now() : Date.now()); };
    var frame = opts.frame || function (cb) { return requestAnimationFrame(cb); };
    var reduced = opts.reducedMotion === true;
    var busy = false;

    function travel(trip) {
      var req = trip || {};
      var run = createRun({
        from: req.from,
        to: req.to,
        distanceY: opts.distanceY,
        durationMs: opts.durationMs,
        reducedMotion: reduced,
      });
      if (run.direction === 0) return Promise.resolve({ from: run.from, to: run.to, skipped: true });
      busy = true;
      var start = clock();
      return new Promise(function (resolve) {
        function step() {
          var elapsed = clock() - start;
          var t = run.durationMs <= 0 ? 1 : elapsed / run.durationMs;
          var done = applyFrame(groups, run, t);
          requestRender();
          if (req.onProgress) {
            try { req.onProgress(clamp01(t), run.direction); } catch (e) { /* el consumidor no rompe el viaje */ }
          }
          if (!done) {
            frame(step);
            return;
          }
          busy = false;
          resolve({ from: run.from, to: run.to, direction: run.direction, durationMs: run.durationMs });
        }
        step();
      });
    }

    return {
      travel: travel,
      isBusy: function () { return busy; },
      setReducedMotion: function (value) { reduced = value === true; },
      reducedMotion: function () { return reduced; },
    };
  }

  return {
    DEFAULT_DURATION_MS: DEFAULT_DURATION_MS,
    DEFAULT_DISTANCE_Y: DEFAULT_DISTANCE_Y,
    REDUCED_DURATION_MS: REDUCED_DURATION_MS,
    easeInOutCubic: easeInOutCubic,
    directionOf: directionOf,
    createRun: createRun,
    applyFrame: applyFrame,
    normalize: normalize,
    createTransition: createTransition,
  };
});

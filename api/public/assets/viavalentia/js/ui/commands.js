/**
 * commands.js — acciones del plano (F149 / RF-578, RF-587).
 *
 * Contiene las piezas **puras y comprobables** de la interacción:
 *   - máquina de estados de «mantener pulsado para abrir» (1,2 s),
 *   - luz optimista con revalidación,
 *   - construcción del menú en arco según capacidades y permisos.
 *
 * UMD: `window.VVCommands` / `module.exports`. La parte DOM/3D vive en main.js.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVCommands = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var HOLD_MS = 1200;
  var LIGHT_RECHECK_MS = [0, 1800, 5000];

  /**
   * Máquina de «mantener pulsado».
   * @param {number} holdMs
   */
  function createHold(holdMs) {
    var limit = holdMs || HOLD_MS;
    var startedAt = null;
    var fired = false;

    return {
      start(now) {
        if (fired) return false;
        startedAt = now || Date.now();
        return true;
      },
      progress(now) {
        if (startedAt === null) return 0;
        return Math.min(1, ((now || Date.now()) - startedAt) / limit);
      },
      cancel() {
        startedAt = null;
        fired = false;
        return true;
      },
      /** true cuando se completa el tiempo (y solo la primera vez). */
      release(now) {
        if (startedAt === null || fired) {
          startedAt = null;
          return false;
        }
        var elapsed = (now || Date.now()) - startedAt;
        startedAt = null;
        if (elapsed >= limit) {
          fired = true;
          return true;
        }
        return false;
      },
      elapsed(now) {
        return startedAt === null ? 0 : (now || Date.now()) - startedAt;
      },
      isHolding() {
        return startedAt !== null;
      },
      reset() {
        startedAt = null;
        fired = false;
      },
    };
  }

  /**
   * Menú de acciones de una sala, filtrado por capacidades.
   *
   * @param {object} visual salida de VVRoomVisual.derive
   * @param {object} [opts] {readOnly:boolean}
   * @returns {Array<{id:string,label:string,icon:string,enabled:boolean,reason?:string}>}
   */
  function actionsFor(visual, opts) {
    var options = opts || {};
    var caps = visual.capabilities || {};
    var readOnly = options.readOnly === true;
    var noDevices = visual.noDevices === true;
    // F149.2: hueco de la planta sin habitación asignada. Se abre el menú, pero
    // todas las acciones quedan desactivadas con su motivo.
    var unassigned = visual.unassigned === true;
    var blocked = function (reason) { return unassigned ? reason : ''; };
    var list = [];

    list.push({
      id: 'unlock',
      label: 'Abrir',
      icon: '🔓',
      enabled: !readOnly && !noDevices && !unassigned && caps.lock !== false,
      reason: blocked('Hueco sin habitación asignada')
        || (noDevices ? 'Sala sin dispositivos' : (readOnly ? 'Sin permiso para abrir' : '')),
    });
    list.push({
      id: 'light',
      label: 'Luz',
      icon: '💡',
      enabled: !readOnly && !noDevices && !unassigned && caps.light !== false,
      reason: blocked('Hueco sin habitación asignada')
        || (noDevices ? 'Sala sin luz instalada' : (readOnly ? 'Sin permiso para cambiar la luz' : '')),
    });
    list.push({
      id: 'info',
      label: 'Info',
      icon: 'ℹ️',
      enabled: !unassigned,
      reason: blocked('Hueco sin habitación asignada'),
    });
    list.push({
      id: 'occupations',
      label: 'Ocupaciones',
      icon: '👥',
      enabled: !unassigned,
      reason: blocked('Hueco sin habitación asignada'),
    });
    return list;
  }

  /**
   * Luz optimista: aplica el cambio y devuelve el orden de revalidación.
   * @param {object} current visual actual
   * @param {string} next 'ON'|'OFF'
   */
  function optimisticLight(current, next) {
    var previous = current && current.light ? { state: current.light.on ? 'ON' : 'OFF' } : { state: null };
    return {
      previous: previous.state,
      intended: next,
      pending: true,
      recheckMs: LIGHT_RECHECK_MS.slice(),
    };
  }

  /** ¿Debe reintentarse la lectura de luz tras la orden? */
  function shouldRecheck(attempt, elapsedMs) {
    var ms = LIGHT_RECHECK_MS[attempt];
    if (ms === undefined) return false;
    // El primer rechequeo es inmediato; los siguientes esperan su turno.
    if (attempt === 0) return true;
    return elapsedMs >= ms;
  }

  return {
    HOLD_MS: HOLD_MS,
    LIGHT_RECHECK_MS: LIGHT_RECHECK_MS,
    createHold: createHold,
    actionsFor: actionsFor,
    optimisticLight: optimisticLight,
    shouldRecheck: shouldRecheck,
  };
});

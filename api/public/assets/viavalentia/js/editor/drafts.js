/**
 * drafts.js — borrador de cambios del editor del plano (F149 / RF-581).
 *
 * Modelo puro: aplicar un cambio sobre la lista de asignaciones, deshacer,
 * rehacer, contar cambios pendientes y fusionar tras un 409 de concurrencia.
 *
 * UMD: `window.VVDrafts` / `module.exports`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVDrafts = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  /**
   * @param {Array<{floor:number,slot_key:string,kind:string,room_id:?number,camera_id:?number}>} assignments
   */
  function create(assignments) {
    var base = JSON.parse(JSON.stringify(assignments || []));
    var changes = [];
    var redoStack = [];

    function keyOf(floor, slot) {
      return Number(floor) + '/' + String(slot);
    }

    function findCurrent(floor, slot) {
      // El último cambio manda sobre el estado base.
      for (var i = changes.length - 1; i >= 0; i--) {
        var c = changes[i];
        if (keyOf(c.floor, c.slot_key) === keyOf(floor, slot)) {
          return c;
        }
      }
      return (base || []).filter(function (a) {
        return keyOf(a.floor, a.slot_key) === keyOf(floor, slot);
      })[0] || null;
    }

    function sameAsBefore(change) {
      var original = (base || []).filter(function (a) {
        return keyOf(a.floor, a.slot_key) === keyOf(change.floor, change.slot_key);
      })[0] || null;
      if (!original && change.room_id === null && change.camera_id === null) return true;
      if (!original) return false;
      return (original.kind === change.kind)
        && ((original.room_id || null) === (change.room_id || null))
        && ((original.camera_id || null) === (change.camera_id || null));
    }

    /**
     * @param {object} change {floor, slot_key, kind, room_id?, camera_id?}
     * @returns {boolean} si se añadió al borrador
     */
    function assign(change) {
      var normalized = {
        floor: Number(change.floor),
        slot_key: String(change.slot_key),
        kind: String(change.kind).toUpperCase(),
        room_id: change.room_id === undefined ? null : (change.room_id === null ? null : Number(change.room_id)),
        camera_id: change.camera_id === undefined ? null : (change.camera_id === null ? null : Number(change.camera_id)),
      };
      if (normalized.kind === 'ROOM' && normalized.camera_id !== null) return false;
      if (normalized.kind === 'CAMERA' && normalized.room_id !== null) return false;

      // Evitar duplicar el mismo elemento en dos posiciones del borrador.
      var ref = normalized.room_id !== null ? 'R' + normalized.room_id : (normalized.camera_id !== null ? 'C' + normalized.camera_id : null);
      if (ref) {
        var selfKey = keyOf(normalized.floor, normalized.slot_key);
        var otherKeyOf = function (entry) {
          var otherRef = (entry.room_id !== null && entry.room_id !== undefined)
            ? 'R' + entry.room_id
            : ((entry.camera_id !== null && entry.camera_id !== undefined) ? 'C' + entry.camera_id : null);
          return otherRef;
        };
        // Cambios del borrador.
        for (var i = 0; i < changes.length; i++) {
          var c = changes[i];
          if (keyOf(c.floor, c.slot_key) === selfKey) continue;
          if (otherKeyOf(c) === ref) return false;
        }
        // Estado actual del servidor (una sala no puede estar en dos sitios).
        for (var j = 0; j < base.length; j++) {
          var a = base[j];
          if (keyOf(a.floor, a.slot_key) === selfKey) continue;
          if (otherKeyOf(a) === ref) return false;
        }
      }

      changes.push(normalized);
      redoStack = [];
      return true;
    }

    function undo() {
      if (!changes.length) return false;
      redoStack.push(changes.pop());
      return true;
    }

    function redo() {
      if (!redoStack.length) return false;
      changes.push(redoStack.pop());
      return true;
    }

    function pending() {
      // Solo cuenta el último cambio de cada posición (los anteriores están
      // superados) y solo si difiere del estado del servidor.
      var last = {};
      changes.forEach(function (c) {
        last[keyOf(c.floor, c.slot_key)] = c;
      });
      return Object.keys(last).map(function (k) { return last[k]; })
        .filter(function (c) { return !sameAsBefore(c); });
    }

    function count() {
      return pending().length;
    }

    function list() {
      return pending().map(function (c) { return Object.assign({}, c); });
    }

    function reset() {
      changes = [];
      redoStack = [];
    }

    /** Tras un 409: se queda el texto de cambios y se rebasa la revisión. */
    function rebase(assignments, revision) {
      base = JSON.parse(JSON.stringify(assignments || []));
      return { revision: revision, pending: count() };
    }

    function current(floor, slot) {
      return findCurrent(floor, slot);
    }

    return {
      assign: assign,
      undo: undo,
      redo: redo,
      pending: pending,
      list: list,
      count: count,
      reset: reset,
      rebase: rebase,
      current: current,
      canUndo: () => changes.length > 0,
      canRedo: () => redoStack.length > 0,
    };
  }

  return { create: create };
});

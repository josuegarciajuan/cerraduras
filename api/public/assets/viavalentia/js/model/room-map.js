/**
 * room-map.js — posición del plano ↔ habitación asignada (F149.4).
 *
 * La geometría rotula cada hueco con su **número de posición** (`201`…`420`),
 * mientras que la plantilla puede tener asignada una **sala distinta** en ese
 * hueco (p. ej. la posición `303` contiene `HOTEL1`). Sin esta capa, la
 * interfaz busca una habitación llamada `303`, no la encuentra y abre la ficha
 * de «hueco sin asignar».
 *
 * Este módulo es puro (sin DOM ni Three.js) y traduce en los dos sentidos:
 *
 *   posición `303` ──▶ sala `HOTEL1` (room_id 489)
 *   sala `HOTEL1`  ──▶ posición `303`
 *
 * UMD: `window.VVRoomMap` en el navegador, `module.exports` en Node.
 */
(function (root, factory) {
  var mod = factory();
  if (typeof module === 'object' && module.exports) {
    module.exports = mod;
  } else {
    root.VVRoomMap = mod;
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  function str(value) {
    return value === null || value === undefined ? '' : String(value);
  }

  function num(value) {
    var n = Number(value);
    return isFinite(n) ? n : null;
  }

  /**
   * @param {Array<{floor:number,slot_key:string,kind:string,room_code?:?string,room_id?:?number}>} assignments
   *   `layout.assignments` tal y como lo devuelve la API.
   * @param {Array<{floor:number,rooms:Array<{slot:string,code:string}>}>} floorPlans
   *   Plantas de `VVGeometry.build`, que aportan posición y hueco.
   */
  function create(assignments, floorPlans) {
    var byPosition = {};      // '303' → {code, roomId, floor, slot}
    var positionByRoom = {};  // 'HOTEL1' → '303'
    var idByRoom = {};        // 'HOTEL1' → 489
    var positionBySlot = {};  // '3/H18' → '303'

    (floorPlans || []).forEach(function (plan) {
      var floor = num(plan && plan.floor);
      if (floor === null) return;
      (plan.rooms || []).forEach(function (room) {
        if (!room) return;
        var code = str(room.code);
        if (!code) return;
        positionBySlot[floor + '/' + str(room.slot)] = code;
      });
    });

    (assignments || []).forEach(function (a) {
      if (!a || str(a.kind).toUpperCase() !== 'ROOM') return;
      var roomCode = str(a.room_code);
      var roomId = num(a.room_id);
      var floor = num(a.floor);
      if (!roomCode || roomId === null || roomId <= 0 || floor === null) return;
      var position = positionBySlot[floor + '/' + str(a.slot_key)];
      if (!position) return;
      byPosition[position] = {
        code: roomCode,
        roomId: roomId,
        floor: floor,
        slot: str(a.slot_key),
      };
      positionByRoom[roomCode] = position;
      idByRoom[roomCode] = roomId;
    });

    /** Hueco de la plantilla que contiene esa sala (`HOTEL1` → `303`). */
    function positionFor(code) {
      return positionByRoom[str(code)] || str(code);
    }

    /** Asignación de un hueco (`303` → HOTEL1); `null` si está vacío. */
    function roomAt(code) {
      return byPosition[str(code)] || null;
    }

    /** Código real de la sala del hueco; el propio hueco si está vacío. */
    function roomCodeFor(code) {
      var assigned = byPosition[str(code)];
      return assigned ? assigned.code : str(code);
    }

    /** id interno de la sala, buscando por hueco o por código real. */
    function roomIdFor(code) {
      var key = str(code);
      if (byPosition[key]) return byPosition[key].roomId;
      if (idByRoom[key]) return idByRoom[key];
      return null;
    }

    function floorFor(code) {
      var key = str(code);
      if (byPosition[key]) return byPosition[key].floor;
      var position = positionFor(key);
      var assigned = byPosition[position];
      return assigned ? assigned.floor : null;
    }

    function slotFor(code) {
      var key = str(code);
      if (byPosition[key]) return byPosition[key].slot;
      var position = positionFor(key);
      var assigned = byPosition[position];
      return assigned ? assigned.slot : null;
    }

    function isAssignedPosition(code) {
      return byPosition[str(code)] !== undefined;
    }

    return {
      positionFor: positionFor,
      roomAt: roomAt,
      roomCodeFor: roomCodeFor,
      roomIdFor: roomIdFor,
      floorFor: floorFor,
      slotFor: slotFor,
      isAssignedPosition: isAssignedPosition,
      positions: function () { return Object.keys(byPosition); },
      rooms: function () { return Object.keys(positionByRoom); },
    };
  }

  return { create: create };
});

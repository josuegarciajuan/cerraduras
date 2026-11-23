/**
 * camera-map.js — resuelve la cámara visual con su canal real (F149.1 / RF-593, RF-594).
 *
 * Cada planta tiene 5 posiciones `C1..C5`. La plantilla declara el canal
 * (`hotel-realm-chN`) y la asignación del layout aporta el `hotel_camera_id`
 * que consume `/almacen-live?hc=`. Este módulo cruza ambos datos y **nunca
 * inventa** un identificador: si falta la asignación, `assigned=false` y el
 * visor no abre ningún stream.
 *
 * UMD: `window.VVCameraMap` / `module.exports`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVCameraMap = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var CHANNEL_RE = /-ch(\d+)$/i;

  /** Número de canal a partir de `hotel-realm-ch9` (o null si no encaja). */
  function channelNumber(code) {
    var m = CHANNEL_RE.exec(String(code || '').trim());
    if (!m) return null;
    var n = Number(m[1]);
    return isFinite(n) && n > 0 ? n : null;
  }

  /** Etiqueta visible `CH 09`. Sin canal, `CH —`. */
  function channelLabel(n) {
    var num = Number(n);
    if (!isFinite(num) || num <= 0) return 'CH —';
    return 'CH ' + (num < 10 ? '0' + num : String(num));
  }

  function findAssignment(assignments, floor, slot) {
    var list = assignments || [];
    for (var i = 0; i < list.length; i++) {
      var a = list[i];
      if (!a) continue;
      if (String(a.kind || '').toUpperCase() !== 'CAMERA') continue;
      if (Number(a.floor) !== Number(floor)) continue;
      if (String(a.slot_key) !== String(slot)) continue;
      return a;
    }
    return null;
  }

  /**
   * Resuelve una cámara de la geometría con su asignación real.
   * @param {object} camera cámara de `VVGeometry.buildFloor` (slot, channel, x…)
   * @param {number} floor
   * @param {Array<object>} assignments `layout.assignments`
   */
  function resolve(camera, floor, assignments) {
    const cam = camera || {};
    const a = findAssignment(assignments, floor, cam.slot);
    const channelCode = cam.channel || cam.channelCode || null;
    const n = channelNumber(channelCode);
    let id = a && a.camera_id !== null && a.camera_id !== undefined ? Number(a.camera_id) : null;
    if (id !== null && !isFinite(id)) id = null;
    return {
      slot: cam.slot,
      floor: Number(floor),
      x: Number(cam.x),
      y: Number(cam.y),
      z: Number(cam.z),
      yawDeg: Number(cam.yawDeg),
      pitchDeg: Number(cam.pitchDeg),
      fovDeg: Number(cam.fovDeg || 110),
      target: cam.target || null,
      covers: cam.covers || [],
      channelCode: channelCode,
      channelNumber: n,
      channelLabel: channelLabel(n),
      cameraId: id,
      cameraCode: a ? (a.camera_code || null) : null,
      assigned: id !== null,
    };
  }

  /** Resuelve todas las cámaras de una planta. */
  function resolveFloor(cameras, floor, assignments) {
    return (cameras || []).map(function (c) { return resolve(c, floor, assignments); });
  }

  /** Vector unitario hacia donde mira la cámara (plano, sin Three.js). */
  function direction(camera) {
    var cam = camera || {};
    if (cam.target) {
      var dx = Number(cam.target.x) - Number(cam.x);
      var dy = Number(cam.target.y) - Number(cam.y);
      var dz = Number(cam.target.z) - Number(cam.z);
      var len = Math.sqrt(dx * dx + dy * dy + dz * dz);
      if (len > 1e-6) return { x: dx / len, y: dy / len, z: dz / len };
    }
    var yaw = Number(cam.yawDeg || 0) * Math.PI / 180;
    var pitch = Number(cam.pitchDeg || 0) * Math.PI / 180;
    return {
      x: Math.cos(yaw) * Math.cos(pitch),
      y: Math.sin(pitch),
      z: Math.sin(yaw) * Math.cos(pitch),
    };
  }

  /** Producto escalar entre la mirada y el vector cámara→punto. */
  function dotTowards(camera, point) {
    var cam = camera || {};
    var dx = Number(point.x) - Number(cam.x);
    var dy = Number(point.y) - Number(cam.y);
    var dz = Number(point.z) - Number(cam.z);
    var len = Math.sqrt(dx * dx + dy * dy + dz * dz);
    if (len < 1e-6) return 1;
    var dir = direction(cam);
    return (dir.x * dx + dir.y * dy + dir.z * dz) / len;
  }

  /** Objetivo canónico del ascensor: el centro de sus puertas. */
  function elevatorTarget(floorPlan) {
    var core = (floorPlan && floorPlan.core) || { x1: 6.8, z0: 3.2, z1: 10.8 };
    return { x: Number(core.x1), y: 1.05, z: (Number(core.z0) + Number(core.z1)) / 2 };
  }

  /** ¿La cámara mira al ascensor? (C3 debe cumplirlo en las tres plantas). */
  function facesElevator(camera, floorPlan, minDot) {
    var limit = minDot === undefined ? 0.95 : Number(minDot);
    return dotTowards(camera, elevatorTarget(floorPlan)) >= limit;
  }

  /** Cámaras cuyo slot sea C3 (la frontal del núcleo). */
  function frontCamera(cameras) {
    var list = cameras || [];
    for (var i = 0; i < list.length; i++) {
      if (String(list[i].slot) === 'C3') return list[i];
    }
    return null;
  }

  return {
    channelNumber: channelNumber,
    channelLabel: channelLabel,
    resolve: resolve,
    resolveFloor: resolveFloor,
    direction: direction,
    dotTowards: dotTowards,
    elevatorTarget: elevatorTarget,
    facesElevator: facesElevator,
    frontCamera: frontCamera,
  };
});

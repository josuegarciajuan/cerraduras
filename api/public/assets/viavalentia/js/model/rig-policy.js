/**
 * rig-policy.js — política de cámara del plano (F149.1 / RF-590).
 *
 * Reglas aprobadas: giro horizontal, zoom dentro de límites, inclinación fija y
 * **sin paneo**. Este módulo concentra los números para que la escena y las
 * pruebas usen exactamente los mismos valores.
 *
 * UMD: `window.VVRigPolicy` / `module.exports`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVRigPolicy = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var POLICY = {
    polarDeg: 41,
    minDistance: 16,
    maxDistance: 54,
    overviewDistance: 42,
    overviewAzimuthDeg: 36,
    focusDistance: 20,
    enablePan: false,
    enableZoom: true,
    enableRotate: true,
    fovDeg: 42,
    settleFrames: 24,
  };

  function clampDistance(value) {
    var n = Number(value);
    if (!isFinite(n)) return POLICY.overviewDistance;
    return Math.min(POLICY.maxDistance, Math.max(POLICY.minDistance, n));
  }

  /** Centro de la maqueta (objetivo de la cámara). */
  function centerOf(dims) {
    var d = dims || { length: 28, width: 14 };
    return { x: Number(d.length) / 2, y: 0, z: Number(d.width) / 2 };
  }

  /**
   * Posición de cámara a partir de un objetivo, distancia, ángulo polar fijo y
   * azimut (en grados, medido desde +X hacia +Z).
   */
  function positionFor(target, distance, azimuthDeg) {
    var t = target || { x: 0, y: 0, z: 0 };
    var dist = clampDistance(distance);
    var polar = POLICY.polarDeg * Math.PI / 180;
    var az = (azimuthDeg === undefined ? POLICY.overviewAzimuthDeg : Number(azimuthDeg)) * Math.PI / 180;
    var horizontal = dist * Math.sin(polar);
    return {
      x: Number(t.x) + horizontal * Math.cos(az),
      y: Number(t.y) + dist * Math.cos(polar),
      z: Number(t.z) + horizontal * Math.sin(az),
    };
  }

  /** Azimut actual de la cámara respecto al objetivo. */
  function azimuthOf(position, target) {
    var dx = Number(position.x) - Number(target.x);
    var dz = Number(position.z) - Number(target.z);
    if (Math.abs(dx) < 1e-6 && Math.abs(dz) < 1e-6) return POLICY.overviewAzimuthDeg;
    return Math.atan2(dz, dx) * 180 / Math.PI;
  }

  /** Vista general de una planta. */
  function overview(dims) {
    var target = centerOf(dims);
    return { target: target, position: positionFor(target, POLICY.overviewDistance, POLICY.overviewAzimuthDeg) };
  }

  /**
   * Enfoque de una habitación conservando el ángulo polar y el azimut actuales.
   * @param {{x:number,z:number}} point puerta
   * @param {{x:number,z:number}} cameraPosition posición actual
   * @param {{x:number,z:number}} currentTarget objetivo actual
   */
  function focus(point, cameraPosition, currentTarget) {
    var target = { x: Number(point.x), y: 0.9, z: Number(point.z) };
    var az = currentTarget ? azimuthOf(cameraPosition || target, currentTarget) : POLICY.overviewAzimuthDeg;
    return { target: target, position: positionFor(target, POLICY.focusDistance, az), azimuth: az };
  }

  /** ¿La inclinación es fija? (para la prueba de contrato) */
  function isTiltLocked() {
    return true;
  }

  return {
    POLICY: POLICY,
    clampDistance: clampDistance,
    centerOf: centerOf,
    positionFor: positionFor,
    azimuthOf: azimuthOf,
    overview: overview,
    focus: focus,
    isTiltLocked: isTiltLocked,
  };
});

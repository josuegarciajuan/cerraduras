/**
 * rig.js — cámara estable del plano (F149 / RF-580 · F149.1 / RF-590).
 *
 * Reglas: giro horizontal, zoom acotado, inclinación **fija** y sin paneo. Los
 * números viven en `model/rig-policy.js` (UMD) para que escena y pruebas usen
 * exactamente los mismos límites.
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

const FALLBACK = {
  polarDeg: 40,
  minDistance: 27,
  maxDistance: 58,
  overviewDistance: 46,
  overviewAzimuthDeg: 36,
  focusDistance: 29,
  settleFrames: 24,
};

function policy() {
  const mod = typeof window !== 'undefined' ? window.VVRigPolicy : null;
  return (mod && mod.POLICY) || FALLBACK;
}

export function createRig(camera, domElement, requestRender) {
  const P = policy();

  const controls = new OrbitControls(camera, domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.1;
  controls.enablePan = false;
  controls.enableRotate = true;
  controls.enableZoom = true;
  controls.rotateSpeed = 0.55;
  controls.zoomSpeed = 0.7;

  const polar = P.polarDeg * Math.PI / 180;
  controls.minPolarAngle = polar;
  controls.maxPolarAngle = polar;
  controls.minDistance = P.minDistance;
  controls.maxDistance = P.maxDistance;
  controls.target.set(14, 0, 7);
  controls.addEventListener('change', requestRender);

  let flight = null;
  let locked = false;

  /**
   * OrbitControls con damping necesita varios frames para asentarse. Se
   * ejecutan los mínimos y se repinta: no hay bucle de render permanente.
   */
  function settle(maxFrames) {
    if (locked) return;
    const limit = maxFrames || P.settleFrames;
    let frame = 0;
    const tick = () => {
      const changed = controls.update();
      requestRender();
      frame += 1;
      if (changed && frame < limit) requestAnimationFrame(tick);
    };
    tick();
  }

  function stopFlight() {
    flight = null;
  }

  /** Vuelo suave conservando el polar fijo y el azimut actual. */
  function flyTo(target, options) {
    const opts = options || {};
    const toTarget = new THREE.Vector3(Number(target.x), opts.offsetY !== undefined ? Number(opts.offsetY) : 0.9, Number(target.z));
    const fromPos = camera.position.clone();
    const fromTarget = controls.target.clone();
    const az = Math.atan2(fromPos.z - fromTarget.z, fromPos.x - fromTarget.x) * 180 / Math.PI;
    const distance = Math.min(P.maxDistance, Math.max(P.minDistance, opts.distance || P.focusDistance));
    const horizontal = distance * Math.sin(polar);
    const toPos = new THREE.Vector3(
      toTarget.x + horizontal * Math.cos(az * Math.PI / 180),
      toTarget.y + distance * Math.cos(polar),
      toTarget.z + horizontal * Math.sin(az * Math.PI / 180)
    );
    const duration = opts.duration || 720;
    const start = performance.now();

    const step = () => {
      const t = Math.min(1, (performance.now() - start) / duration);
      const ease = t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
      camera.position.lerpVectors(fromPos, toPos, ease);
      controls.target.lerpVectors(fromTarget, toTarget, ease);
      controls.update();
      requestRender();
      if (t < 1) requestAnimationFrame(step);
      else { flight = null; settle(); }
    };
    flight = step;
    step();
  }

  /** Vista general de la planta; `aspect` (ancho/alto del visor) encuadra. */
  function overview(dims, aspect) {
    const mod = typeof window !== 'undefined' ? window.VVRigPolicy : null;
    const view = mod
      ? mod.overview(dims, aspect)
      : { target: { x: (dims && dims.length || 28) / 2, y: 0, z: (dims && dims.width || 14) / 2 }, position: { x: 30, y: 35, z: 30 } };
    if (flight) stopFlight();
    camera.position.set(view.position.x, view.position.y, view.position.z);
    controls.target.set(view.target.x, view.target.y, view.target.z);
    controls.update();
    settle();
    requestRender();
  }

  /** Coloca la cámara «a ras de pasillo» (diagnóstico). */
  function eyeLevel(door) {
    if (flight) stopFlight();
    const height = 1.65;
    camera.position.set(door.x - (door.nx || 0) * 3.2, height, door.z - (door.nz || 0) * 3.2);
    controls.target.set(door.x, 0.8, door.z);
    controls.update();
    requestRender();
  }

  /**
   * Posición exacta de una cámara de techo mirando a su objetivo (diagnóstico).
   * Se desbloquea el polar solo mientras dura la vista de cámara.
   */
  function debugCamera(cam) {
    if (flight) stopFlight();
    locked = true;
    controls.enabled = false;
    const eye = new THREE.Vector3(cam.x, cam.y, cam.z);
    let forward;
    if (cam.target) {
      forward = new THREE.Vector3(cam.target.x, cam.target.y, cam.target.z).sub(eye).normalize();
    } else {
      const yaw = cam.yawDeg * Math.PI / 180;
      const pitch = cam.pitchDeg * Math.PI / 180;
      forward = new THREE.Vector3(Math.cos(yaw) * Math.cos(pitch), Math.sin(pitch), Math.sin(yaw) * Math.cos(pitch)).normalize();
    }
    camera.position.copy(eye);
    camera.fov = Math.min(120, cam.fovDeg || 110);
    camera.updateProjectionMatrix();
    camera.lookAt(eye.clone().add(forward.multiplyScalar(8)));
    requestRender();
  }

  function resetDebug() {
    locked = false;
    controls.enabled = true;
    camera.fov = 45;
    camera.updateProjectionMatrix();
  }

  return {
    controls,
    flyTo,
    eyeLevel,
    overview,
    debugCamera,
    resetDebug,
    settle,
    policy: () => P,
    isTiltLocked: () => Math.abs(controls.minPolarAngle - controls.maxPolarAngle) < 1e-9,
    isPanEnabled: () => controls.enablePan,
  };
}

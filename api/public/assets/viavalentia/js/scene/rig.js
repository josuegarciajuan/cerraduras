/**
 * rig.js — cámara orbital, vuelo a un punto y modo «a ras de pasillo»
 * (F149 / RF-580).
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { LIMITS } from './renderer.js';

export function createRig(camera, domElement, requestRender) {
  const controls = new OrbitControls(camera, domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.08;
  controls.minPolarAngle = LIMITS.minPolar * Math.PI / 180;
  controls.maxPolarAngle = LIMITS.maxPolar * Math.PI / 180;
  controls.minDistance = LIMITS.minDistance;
  controls.maxDistance = LIMITS.maxDistance;
  controls.target.set(14, 0, 7);
  controls.addEventListener('change', requestRender);

  let flight = null;

  /** Vuelo suave hasta un punto de interés. */
  function flyTo(target, options) {
    const opts = options || {};
    const fromPos = camera.position.clone();
    const fromTarget = controls.target.clone();
    const toTarget = new THREE.Vector3(target.x, target.y || 0, target.z);
    const offset = new THREE.Vector3(
      opts.offsetX !== undefined ? opts.offsetX : 6,
      opts.offsetY !== undefined ? opts.offsetY : 6,
      opts.offsetZ !== undefined ? opts.offsetZ : 8
    );
    const toPos = toTarget.clone().add(offset);
    const duration = opts.duration || 700;
    const start = performance.now();

    const step = () => {
      const t = Math.min(1, (performance.now() - start) / duration);
      const ease = t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2;
      camera.position.lerpVectors(fromPos, toPos, ease);
      controls.target.lerpVectors(fromTarget, toTarget, ease);
      controls.update();
      requestRender();
      if (t < 1) {
        requestAnimationFrame(step);
      } else {
        flight = null;
      }
    };
    flight = step;
    step();
  }

  /** Coloca la cámara «a ras de pasillo» mirando a una puerta. */
  function eyeLevel(door) {
    const height = 1.65;
    const target = new THREE.Vector3(door.x, 0.8, door.z);
    const pos = new THREE.Vector3(
      door.x - (door.nx || 0) * 3.2,
      height,
      door.z - (door.nz || 0) * 3.2
    );
    camera.position.copy(pos);
    controls.target.copy(target);
    controls.update();
    requestRender();
  }

  /** Vista inicial de la planta activa. */
  function overview(dims) {
    const cx = dims.length / 2;
    const cz = dims.width / 2;
    camera.position.set(cx + 16, 34, cz + 22);
    controls.target.set(cx, 0, cz);
    controls.update();
    requestRender();
  }

  /** Posición exacta de una cámara de techo mirando a su objetivo. */
  function debugCamera(cam) {
    const yaw = cam.yawDeg * Math.PI / 180;
    const pitch = cam.pitchDeg * Math.PI / 180;
    const eye = new THREE.Vector3(cam.x, cam.y, cam.z);
    const forward = new THREE.Vector3(Math.cos(yaw), Math.sin(pitch), Math.sin(yaw)).normalize();
    camera.position.copy(eye);
    controls.target.copy(eye.clone().add(forward.multiplyScalar(8)));
    camera.fov = Math.min(120, cam.fovDeg || 110);
    camera.updateProjectionMatrix();
    controls.update();
    requestRender();
  }

  return { controls, flyTo, eyeLevel, overview, debugCamera };
}

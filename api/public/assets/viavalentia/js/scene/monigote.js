/**
 * monigote.js — figura del huésped/trabajador en el plano (F149 / RF-577).
 *
 * Dos niveles de detalle:
 *   - lejos: peón (cilindro + cabeza) que se mueve por el pasillo,
 *   - cerca: figura de arquitecto con brazos, cara (emoji) y destello QR.
 *
 * Posiciones (las mismas del dashboard): OUTSIDE, NEAR_QR, AT_QR, CROSSING,
 * INSIDE, EXITING, WAITING. La trayectoria va del pasillo al umbral y al
 * interior, en la dirección de la normal de la puerta.
 */
import * as THREE from 'three';
import { CSS2DObject } from 'three/addons/renderers/CSS2DRenderer.js';

const FACES = {
  happy: '😊',
  thumbs: '👍',
  question: '❓',
  exit: '👋',
  denied: '🚫',
  idle: '🙂',
};

const OFFSETS = {
  // distancia desde la puerta a lo largo de la normal (positivo = pasillo)
  OUTSIDE: 2.4,
  NEAR_QR: 1.4,
  AT_QR: 0.75,
  WAITING: 0.45,
  CROSSING: 0.15,
  EXITING: 0.45,
  INSIDE: -1.1,
};

export function createMonigote(room) {
  const group = new THREE.Group();
  group.name = 'person-' + room.code;

  const bodyMat = new THREE.MeshStandardMaterial({ color: 0xf2f4f7, roughness: 0.7 });
  const body = new THREE.Mesh(new THREE.CylinderGeometry(0.16, 0.2, 0.85, 12), bodyMat);
  body.position.y = 0.45;
  group.add(body);

  const head = new THREE.Mesh(new THREE.SphereGeometry(0.14, 16, 12), bodyMat.clone());
  head.position.y = 1.02;
  group.add(head);

  const faceEl = document.createElement('div');
  faceEl.className = 'vv-face';
  faceEl.textContent = FACES.idle;
  const face = new CSS2DObject(faceEl);
  face.position.set(0, 1.35, 0);
  group.add(face);

  let current = 'OUTSIDE';
  let targetPos = new THREE.Vector3();
  let visible = true;
  let opacity = 1;

  function positionFor(pos) {
    const offset = OFFSETS[pos] !== undefined ? OFFSETS[pos] : OFFSETS.OUTSIDE;
    return new THREE.Vector3(
      room.door.x + room.door.nx * offset,
      0,
      room.door.z + room.door.nz * offset
    );
  }

  function set(pos, faceName, nextOpacity) {
    current = pos || 'OUTSIDE';
    targetPos = positionFor(current);
    group.position.copy(targetPos);
    faceEl.textContent = FACES[faceName] || FACES.idle;
    opacity = nextOpacity === undefined ? 1 : nextOpacity;
    bodyMat.transparent = opacity < 1;
    bodyMat.opacity = opacity;
    head.material.transparent = opacity < 1;
    head.material.opacity = opacity;
    faceEl.style.opacity = String(opacity);
    faceEl.style.filter = current === 'INSIDE' ? 'grayscale(0.3)' : 'none';
    group.visible = visible;
  }

  function setVisible(value) {
    visible = value;
    group.visible = value;
  }

  set('OUTSIDE', 'idle', 1);

  return {
    group,
    set,
    setVisible,
    get position() { return current; },
    isVisible: () => visible,
  };
}

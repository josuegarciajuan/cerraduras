/**
 * camera-dome.js — cúpula de cámara, canal visible y orientación
 * (F149 / RF-579 · F149.1 / RF-593, RF-594).
 *
 * Cada cámara de pasillo se dibuja como un domo ahumado con un cono corto que
 * indica hacia dónde mira, una etiqueta `CH nn` con su canal real y una marca
 * pequeña en cada puerta que declara cubrir. El domo lleva metadatos
 * (`userData.pick`) para que el picking abra el `hotel_camera_id` correcto.
 */
import * as THREE from 'three';
import { CSS2DObject } from 'three/addons/renderers/CSS2DRenderer.js';

const COVERAGE_COLOR = {
  direct: 0x2f6fb8,
  pillar: 0xc98a2b,
  corridor: 0x6b56b8,
};

function label(text, className) {
  const el = document.createElement('div');
  el.className = className || 'vv-label';
  el.textContent = text;
  return new CSS2DObject(el);
}

function directionOf(camera) {
  const mod = typeof window !== 'undefined' ? window.VVCameraMap : null;
  if (mod && mod.direction) {
    const d = mod.direction(camera);
    return new THREE.Vector3(d.x, d.y, d.z).normalize();
  }
  const yaw = Number(camera.yawDeg || 0) * Math.PI / 180;
  const pitch = Number(camera.pitchDeg || 0) * Math.PI / 180;
  return new THREE.Vector3(Math.cos(yaw) * Math.cos(pitch), Math.sin(pitch), Math.sin(yaw) * Math.cos(pitch)).normalize();
}

export function buildCameraDome(camera, roomBySlot) {
  const group = new THREE.Group();
  group.name = 'camera-' + camera.slot;
  group.position.set(camera.x, camera.y, camera.z);
  group.userData.camera = camera;

  const dome = new THREE.Mesh(
    new THREE.SphereGeometry(0.16, 16, 12, 0, Math.PI * 2, 0, Math.PI / 2),
    new THREE.MeshStandardMaterial({ color: 0x30363d, roughness: 0.4, metalness: 0.3 })
  );
  dome.rotation.x = Math.PI;
  dome.castShadow = false;
  dome.userData.pick = { kind: 'camera', camera };
  group.add(dome);

  // Zona de clic algo mayor que el domo. Material invisible pero raycastable.
  const hitbox = new THREE.Mesh(
    new THREE.SphereGeometry(0.34, 10, 8),
    new THREE.MeshBasicMaterial({ transparent: true, opacity: 0, depthWrite: false })
  );
  hitbox.name = 'camera-hit-' + camera.slot;
  hitbox.userData.pick = { kind: 'camera', camera };
  group.add(hitbox);

  const dir = directionOf(camera);

  // Cono corto de orientación (2,5 m), no un frustum completo.
  const coneLen = 2.5;
  const cone = new THREE.Mesh(
    new THREE.ConeGeometry(0.55, coneLen, 16, 1, true),
    new THREE.MeshBasicMaterial({ color: 0x93c5fd, transparent: true, opacity: 0.14, side: THREE.DoubleSide, depthWrite: false })
  );
  cone.position.copy(dir.clone().multiplyScalar(coneLen / 2));
  cone.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), dir);
  group.add(cone);

  // Etiqueta con el canal real (`CH 09`). Se escalona en vertical para que dos
  // domos enfrentados (C1/C5, C2/C4) no se pisen en pantalla.
  const stagger = camera.slot === 'C1' || camera.slot === 'C3' || camera.slot === 'C4' ? 0.55 : 0.95;
  const tag = label(camera.channelLabel || 'CH —', 'vv-label vv-label--camera'
    + (camera.assigned === false ? ' vv-label--unassigned' : ''));
  tag.position.set(dir.x * 0.32, stagger, dir.z * 0.32);
  tag.center.set(0.5, 0.5);
  tag.userData = { kind: 'camera-label', camera: camera.slot };
  group.add(tag);

  // Marca en cada puerta cubierta.
  (camera.covers || []).forEach((cover) => {
    const room = roomBySlot[cover.slot];
    if (!room) return;
    const color = COVERAGE_COLOR[cover.coverage] || 0x94a3b8;
    const dot = new THREE.Mesh(
      new THREE.CircleGeometry(0.18, 16),
      new THREE.MeshBasicMaterial({ color, transparent: true, opacity: 0.5, side: THREE.DoubleSide, depthWrite: false })
    );
    dot.rotation.x = -Math.PI / 2;
    dot.position.set(room.door.x - camera.x, -camera.y + 0.45, room.door.z - camera.z);
    dot.userData = { camera: camera.slot, slot: cover.slot, coverage: cover.coverage };
    group.add(dot);
  });

  return group;
}

/**
 * Construye las 5 cámaras de una planta resolviendo su asignación real.
 * @param {object} floorPlan geometría de la planta
 * @param {Array<object>} [assignments] `layout.assignments`
 */
export function buildCameras(floorPlan, assignments) {
  const roomBySlot = {};
  floorPlan.rooms.forEach((r) => { roomBySlot[r.slot] = r; });
  const mod = typeof window !== 'undefined' ? window.VVCameraMap : null;
  const cameras = mod
    ? mod.resolveFloor(floorPlan.cameras, floorPlan.floor, assignments || [])
    : floorPlan.cameras.map((c) => Object.assign({}, c, { channelLabel: c.channel || 'CH —', assigned: false, cameraId: null }));
  const group = new THREE.Group();
  group.name = 'cameras-' + floorPlan.floor;
  group.userData.cameras = cameras;
  cameras.forEach((cam) => {
    group.add(buildCameraDome(cam, roomBySlot));
  });
  return group;
}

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
    new THREE.SphereGeometry(0.18, 16, 12, 0, Math.PI * 2, 0, Math.PI / 2),
    new THREE.MeshStandardMaterial({ color: 0x30363d, roughness: 0.4, metalness: 0.3 })
  );
  dome.rotation.x = Math.PI;
  dome.castShadow = false;
  dome.userData.pick = { kind: 'camera', camera };
  group.add(dome);

  // Zona de clic generosa: el domo es pequeño a distancia de plano general.
  // Material invisible pero raycastable.
  const hitbox = new THREE.Mesh(
    new THREE.SphereGeometry(0.62, 10, 8),
    new THREE.MeshBasicMaterial({ transparent: true, opacity: 0, depthWrite: false })
  );
  hitbox.name = 'camera-hit-' + camera.slot;
  hitbox.userData.pick = { kind: 'camera', camera };
  group.add(hitbox);

  const dir = directionOf(camera);

  // Cono de orientación (2,5 m). La punta nace en el domo y la base ancha
  // queda hacia donde mira la cámara (F149.2: antes estaba invertido).
  const coneLen = 2.5;
  const cone = new THREE.Mesh(
    new THREE.ConeGeometry(0.62, coneLen, 20, 1, true),
    new THREE.MeshBasicMaterial({ color: 0x2f6fb8, transparent: true, opacity: 0.34, side: THREE.DoubleSide, depthWrite: false })
  );
  cone.position.copy(dir.clone().multiplyScalar(coneLen / 2));
  cone.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), dir.clone().negate());
  cone.name = 'camera-cone-' + camera.slot;
  cone.userData.pick = { kind: 'camera', camera };
  // Arista del cono: da volumen a un material translúcido muy claro.
  cone.add(new THREE.LineSegments(
    new THREE.EdgesGeometry(cone.geometry),
    new THREE.LineBasicMaterial({ color: 0x1d4b86, transparent: true, opacity: 0.55 })
  ));
  group.add(cone);

  // Etiqueta con el canal real (`CH 09`). Se escalona en vertical para que dos
  // domos enfrentados (C1/C5, C2/C4) no se pisen en pantalla. F149.2: la
  // etiqueta es clicable (abre el directo) y accesible por teclado.
  const stagger = camera.slot === 'C1' || camera.slot === 'C3' || camera.slot === 'C4' ? 0.55 : 0.95;
  const tag = label(camera.channelLabel || 'CH —', 'vv-label vv-label--camera vv-label--interactive'
    + (camera.assigned === false ? ' vv-label--unassigned' : ''));
  tag.position.set(dir.x * 0.32, stagger, dir.z * 0.32);
  tag.center.set(0.5, 0.5);
  tag.userData = { kind: 'camera-label', camera: camera.slot };
  const tagEl = tag.element;
  tagEl.dataset.vvCamera = camera.slot;
  tagEl.style.pointerEvents = 'auto';
  tagEl.style.cursor = 'pointer';
  tagEl.setAttribute('role', 'button');
  tagEl.setAttribute('tabindex', '0');
  tagEl.setAttribute('aria-label', 'Abrir el directo de la cámara ' + (camera.channelLabel || camera.slot));
  tagEl.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter' || ev.key === ' ') {
      ev.preventDefault();
      tagEl.click();
    }
  });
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

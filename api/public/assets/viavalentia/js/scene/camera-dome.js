/**
 * camera-dome.js — cúpula de cámara y orientación (F149 / RF-579).
 *
 * Cada cámara de pasillo se dibuja como un domo ahumado con un cono **corto**
 * (2,5 m) que indica hacia dónde mira, y una marca pequeña en cada puerta que
 * declara cubrir (color según la calidad de visión). Así la cobertura se lee sin
 * tapar la maqueta.
 */
import * as THREE from 'three';

const COVERAGE_COLOR = {
  direct: 0x60a5fa,
  pillar: 0xf59e0b,
  corridor: 0x8b5cf6,
};

export function buildCameraDome(camera, roomBySlot) {
  const group = new THREE.Group();
  group.name = 'camera-' + camera.slot;
  group.position.set(camera.x, camera.y, camera.z);

  const dome = new THREE.Mesh(
    new THREE.SphereGeometry(0.16, 16, 12, 0, Math.PI * 2, 0, Math.PI / 2),
    new THREE.MeshStandardMaterial({ color: 0x30363d, roughness: 0.4, metalness: 0.3 })
  );
  dome.rotation.x = Math.PI;
  group.add(dome);

  const yaw = camera.yawDeg * Math.PI / 180;
  const pitch = camera.pitchDeg * Math.PI / 180;
  const dir = new THREE.Vector3(Math.cos(yaw) * Math.cos(pitch), Math.sin(pitch), Math.sin(yaw) * Math.cos(pitch)).normalize();

  // Cono corto de orientación (2,5 m), no un frustum completo.
  const coneLen = 2.5;
  const coneRadius = 0.55;
  const coneGeo = new THREE.ConeGeometry(coneRadius, coneLen, 16, 1, true);
  const cone = new THREE.Mesh(
    coneGeo,
    new THREE.MeshBasicMaterial({ color: 0x93c5fd, transparent: true, opacity: 0.12, side: THREE.DoubleSide, depthWrite: false })
  );
  cone.position.copy(dir.clone().multiplyScalar(coneLen / 2));
  cone.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), dir);
  group.add(cone);

  // Marca en cada puerta cubierta.
  camera.covers.forEach((cover) => {
    const room = roomBySlot[cover.slot];
    if (!room) return;
    const color = COVERAGE_COLOR[cover.coverage] || 0x94a3b8;
    const dot = new THREE.Mesh(
      new THREE.CircleGeometry(0.18, 16),
      new THREE.MeshBasicMaterial({ color, transparent: true, opacity: 0.55, side: THREE.DoubleSide, depthWrite: false })
    );
    dot.rotation.x = -Math.PI / 2;
    dot.position.set(room.door.x - camera.x, -camera.y + 0.45, room.door.z - camera.z);
    dot.userData = { camera: camera.slot, slot: cover.slot, coverage: cover.coverage };
    group.add(dot);
  });

  return group;
}

export function buildCameras(floorPlan) {
  const roomBySlot = {};
  floorPlan.rooms.forEach((r) => { roomBySlot[r.slot] = r; });
  const group = new THREE.Group();
  group.name = 'cameras-' + floorPlan.floor;
  floorPlan.cameras.forEach((cam) => {
    group.add(buildCameraDome(cam, roomBySlot));
  });
  return group;
}

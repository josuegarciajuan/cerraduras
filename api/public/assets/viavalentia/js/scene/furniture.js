/**
 * furniture.js — mobiliario low-poly del plano (F149).
 *
 * Reproduce lo que se ve en las cámaras: chester negros, mesa de cristal,
 * sillones azules con mesa redonda, armarios blancos, papelera de lamas y
 * carros de limpieza. Todo con primitivas: sin texturas ni modelos externos.
 */
import * as THREE from 'three';

function box(w, h, d, material) {
  const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), material);
  m.castShadow = true;
  m.receiveShadow = true;
  return m;
}

function chester(material, x, z, rotationY) {
  const group = new THREE.Group();
  const seat = box(1.9, 0.45, 0.9, material);
  seat.position.y = 0.35;
  group.add(seat);
  const back = box(1.9, 0.75, 0.2, material);
  back.position.set(0, 0.7, -0.35);
  group.add(back);
  const armL = box(0.22, 0.55, 0.9, material);
  armL.position.set(-0.84, 0.55, 0);
  group.add(armL);
  const armR = armL.clone();
  armR.position.x = 0.84;
  group.add(armR);
  group.position.set(x, 0, z);
  group.rotation.y = rotationY || 0;
  return group;
}

function armchair(material, frameMaterial, x, z, rotationY) {
  const group = new THREE.Group();
  const seat = box(0.7, 0.4, 0.7, material);
  seat.position.y = 0.42;
  group.add(seat);
  const back = box(0.7, 0.6, 0.12, material);
  back.position.set(0, 0.72, -0.3);
  group.add(back);
  const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.03, 0.03, 0.42, 8), frameMaterial);
  [-0.3, 0.3].forEach((dx) => [-0.3, 0.3].forEach((dz) => {
    const l = leg.clone();
    l.position.set(dx, 0.21, dz);
    group.add(l);
  }));
  group.position.set(x, 0, z);
  group.rotation.y = rotationY || 0;
  return group;
}

/** @param {object} floorPlan @param {object} materials */
export function buildFurniture(floorPlan, materials) {
  const group = new THREE.Group();
  group.name = 'furniture-' + floorPlan.floor;
  const fabric = new THREE.MeshStandardMaterial({ color: 0x1a1a1e, roughness: 0.85 });
  const blue = new THREE.MeshStandardMaterial({ color: 0x2f4a7a, roughness: 0.8 });
  const wood = materials.wood;
  const white = new THREE.MeshStandardMaterial({ color: 0xf2f4f7, roughness: 0.6 });
  const glass = new THREE.MeshPhysicalMaterial({ color: 0xdfe9f5, roughness: 0.1, transmission: 0.7, transparent: true, opacity: 0.4 });

  (floorPlan.furniture.lobby || []).forEach((item) => {
    switch (item.kind) {
      case 'chester':
        group.add(chester(fabric, item.x, item.z, (item.rot || 0) * Math.PI / 180));
        break;
      case 'armchair':
        group.add(armchair(blue, wood, item.x, item.z, (item.rot || 0) * Math.PI / 180));
        break;
      case 'glass_table': {
        const top = box(1.4, 0.05, 0.8, glass);
        top.position.set(item.x, 0.42, item.z);
        group.add(top);
        break;
      }
      case 'round_table': {
        const top = new THREE.Mesh(new THREE.CylinderGeometry(0.45, 0.45, 0.05, 24), wood);
        top.position.set(item.x, 0.72, item.z);
        group.add(top);
        const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.72, 12), wood);
        leg.position.set(item.x, 0.36, item.z);
        group.add(leg);
        break;
      }
      default:
        break;
    }
  });

  (floorPlan.furniture.core || []).forEach((item) => {
    if (item.kind === 'cabinet' && item.x0 !== undefined) {
      const w = Math.abs(item.x1 - item.x0);
      const cab = box(w, 2.2, 0.6, white);
      cab.position.set((item.x0 + item.x1) / 2, 1.1, item.z - 0.3);
      group.add(cab);
    }
    if (item.kind === 'bin') {
      const bin = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.18, 0.5, 12), materials.steel);
      bin.position.set(item.x, 0.25, item.z);
      group.add(bin);
    }
  });

  (floorPlan.furniture.service || []).forEach((item) => {
    if (item.kind === 'cabinet' && item.x0 !== undefined) {
      const w = Math.abs(item.x1 - item.x0);
      const cab = box(w, 2.1, 0.55, white);
      cab.position.set((item.x0 + item.x1) / 2, 1.05, item.z - 0.28);
      group.add(cab);
    }
    if (item.kind === 'slat_bin') {
      const slats = box(1.1, 0.75, 0.5, wood);
      slats.position.set(item.x, 0.38, item.z);
      group.add(slats);
    }
    if (item.kind === 'cart') {
      const cart = box(0.7, 0.9, 0.5, materials.steel);
      cart.position.set(item.x, 0.45, item.z);
      group.add(cart);
    }
    if (item.kind === 'paintings') {
      for (let i = 0; i < 3; i++) {
        const frame = box(0.05, 0.5, 0.4, new THREE.MeshStandardMaterial({ color: 0x1e3a8a, roughness: 0.5 }));
        frame.position.set(item.x - 0.03, 1.6, item.z - 0.8 + i * 0.8);
        group.add(frame);
      }
    }
  });

  return group;
}

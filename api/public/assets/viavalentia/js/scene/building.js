/**
 * building.js — construye la maqueta de una planta a partir de la geometría
 * pura (F149 / RF-573).
 *
 * Estilo «maqueta de arquitecto»: muros cortados, tres plantas apiladas, núcleo
 * de ascensores, bloque de servicio, pilares, atrio con barandilla y rótulos.
 * Nada de datos en vivo aquí: eso es la fase 7.
 */
import * as THREE from 'three';
import { CSS2DObject } from 'three/addons/renderers/CSS2DRenderer.js';
import { PALETTE } from './materials.js';

const CUT = 1.2;

function box(w, h, d, material) {
  const mesh = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), material);
  mesh.castShadow = true;
  mesh.receiveShadow = true;
  return mesh;
}

function label(text, className) {
  const el = document.createElement('div');
  el.className = className || 'vv-label';
  el.textContent = text;
  return new CSS2DObject(el);
}

/**
 * @param {object} floorPlan resultado de VVGeometry.buildFloor
 * @param {object} materials
 * @param {{showLabels?:boolean}} options
 *
 * F149.1: todas las plantas se construyen con los materiales reales. La
 * visibilidad la gobierna `group.visible` (y el viaje del ascensor), nunca una
 * copia translúcida de los materiales: esas copias eran la causa de que las
 * plantas se vieran «vacías» al cambiar de piso.
 */
export function buildFloor(floorPlan, materials, options) {
  const opts = options || {};
  const dims = floorPlan.dimensions;
  const group = new THREE.Group();
  group.name = 'floor-' + floorPlan.floor;

  const mat = materials;

  // ── Suelo ──────────────────────────────────────────────────────────
  const carpet = floorPlan.center === 'lobby' ? mat.carpetLobby : mat.carpetUpper;
  const floor = box(dims.length, 0.08, dims.width, carpet);
  floor.position.set(dims.length / 2, -0.04, dims.width / 2);
  floor.receiveShadow = true;
  group.add(floor);

  // ── Centro del lobby: mármol beige ─────────────────────────────────
  if (floorPlan.center === 'lobby') {
    const c0 = floorPlan.core;
    const s0 = floorPlan.service;
    const mx0 = c0.x1 + dims.corridor;
    const mx1 = s0.x0 - dims.corridor;
    const mz0 = dims.corridor;
    const mz1 = dims.width - dims.corridor;
    if (mx1 > mx0 && mz1 > mz0) {
      const marble = box(mx1 - mx0, 0.04, mz1 - mz0, mat.marbleBeige);
      marble.position.set((mx0 + mx1) / 2, 0.02, (mz0 + mz1) / 2);
      marble.receiveShadow = true;
      group.add(marble);
    }
  }

  // ── Atrio ──────────────────────────────────────────────────────────
  if (floorPlan.atrium) {
    const a = floorPlan.atrium;
    const hole = new THREE.Mesh(
      new THREE.BoxGeometry(a.x1 - a.x0, 0.1, a.z1 - a.z0),
      new THREE.MeshBasicMaterial({ color: 0x2a241d })
    );
    hole.position.set((a.x0 + a.x1) / 2, 0.02, (a.z0 + a.z1) / 2);
    group.add(hole);

    // Borde de mármol beige.
    const rimT = 0.18;
    const rim = (w, d, x, z) => {
      const m = box(w, 0.06, d, mat.marbleBeige);
      m.position.set(x, 0.06, z);
      group.add(m);
    };
    rim(a.x1 - a.x0 + rimT * 2, rimT, (a.x0 + a.x1) / 2, a.z0 - rimT / 2);
    rim(a.x1 - a.x0 + rimT * 2, rimT, (a.x0 + a.x1) / 2, a.z1 + rimT / 2);
    rim(rimT, a.z1 - a.z0, a.x0 - rimT / 2, (a.z0 + a.z1) / 2);
    rim(rimT, a.z1 - a.z0, a.x1 + rimT / 2, (a.z0 + a.z1) / 2);

    // Barandilla: 3 tubos + pasamanos con postes azul marino.
    const railY = [0.35, 0.6, 0.85, 1.05];
    const postMaterial = mat.navy;
    const tube = (x0, z0, x1, z1, y) => {
      const len = Math.hypot(x1 - x0, z1 - z0);
      const geo = new THREE.CylinderGeometry(0.02, 0.02, len, 8);
      const mesh = new THREE.Mesh(geo, mat.steel);
      mesh.rotation.z = Math.PI / 2;
      mesh.rotation.y = -Math.atan2(z1 - z0, x1 - x0);
      mesh.position.set((x0 + x1) / 2, y, (z0 + z1) / 2);
      group.add(mesh);
    };
    floorPlan.railings.forEach((r) => {
      const horiz = r.side === 'N' || r.side === 'S';
      const x0 = horiz ? r.x0 : r.x0;
      const z0 = horiz ? r.z : r.z0;
      const x1 = horiz ? r.x1 : r.x0;
      const z1 = horiz ? r.z : r.z1;
      railY.forEach((y) => tube(x0, z0, x1, z1, y));
      const posts = Math.max(2, Math.round(Math.hypot(x1 - x0, z1 - z0) / 1.6));
      for (let i = 0; i <= posts; i++) {
        const t = i / posts;
        const p = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.035, 1.05, 8), postMaterial);
        p.position.set(x0 + (x1 - x0) * t, 1.05 / 2, z0 + (z1 - z0) * t);
        group.add(p);
      }
    });
  }

  // ── Muros cortados ─────────────────────────────────────────────────
  floorPlan.walls.forEach((seg) => {
    const h = Math.min(seg.height || CUT, CUT);
    const w = seg.axis === 'x' ? seg.length : seg.thickness;
    const d = seg.axis === 'x' ? seg.thickness : seg.length;
    const wall = box(w, h, d, mat.plaster);
    wall.position.set(
      seg.axis === 'x' ? seg.x + seg.length / 2 : seg.x,
      h / 2,
      seg.axis === 'x' ? seg.z : seg.z + seg.length / 2
    );
    group.add(wall);

    // Línea de corte blanca en la cara superior.
    const geo = new THREE.EdgesGeometry(wall.geometry);
    const line = new THREE.LineSegments(geo, new THREE.LineBasicMaterial({ color: PALETTE.cutLine }));
    line.position.copy(wall.position);
    line.rotation.copy(wall.rotation);
    group.add(line);
  });

  // ── Puertas y habitaciones ─────────────────────────────────────────
  floorPlan.rooms.forEach((room, roomIndex) => {
    const hingeSign = room.hinge === 'R' ? -1 : 1;
    const alongX = room.door.along === 'x';

    // Hoja de la puerta (cerrada; la fase 7 la abre con el sensor).
    const leafW = room.door.width * 0.95;
    const leafH = Math.min(room.door.height, CUT - 0.05);
    const leaf = box(alongX ? leafW : 0.05, leafH, alongX ? 0.05 : leafW, mat.wood);
    const hingeOffset = hingeSign * (leafW / 2);
    leaf.position.set(
      alongX ? room.door.x + hingeOffset : room.door.x,
      leafH / 2,
      alongX ? room.door.z : room.door.z + hingeOffset
    );
    leaf.name = 'door-' + room.code;
    leaf.userData = { room: room.code, slot: room.slot, hinge: room.hinge, alongX };

    // F178: brillo del marco y charco de luz al abrir. Materiales propios por
    // habitación (el del mármol/la madera es compartido).
    const glow = new THREE.Group();
    glow.name = 'door-glow-' + room.code;
    glow.visible = false;
    const glowWood = new THREE.MeshStandardMaterial({
      color: 0xffe3b0, emissive: 0xffb547, emissiveIntensity: 1.6,
      transparent: true, opacity: 0.95,
    });
    const jambH = Math.min(room.door.height, CUT - 0.05);
    const jambGeo = new THREE.BoxGeometry(0.05, jambH, 0.05);
    [-1, 1].forEach((side) => {
      const jamb = new THREE.Mesh(jambGeo, glowWood);
      const off = side * (room.door.width / 2);
      jamb.position.set(
        alongX ? room.door.x + off : room.door.x,
        jambH / 2,
        alongX ? room.door.z : room.door.z + off
      );
      glow.add(jamb);
    });
    const beam = new THREE.Mesh(
      new THREE.PlaneGeometry(room.door.width * 1.05, 1.3),
      new THREE.MeshBasicMaterial({ color: 0xffcf8a, transparent: true, opacity: 0.0, depthWrite: false })
    );
    beam.rotation.x = -Math.PI / 2;
    beam.position.set(
      room.door.x + room.door.nx * 0.7,
      0.045,
      room.door.z + room.door.nz * 0.7
    );
    if (!alongX) beam.rotation.z = Math.PI / 2;
    glow.add(beam);
    glow.userData.beam = beam;
    glow.userData.jambs = glowWood;
    group.add(glow);
    leaf.userData.glow = glow;
    group.add(leaf);

    // El volumen de la habitación, su luz y su monigote los construye
    // `room-lantern.js` (una sola fuente): aquí solo quedan muros, puerta y
    // rótulo, para no superponer dos cajas de vidrio sobre la misma sala.

    // El rótulo de la habitación lo crea `room-card.js` (tarjeta única).
  });

  // ── Pilares ────────────────────────────────────────────────────────
  floorPlan.pillars.forEach((p) => {
    // Los pilares viven en el borde del pasillo, no dentro del muro.
    const z = p.z === 0 ? dims.corridor / 2 : (p.z === dims.width ? dims.width - dims.corridor / 2 : p.z);
    const x = p.x === 0 ? dims.corridor / 2 : (p.x === dims.length ? dims.length - dims.corridor / 2 : p.x);
    const pillar = new THREE.Mesh(
      new THREE.CylinderGeometry(p.radius, p.radius, CUT, 18),
      mat.navy
    );
    pillar.position.set(x, CUT / 2, z);
    pillar.castShadow = true;
    group.add(pillar);
    const base = new THREE.Mesh(new THREE.CylinderGeometry(p.radius + 0.05, p.radius + 0.05, 0.06, 18), mat.marbleBeige);
    base.position.set(x, 0.03, z);
    group.add(base);
  });

  // ── Núcleo del ascensor ────────────────────────────────────────────
  const c = floorPlan.core;
  const coreBox = box(c.x1 - c.x0, CUT, c.z1 - c.z0, mat.marbleBlack);
  coreBox.name = 'elevator-core';
  coreBox.position.set((c.x0 + c.x1) / 2, CUT / 2, (c.z0 + c.z1) / 2);
  group.add(coreBox);

  floorPlan.coreDoors.forEach((door) => {
    const d = box(0.08, Math.min(door.height, CUT - 0.05), door.width, mat.steel);
    d.position.set(door.x + 0.05, Math.min(door.height, CUT - 0.05) / 2, door.z);
    d.name = 'elevator-door-' + door.id;
    d.userData = { elevator: true };
    group.add(d);
  });
  const coreTag = label('ASC', 'vv-label vv-label--core');
  coreTag.position.set((c.x0 + c.x1) / 2, CUT + 0.3, (c.z0 + c.z1) / 2);
  group.add(coreTag);

  // Placa de planta: orienta al operador y distingue visualmente cada piso.
  const floorTag = label('PLANTA ' + floorPlan.floor, 'vv-label vv-label--floor');
  floorTag.position.set((c.x0 + c.x1) / 2, CUT + 0.95, c.z0 - 0.9);
  floorTag.userData = { kind: 'floor-label', floor: floorPlan.floor };
  group.add(floorTag);

  // ── Bloque de servicio ─────────────────────────────────────────────
  const s = floorPlan.service;
  const serviceBox = box(s.x1 - s.x0, CUT, s.z1 - s.z0, mat.plaster);
  serviceBox.position.set((s.x0 + s.x1) / 2, CUT / 2, (s.z0 + s.z1) / 2);
  group.add(serviceBox);

  return group;
}

/** Construye las tres plantas apiladas (sin desplazamiento permanente). */
export function buildBuilding(floors, materials, activeFloor) {
  const root = new THREE.Group();
  root.name = 'building';
  floors.forEach((plan) => {
    const group = buildFloor(plan, materials, { showLabels: true });
    group.position.y = 0;
    group.visible = plan.floor === activeFloor;
    root.add(group);
  });
  return root;
}

/**
 * room-lantern.js — la habitación como «linterna» (F149 / RF-577).
 *
 * El dato principal es la **luz que sale bajo la puerta**:
 *   - encendida  → abanico ámbar en el suelo,
 *   - apagada    → vidrio frío,
 *   - sin confirmar → ámbar parpadeante con «?»,
 *   - sin datos  → sin abanico y trama gris.
 *
 * Encima del volumen hay un anillo de ocupación (pendiente / cuenta atrás /
 * ocupada / incierta), una chincheta de anomalía y una tarjeta de reserva.
 *
 * F149.2: el volumen lleva arista oscura y un relleno más opaco para que la
 * habitación se distinga del fondo y del yeso, y es seleccionable (abre ficha
 * y menú).
 */
import * as THREE from 'three';
import { CSS2DObject } from 'three/addons/renderers/CSS2DRenderer.js';

const COLORS = {
  on: 0xffb547,
  off: 0x9aa4b2,
  stale: 0x6b7280,
  ok: 0x2fa36b,
  verifying: 0x3b82f6,
  danger: 0xd64545,
  reserved: 0xeab308,
  shellOff: 0xa9bcd6,
  shellNoDevices: 0x8b93a1,
  shellStale: 0x93a0b0,
  shellOn: 0xffd9a0,
  shellUnconfirmed: 0xffe0b0,
  edge: 0x2c3b52,
  edgeWarm: 0x8a5a12,
  edgeMuted: 0x6f7784,
  edgeStale: 0x4d5665,
};

function label(text, className) {
  const el = document.createElement('div');
  el.className = className;
  el.textContent = text;
  return new CSS2DObject(el);
}

/**
 * @param {object} room geometría de la habitación (door + código)
 * @param {object} materials
 */
export function createRoomLantern(room, materials) {
  const group = new THREE.Group();
  group.name = 'room-' + room.code;

  const depth = room.depth || 4;
  const alongX = room.door.along === 'x';
  const lanternW = alongX ? room.door.width : depth;
  const lanternD = alongX ? depth : room.door.width;
  const cx = alongX ? room.door.x : room.door.x - room.door.nx * (depth / 2 + 0.05);
  const cz = alongX ? room.door.z - room.door.nz * (depth / 2 + 0.05) : room.door.z;

  const shellGeo = new THREE.BoxGeometry(lanternW, 1.14, lanternD);
  const shell = new THREE.Mesh(shellGeo, materials.glass.clone());
  shell.castShadow = false;
  shell.position.set(cx, 0.57, cz);
  // F149.2: el volumen es seleccionable; el clic abre ficha + menú.
  shell.name = 'room-shell-' + room.code;
  shell.userData.pick = { kind: 'room', code: room.code, slot: room.slot };
  group.add(shell);

  // Arista oscura del volumen: lo separa del fondo y de los muros de yeso.
  const outline = new THREE.LineSegments(
    new THREE.EdgesGeometry(shellGeo),
    new THREE.LineBasicMaterial({ color: COLORS.edge, transparent: true, opacity: 0.95 })
  );
  outline.position.copy(shell.position);
  group.add(outline);

  // Abanico de luz en el suelo, justo delante de la puerta.
  const fanWidth = room.door.width * 1.9;
  const fan = new THREE.Mesh(
    new THREE.PlaneGeometry(fanWidth, 1.5),
    new THREE.MeshBasicMaterial({ color: COLORS.on, transparent: true, opacity: 0, depthWrite: false })
  );
  fan.visible = false;
  fan.name = 'room-fan-' + room.code;
  fan.userData.pick = { kind: 'room', code: room.code, slot: room.slot };
  fan.rotation.x = -Math.PI / 2;
  fan.position.set(
    room.door.x + room.door.nx * 0.75,
    0.03,
    room.door.z + room.door.nz * 0.75
  );
  if (alongX) {
    fan.rotation.z = 0;
  } else {
    fan.rotation.z = Math.PI / 2;
  }
  group.add(fan);

  // Anillo de ocupación sobre el volumen.
  const ring = new THREE.Mesh(
    new THREE.RingGeometry(0.32, 0.42, 32, 1, 0, Math.PI * 2),
    new THREE.MeshBasicMaterial({ color: COLORS.ok, transparent: true, opacity: 0, side: THREE.DoubleSide })
  );
  ring.visible = false;
  ring.name = 'room-ring-' + room.code;
  ring.userData.pick = { kind: 'room', code: room.code, slot: room.slot };
  ring.rotation.x = -Math.PI / 2;
  ring.position.set(cx, 1.2, cz);
  group.add(ring);

  // Chincheta de anomalía.
  const pin = new THREE.Mesh(
    new THREE.ConeGeometry(0.12, 0.35, 12),
    new THREE.MeshStandardMaterial({ color: COLORS.danger, roughness: 0.5 })
  );
  pin.position.set(cx, 1.45, cz);
  pin.visible = false;
  group.add(pin);

  // Rótulo de estado bajo la puerta.
  const tag = label('', 'vv-room-tag');
  tag.position.set(room.door.x + room.door.nx * 1.2, 0.55, room.door.z + room.door.nz * 1.2);
  group.add(tag);

  let blinkAt = 0;
  let current = null;

  /**
   * @param {object} visual salida de VVRoomVisual.derive
   * @param {number} now
   */
  function update(visual, now) {
    current = visual;
    const light = visual.light || {};
    const stale = visual.flags ? visual.flags.stale : false;

    // Abanico + vidrio.
    if (visual.noDevices || (!light.installed && !visual.noDevices)) {
      fan.material.opacity = 0;
      shell.material.color.setHex(COLORS.shellNoDevices);
      shell.material.opacity = 0.55;
      outline.material.color.setHex(COLORS.edgeMuted);
      outline.material.opacity = 0.7;
    } else if (stale) {
      fan.material.opacity = 0;
      shell.material.color.setHex(COLORS.shellStale);
      shell.material.opacity = 0.6;
      outline.material.color.setHex(COLORS.edgeStale);
      outline.material.opacity = 0.85;
    } else if (light.unconfirmed) {
      // Parpadeo lento cuando no hay confirmación del dispositivo.
      const phase = Math.floor((now || Date.now()) / 500) % 2;
      fan.material.opacity = phase ? 0.28 : 0.06;
      fan.material.color.setHex(COLORS.on);
      shell.material.color.setHex(COLORS.shellUnconfirmed);
      shell.material.opacity = 0.72;
      outline.material.color.setHex(COLORS.edgeWarm);
      outline.material.opacity = 0.95;
    } else if (light.on) {
      fan.material.opacity = 0.5;
      fan.material.color.setHex(COLORS.on);
      shell.material.color.setHex(COLORS.shellOn);
      shell.material.opacity = 0.75;
      outline.material.color.setHex(COLORS.edgeWarm);
      outline.material.opacity = 0.95;
    } else {
      fan.material.opacity = 0;
      shell.material.color.setHex(COLORS.shellOff);
      shell.material.opacity = 0.66;
      outline.material.color.setHex(COLORS.edge);
      outline.material.opacity = 0.95;
    }
    fan.visible = fan.material.opacity > 0.01;

    // Anillo.
    const ringKind = visual.ring ? visual.ring.kind : 'none';
    const ringColor = ringKind === 'occupied' ? COLORS.ok
      : ringKind === 'countdown' ? COLORS.verifying
        : ringKind === 'uncertain' ? COLORS.danger
          : ringKind === 'pending' ? COLORS.reserved : COLORS.ok;
    ring.material.color.setHex(ringColor);
    ring.visible = ringKind !== 'none';
    if (ringKind === 'pending') {
      ring.material.opacity = 0.7;
      ring.rotation.z = -((now || Date.now()) / 800) % (Math.PI * 2);
    } else if (ringKind === 'countdown') {
      const p = visual.ring.progress || 0;
      ring.material.opacity = 0.85;
      ring.geometry.dispose();
      ring.geometry = new THREE.RingGeometry(0.32, 0.42, 48, 1, -Math.PI / 2, Math.max(0.001, (1 - p) * Math.PI * 2));
    } else {
      ring.material.opacity = ringKind === 'uncertain' ? 0.55 : 0.8;
    }

    // Chincheta y tarjeta.
    pin.visible = Boolean(visual.flags && visual.flags.anomaly);
    const badges = visual.badges || {};
    let text = '';
    if (visual.noDevices) {
      // El número de habitación ya se marca en gris discontinuo; no se añade
      // otro rótulo que se solape con él.
      text = '';
    } else if (visual.flags && visual.flags.stale) {
      text = 'sin datos';
    } else if (visual.countdown) {
      text = `${visual.countdown.secondsLeft}s`;
    } else if (visual.flags && visual.flags.reserved) {
      text = 'reserva';
    }
    tag.element.textContent = text;
    tag.element.classList.toggle('vv-room-tag--danger', Boolean(visual.flags && visual.flags.anomaly));
    tag.element.classList.toggle('vv-room-tag--muted', visual.noDevices || (visual.flags && visual.flags.stale));
    tag.element.classList.toggle('vv-room-tag--countdown', Boolean(visual.countdown));
    tag.visible = text !== '';
    if (badges && badges.door) {
      tag.element.dataset.door = badges.door;
    }
  }

  function dispose() {
    group.removeFromParent();
  }

  return { group, shell, outline, fan, ring, pin, tag, update, dispose };
}

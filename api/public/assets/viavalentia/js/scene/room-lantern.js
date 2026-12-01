/**
 * room-lantern.js — la habitación como «linterna» (F149 / RF-577 · F178).
 *
 * F178:
 *   - luz encendida → el prisma se ilumina por dentro (suelo + vidrio cálido) y
 *     la sala desprende un halo; sin `PointLight` por habitación;
 *   - presencia enganchada → **aristas rojas** gruesas (barras finas, porque
 *     WebGL ignora `linewidth`); incierta → intermitentes;
 *   - anomalía → baliza magenta girando (antes cono rojo; el rojo ahora es la
 *     presencia);
 *   - sin dispositivos → trama diagonal gris; hueco sin asignar → solo contorno
 *     discontinuo del suelo;
 *   - el rótulo pequeño de la puerta se mueve por encima del techo para no
 *     tapar lo que pasa debajo.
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
  presence: 0xe11d48,
  reserved: 0xeab308,
  anomaly: 0xd0008a,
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

let stripeTexture = null;

/**
 * Ventana en la que las aristas rojas se encienden tras un momento clave
 * (apertura de puerta o aparición de presencia). Pasado ese tiempo se apagan
 * aunque la sala siga ocupada: no deben quedar encendidas todo el rato.
 */
const PRESENCE_EDGE_FLASH_MS = 3500;
const PRESENCE_EDGE_FADE_MS = 900;
/** F195: ritmo del parpadeo mientras se comprueba la presencia. */
const PRESENCE_BLINK_MS = 420;

/** Trama diagonal compartida para los huecos sin dispositivos. */
function stripes() {
  if (stripeTexture) return stripeTexture;
  const size = 64;
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = 'rgba(196,196,196,0.5)';
  ctx.fillRect(0, 0, size, size);
  ctx.strokeStyle = 'rgba(120,120,120,0.55)';
  ctx.lineWidth = 5;
  for (let i = -size; i < size * 2; i += 16) {
    ctx.beginPath();
    ctx.moveTo(i, size);
    ctx.lineTo(i + size, 0);
    ctx.stroke();
  }
  stripeTexture = new THREE.CanvasTexture(canvas);
  stripeTexture.wrapS = THREE.RepeatWrapping;
  stripeTexture.wrapT = THREE.RepeatWrapping;
  stripeTexture.repeat.set(5, 2);
  return stripeTexture;
}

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
  shell.name = 'room-shell-' + room.code;
  shell.userData.pick = { kind: 'room', code: room.code, slot: room.slot };
  group.add(shell);

  // Arista oscura del volumen.
  const outline = new THREE.LineSegments(
    new THREE.EdgesGeometry(shellGeo),
    new THREE.LineBasicMaterial({ color: COLORS.edge, transparent: true, opacity: 0.95 })
  );
  outline.position.copy(shell.position);
  group.add(outline);

  // ── Aristas rojas de presencia (barras finas) ──────────────────────
  const presenceEdges = new THREE.Group();
  presenceEdges.name = 'room-presence-' + room.code;
  const edgeMat = new THREE.MeshBasicMaterial({
    color: COLORS.presence, transparent: true, opacity: 0, depthWrite: false,
  });
  const barT = 0.035;
  const hw = lanternW / 2;
  const hd = lanternD / 2;
  const h = 1.14;
  // 4 verticales + 4 superiores.
  const bars = [
    [-hw, -hd, 0, h, barT, barT], [hw, -hd, 0, h, barT, barT],
    [-hw, hd, 0, h, barT, barT], [hw, hd, 0, h, barT, barT],
    [0, -hd, h, barT, hw * 2, barT], [0, hd, h, barT, hw * 2, barT],
    [-hw, 0, h, barT, barT, hd * 2], [hw, 0, h, barT, barT, hd * 2],
  ];
  bars.forEach(([x, z, y, sx, sy, sz]) => {
    const bar = new THREE.Mesh(new THREE.BoxGeometry(sx, sy, sz), edgeMat);
    bar.position.set(x, y, z);
    presenceEdges.add(bar);
  });
  presenceEdges.position.copy(shell.position);
  presenceEdges.visible = false;
  group.add(presenceEdges);

  // ── Interior iluminado (solo cuando la luz está encendida) ────────
  const interior = new THREE.Mesh(
    new THREE.PlaneGeometry(lanternW * 0.86, lanternD * 0.86),
    new THREE.MeshBasicMaterial({
      color: 0xffdca6, transparent: true, opacity: 0, depthWrite: false,
    })
  );
  interior.rotation.x = -Math.PI / 2;
  interior.position.set(cx, 0.07, cz);
  group.add(interior);

  // ── Charco de luz delante de la puerta ────────────────────────────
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
  if (!alongX) fan.rotation.z = Math.PI / 2;
  group.add(fan);

  // ── Anillo de cuenta atrás / acceso pendiente ─────────────────────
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

  // ── Baliza de anomalía (magenta) ──────────────────────────────────
  const beacon = new THREE.Group();
  beacon.name = 'room-beacon-' + room.code;
  const mast = new THREE.Mesh(
    new THREE.CylinderGeometry(0.02, 0.02, 0.42, 8),
    new THREE.MeshStandardMaterial({ color: 0x333333, roughness: 0.6 })
  );
  mast.position.y = 0.21;
  beacon.add(mast);
  const lamp = new THREE.Mesh(
    new THREE.SphereGeometry(0.09, 12, 10),
    new THREE.MeshStandardMaterial({
      color: COLORS.anomaly, emissive: COLORS.anomaly, emissiveIntensity: 1.8, roughness: 0.35,
    })
  );
  lamp.position.y = 0.46;
  beacon.add(lamp);
  const beamCone = new THREE.Mesh(
    new THREE.ConeGeometry(0.32, 0.7, 16, 1, true),
    new THREE.MeshBasicMaterial({
      color: COLORS.anomaly, transparent: true, opacity: 0.16, side: THREE.DoubleSide, depthWrite: false,
    })
  );
  beamCone.position.y = 0.75;
  beamCone.rotation.x = Math.PI;
  beacon.add(beamCone);
  beacon.position.set(cx, 1.14, cz);
  beacon.visible = false;
  group.add(beacon);

  // Rótulo compacto (cuenta atrás / aviso), por encima del techo.
  const tag = label('', 'vv-room-tag');
  tag.position.set(cx, 1.55, cz);
  group.add(tag);

  let current = null;
  // Ventana de aristas rojas: solo en momentos clave (apertura o presencia nueva).
  let lastDoorOpen = false;
  let lastPresenceKind = null;
  let edgesUntil = 0;

  function flashEdges(now) {
    edgesUntil = Math.max(edgesUntil, now + PRESENCE_EDGE_FLASH_MS);
  }

  function setPresenceEdges(kind, now, until) {
    // F195: parpadeo solo en los momentos clave (entrada y salida), acotado en
    // el tiempo. Una ocupación ya resuelta (LATCHED) no parpadea: su aviso es
    // el destello corto que dispara la transición.
    const verifying = kind === 'VERIFYING_ENTRY' || kind === 'VERIFYING_EXIT';
    if (verifying) {
      if (until && now >= until) {
        presenceEdges.visible = false;
        edgeMat.opacity = 0;
        return;
      }
      presenceEdges.visible = true;
      const on = Math.floor(now / PRESENCE_BLINK_MS) % 2 === 0;
      edgeMat.opacity = on ? 0.95 : 0.12;
      return;
    }
    if (now >= edgesUntil) {
      presenceEdges.visible = false;
      edgeMat.opacity = 0;
      return;
    }
    presenceEdges.visible = true;
    const left = edgesUntil - now;
    const fade = Math.min(1, left / PRESENCE_EDGE_FADE_MS);
    edgeMat.opacity = (0.62 + 0.3 * (0.5 + 0.5 * Math.sin(now / 620))) * fade;
  }

  /**
   * @param {object} visual salida de VVRoomVisual.derive
   * @param {number} now
   */
  function update(visual, now) {
    current = visual;
    const light = visual.light || {};
    const stale = visual.flags ? visual.flags.stale : false;
    const unassigned = visual.slotType === 'UNASSIGNED';

    // Trama de «sin dispositivos».
    if (visual.noDevices && !unassigned) {
      if (shell.material.map !== stripes()) {
        shell.material.map = stripes();
        shell.material.needsUpdate = true;
      }
    } else if (shell.material.map) {
      shell.material.map = null;
      shell.material.needsUpdate = true;
    }

    if (unassigned) {
      // Hueco libre: solo el contorno del suelo, discontinuo y tenue.
      fan.material.opacity = 0;
      interior.material.opacity = 0;
      shell.material.opacity = 0;
      shell.material.emissiveIntensity = 0;
      outline.material.color.setHex(COLORS.edgeMuted);
      outline.material.opacity = 0.35;
    } else if (visual.noDevices) {
      fan.material.opacity = 0;
      interior.material.opacity = 0;
      shell.material.color.setHex(COLORS.shellNoDevices);
      shell.material.opacity = 0.55;
      shell.material.emissiveIntensity = 0;
      outline.material.color.setHex(COLORS.edgeMuted);
      outline.material.opacity = 0.7;
    } else if (stale) {
      fan.material.opacity = 0;
      interior.material.opacity = 0;
      shell.material.color.setHex(COLORS.shellStale);
      shell.material.opacity = 0.6;
      shell.material.emissiveIntensity = 0;
      outline.material.color.setHex(COLORS.edgeStale);
      outline.material.opacity = 0.85;
    } else if (light.unconfirmed) {
      // Parpadeo lento: orden enviada sin confirmación del dispositivo.
      const phase = Math.floor((now || Date.now()) / 500) % 2;
      fan.material.opacity = phase ? 0.3 : 0.08;
      fan.material.color.setHex(COLORS.on);
      interior.material.opacity = phase ? 0.3 : 0.1;
      shell.material.color.setHex(COLORS.shellUnconfirmed);
      shell.material.opacity = 0.74;
      shell.material.emissive.setHex(COLORS.on);
      shell.material.emissiveIntensity = phase ? 0.35 : 0.12;
      outline.material.color.setHex(COLORS.edgeWarm);
      outline.material.opacity = 0.95;
    } else if (light.on) {
      fan.material.opacity = 0.5;
      fan.material.color.setHex(COLORS.on);
      interior.material.opacity = 0.62;
      shell.material.color.setHex(COLORS.shellOn);
      shell.material.opacity = 0.8;
      shell.material.emissive.setHex(COLORS.on);
      shell.material.emissiveIntensity = 0.5;
      outline.material.color.setHex(COLORS.edgeWarm);
      outline.material.opacity = 0.95;
    } else {
      fan.material.opacity = 0;
      interior.material.opacity = 0;
      shell.material.color.setHex(COLORS.shellOff);
      shell.material.opacity = 0.66;
      shell.material.emissiveIntensity = 0;
      outline.material.color.setHex(COLORS.edge);
      outline.material.opacity = 0.95;
    }
    fan.visible = fan.material.opacity > 0.01;
    interior.visible = interior.material.opacity > 0.01;

    // Aristas de presencia: solo en los momentos clave (F195).
    const nowMs = now || Date.now();
    const presenceKind = visual.presence ? visual.presence.kind : 'NONE';
    const presenceUntil = visual.presence ? visual.presence.until : null;
    const verifying = presenceKind === 'VERIFYING_ENTRY' || presenceKind === 'VERIFYING_EXIT';
    const doorOpenNow = Boolean(visual.door && visual.door.open);
    if (doorOpenNow && !lastDoorOpen) {
      flashEdges(nowMs);
    }
    lastDoorOpen = doorOpenNow;
    // Primera pintura: sin destello (evita un fogonazo al cargar el plano).
    if (lastPresenceKind !== null) {
      // Empieza la comprobación (entrada o salida).
      if (verifying && lastPresenceKind === 'NONE') flashEdges(nowMs);
      // Se resuelve que sigue habiendo alguien: ráfaga corta y se apaga.
      if (presenceKind === 'LATCHED' && lastPresenceKind !== 'LATCHED') flashEdges(nowMs);
    }
    lastPresenceKind = presenceKind;
    setPresenceEdges(presenceKind, nowMs, presenceUntil);

    // Anillo (solo acceso pendiente y cuentas atrás).
    const ringKind = visual.ring ? visual.ring.kind : 'none';
    const ringColor = ringKind === 'countdown' ? COLORS.verifying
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
    }

    // Baliza de anomalía.
    const hasAnomaly = Boolean(visual.flags && visual.flags.anomaly);
    beacon.visible = hasAnomaly;
    if (hasAnomaly) {
      beamCone.rotation.y = ((now || Date.now()) / 900) % (Math.PI * 2);
      lamp.material.emissiveIntensity = 1.2 + Math.sin(now / 260) * 0.7;
    }

    // Rótulo compacto.
    let text = '';
    if (visual.countdown) {
      text = `${visual.countdown.secondsLeft}s`;
    } else if (visual.flags && visual.flags.reserved && !visual.noDevices && !unassigned) {
      text = 'reserva';
    }
    tag.element.textContent = text;
    tag.element.classList.toggle('vv-room-tag--danger', Boolean(visual.flags && visual.flags.anomaly));
    tag.element.classList.toggle('vv-room-tag--muted', visual.noDevices || unassigned || (visual.flags && visual.flags.stale));
    tag.element.classList.toggle('vv-room-tag--countdown', Boolean(visual.countdown));
    tag.visible = text !== '';
  }

  function dispose() {
    group.removeFromParent();
  }

  return {
    group, shell, outline, fan, ring, beacon, tag,
    presenceEdges, interior,
    update, dispose,
    current: () => current,
  };
}

/**
 * qr-token.js — tarjeta QR flotante (F178).
 *
 * Cuando la habitación tiene un QR emitido y sin usar (`qr.status =
 * SCANNABLE`), delante de la puerta gira una tarjeta con el dibujo del código.
 * Al primer escaneo desaparece y da paso al monigote en el lector.
 */
import * as THREE from 'three';

function qrTexture(seed) {
  const size = 21;
  const canvas = document.createElement('canvas');
  canvas.width = 168;
  canvas.height = 168;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, 168, 168);
  ctx.fillStyle = '#111827';
  let h = 0;
  const text = String(seed || 'vv');
  for (let i = 0; i < text.length; i++) h = (h * 31 + text.charCodeAt(i)) >>> 0;
  const cell = 168 / size;
  for (let y = 0; y < size; y++) {
    for (let x = 0; x < size; x++) {
      h = (h * 1664525 + 1013904223) >>> 0;
      if ((h >>> 16) & 1) ctx.fillRect(x * cell, y * cell, cell, cell);
    }
  }
  // Marcas de esquina.
  const marker = (mx, my) => {
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(mx, my, 5 * cell, 5 * cell);
    ctx.fillStyle = '#111827';
    ctx.fillRect(mx, my, 5 * cell, cell);
    ctx.fillRect(mx, my + 4 * cell, 5 * cell, cell);
    ctx.fillRect(mx, my, cell, 5 * cell);
    ctx.fillRect(mx + 4 * cell, my, cell, 5 * cell);
    ctx.fillRect(mx + 2 * cell, my + 2 * cell, cell, cell);
  };
  marker(0, 0);
  marker(168 - 5 * cell, 0);
  marker(0, 168 - 5 * cell);
  const tex = new THREE.CanvasTexture(canvas);
  tex.anisotropy = 4;
  return tex;
}

export function createQrToken(room) {
  const group = new THREE.Group();
  group.name = 'qrtoken-' + room.code;
  group.visible = false;

  const card = new THREE.Mesh(
    new THREE.PlaneGeometry(0.34, 0.34),
    new THREE.MeshBasicMaterial({
      map: qrTexture(room.code),
      transparent: true,
      side: THREE.DoubleSide,
      depthWrite: false,
    })
  );
  card.position.y = 1.28;
  group.add(card);
  const frame = new THREE.Mesh(
    new THREE.PlaneGeometry(0.4, 0.4),
    new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.35, side: THREE.DoubleSide })
  );
  frame.position.y = 1.28;
  frame.position.z = -0.005;
  group.add(frame);

  group.position.set(
    room.door.x + room.door.nx * 0.85,
    0,
    room.door.z + room.door.nz * 0.85
  );

  let visible = false;
  let appearedAt = 0;

  function update(visual, now) {
    const show = Boolean(visual.qrToken) && !visual.noDevices && !visual.unassigned;
    if (show && !visible) appearedAt = now || Date.now();
    group.visible = show;
    visible = show;
    if (!show) return;
    const t = now || Date.now();
    group.rotation.y = t / 900;
    card.position.y = 1.28 + Math.sin(t / 620) * 0.05;
    const age = t - appearedAt;
    const pop = age < 420 ? 0.4 + (age / 420) * 0.6 : 1;
    group.scale.setScalar(pop);
  }

  return { group, update, isVisible: () => visible };
}

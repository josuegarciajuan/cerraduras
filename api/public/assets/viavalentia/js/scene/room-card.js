/**
 * room-card.js — tarjeta DOM única sobre cada habitación (F178).
 *
 * Antes había tres `CSS2DObject` distintos (número, reloj de arena, salud) y,
 * al proyectarse por separado, se solapaban entre sí y tapaban la habitación.
 * Ahora hay **una sola** tarjeta anclada sobre el techo con todo el contenido en
 * flujo vertical: insignias (reloj, salud), número y avisos.
 */
import * as THREE from 'three';
import { CSS2DObject } from 'three/addons/renderers/CSS2DRenderer.js';

export function createRoomCard(room, options) {
  const opts = options || {};
  const depth = room.depth || 4;
  const alongX = room.door.along === 'x';
  const cx = alongX ? room.door.x : room.door.x - room.door.nx * (depth / 2 + 0.05);
  const cz = alongX ? room.door.z - room.door.nz * (depth / 2 + 0.05) : room.door.z;

  const root = document.createElement('div');
  root.className = 'vv-room-card';

  // Orden vertical: avisos (arriba) → insignias → número (abajo, con su guía).
  const toasts = document.createElement('div');
  toasts.className = 'vv-room-toasts';
  root.appendChild(toasts);

  const badges = document.createElement('div');
  badges.className = 'vv-room-card__badges';
  root.appendChild(badges);

  const label = document.createElement('button');
  label.type = 'button';
  label.className = 'vv-label vv-label--room vv-label--interactive';
  label.innerHTML = '<span class="vv-label__code"></span><span class="vv-label__stem" aria-hidden="true"></span>';
  label.querySelector('.vv-label__code').textContent = room.code;
  label.dataset.vvRoom = room.code;
  if (room.floor !== undefined) label.dataset.vvFloor = String(room.floor);
  label.setAttribute('aria-label', 'Abrir la habitación ' + room.code);
  label.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter' || ev.key === ' ') {
      ev.preventDefault();
      label.click();
    }
  });
  root.appendChild(label);

  const object = new CSS2DObject(root);
  object.position.set(cx, 2.55, cz);
  object.center.set(0.5, 0.5);
  object.userData = { room: room.code, kind: 'room-label' };

  /** Añade una insignia (reloj de arena, salud) a la fila superior. */
  function addBadge(el) {
    if (el && el.parentNode !== badges) badges.appendChild(el);
    return el;
  }

  return { object, root, badges, labelEl: label, toastsEl: toasts, addBadge };
}

/** Offset del techo de la habitación (para utilidades de escena). */
export function roomCenter(room) {
  const depth = room.depth || 4;
  const alongX = room.door.along === 'x';
  return new THREE.Vector3(
    alongX ? room.door.x : room.door.x - room.door.nx * (depth / 2 + 0.05),
    0,
    alongX ? room.door.z - room.door.nz * (depth / 2 + 0.05) : room.door.z
  );
}

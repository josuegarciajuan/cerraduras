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

/**
 * F196 — triángulo de aviso amarillo con «!» negro.
 * `currentColor` pinta el triángulo: el color lo fija la hoja de estilos.
 */
const ANOMALY_ICON = [
  '<svg class="vv-anomaly-badge__svg" viewBox="0 0 22 20" width="18" height="16"',
  ' aria-hidden="true" focusable="false">',
  '<path d="M11 1.4 21 18.6H1z" fill="currentColor" stroke="#1b1b1b"',
  ' stroke-width="1.8" stroke-linejoin="round"/>',
  '<rect x="9.95" y="6.6" width="2.1" height="6.1" rx="1.05" fill="#111"/>',
  '<circle cx="11" cy="15.5" r="1.25" fill="#111"/>',
  '</svg>',
].join('');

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

  // F196: aviso de anomalía = triángulo amarillo con «!» negro, justo encima
  // del rótulo con el nombre de la habitación.
  const anomaly = document.createElement('div');
  anomaly.className = 'vv-anomaly-badge';
  anomaly.setAttribute('role', 'img');
  anomaly.setAttribute('aria-label', 'Anomalía abierta');
  anomaly.innerHTML = ANOMALY_ICON;
  root.appendChild(anomaly);

  const label = document.createElement('button');
  label.type = 'button';
  label.className = 'vv-label vv-label--room vv-label--interactive';
  label.innerHTML = '<span class="vv-label__code"></span><span class="vv-label__stem" aria-hidden="true"></span>';
  label.querySelector('.vv-label__code').textContent = room.code;
  label.dataset.vvRoom = room.code;
  if (room.floor !== undefined) label.dataset.vvFloor = String(room.floor);
  label.setAttribute('aria-label', room.code + ' · abrir habitación');
  label.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter' || ev.key === ' ') {
      ev.preventDefault();
      label.click();
    }
  });
  root.appendChild(label);

  const object = new CSS2DObject(root);
  object.position.set(cx, 2.95, cz);
  object.center.set(0.5, 0.5);
  object.userData = { room: room.code, kind: 'room-label' };

  /** Añade una insignia (reloj de arena, salud) a la fila superior. */
  function addBadge(el) {
    if (el && el.parentNode !== badges) badges.appendChild(el);
    return el;
  }

  /**
   * F196: enciende o apaga el triángulo de anomalía. `detail` es el texto
   * accesible (tipos y número de anomalías abiertas).
   */
  function setAnomaly(visible, detail) {
    const on = Boolean(visible);
    anomaly.classList.toggle('vv-anomaly-badge--on', on);
    anomaly.setAttribute('aria-hidden', on ? 'false' : 'true');
    anomaly.setAttribute('aria-label', detail || 'Anomalía abierta');
    return anomaly;
  }

  return { object, root, badges, anomalyEl: anomaly, labelEl: label, toastsEl: toasts, addBadge, setAnomaly };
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

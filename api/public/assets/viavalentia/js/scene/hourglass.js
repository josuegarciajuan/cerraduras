/**
 * hourglass.js — reloj de arena de la estancia (F178).
 *
 * Sobre el techo de la habitación ocupada:
 *   - arena que cae según el tiempo restante de la estancia;
 *   - etiqueta con el tiempo restante (solo si la entrada fue por QR, es decir,
 *     alquiler);
 *   - en OVERSTAY se pone naranja, late y gira como si se le diera la vuelta.
 */
import * as THREE from 'three';

const FRAME = 0x8a5a12;
const SAND = 0xe8b04b;
const GLASS = 0xcfe3f2;

export function formatRemaining(ms) {
  if (ms === null || ms === undefined || !isFinite(ms)) return '';
  const total = Math.max(0, Math.round(Math.abs(ms) / 1000));
  const h = Math.floor(total / 3600);
  const m = Math.floor((total % 3600) / 60);
  const s = total % 60;
  if (h > 0) return `${h} h ${String(m).padStart(2, '0')} min`;
  if (m > 0) return `${m} min ${String(s).padStart(2, '0')} s`;
  return `${s} s`;
}

export function createHourglass(room) {
  const group = new THREE.Group();
  group.name = 'hourglass-' + room.code;
  group.visible = false;

  const depth = room.depth || 4;
  const alongX = room.door.along === 'x';
  const cx = alongX ? room.door.x : room.door.x - room.door.nx * (depth / 2 + 0.05);
  const cz = alongX ? room.door.z - room.door.nz * (depth / 2 + 0.05) : room.door.z;

  const glassMat = new THREE.MeshStandardMaterial({
    color: GLASS, transparent: true, opacity: 0.28, roughness: 0.15, metalness: 0.1,
  });
  const sandMat = new THREE.MeshStandardMaterial({ color: SAND, roughness: 0.9 });
  const frameMat = new THREE.MeshStandardMaterial({ color: FRAME, roughness: 0.5, metalness: 0.3 });

  const top = new THREE.Mesh(new THREE.ConeGeometry(0.1, 0.2, 14, 1, true), glassMat);
  top.position.y = 0.11;
  group.add(top);
  const bottom = new THREE.Mesh(new THREE.ConeGeometry(0.1, 0.2, 14, 1, true), glassMat);
  bottom.position.y = -0.11;
  bottom.rotation.z = Math.PI;
  group.add(bottom);

  const sandTop = new THREE.Mesh(new THREE.CylinderGeometry(0.075, 0.02, 0.18, 12), sandMat);
  sandTop.position.y = 0.1;
  group.add(sandTop);
  const sandBottom = new THREE.Mesh(new THREE.ConeGeometry(0.085, 0.16, 14), sandMat);
  sandBottom.position.y = -0.1;
  sandBottom.rotation.z = Math.PI;
  group.add(sandBottom);

  [-0.22, 0.22].forEach((y) => {
    const ring = new THREE.Mesh(new THREE.TorusGeometry(0.095, 0.012, 6, 18), frameMat);
    ring.rotation.x = Math.PI / 2;
    ring.position.y = y;
    group.add(ring);
  });

  group.position.set(cx, 1.42, cz);

  const label = document.createElement('div');
  label.className = 'vv-hourglass-label';
  label.dataset.vvHourglass = room.code;

  let visible = false;

  function update(visual, now) {
    const stay = visual.stay;
    const show = Boolean(stay && stay.endsAt && !visual.noDevices && !visual.unassigned);
    group.visible = show;
    if (!show) return;

    const total = stay.remainingMs === null ? 0 : stay.remainingMs;
    const over = stay.overstay;
    const fraction = over ? 0 : Math.min(1, Math.max(0, total / (4 * 3600 * 1000)));

    // La arena de arriba se vacía; la de abajo crece.
    sandTop.scale.y = Math.max(0.02, fraction);
    sandTop.position.y = 0.19 - 0.09 * fraction;
    sandBottom.scale.y = Math.max(0.02, 1 - fraction);

    const color = over ? 0xf97316 : SAND;
    sandMat.color.setHex(color);
    frameMat.color.setHex(over ? 0xf97316 : FRAME);

    if (over) {
      const pulse = 0.5 + 0.5 * Math.sin((now || Date.now()) / 320);
      group.scale.setScalar(1 + pulse * 0.12);
      label.classList.add('vv-hourglass-label--over');
      group.rotation.y = Math.floor((now || Date.now()) / 4000) % 2 ? Math.PI : 0;
      label.textContent = '+' + formatRemaining(total);
    } else {
      group.scale.setScalar(1);
      label.classList.remove('vv-hourglass-label--over');
      group.rotation.y = 0;
      label.textContent = stay.showLabel ? formatRemaining(total) : '';
    }
    label.classList.toggle('vv-hourglass-label--quiet', !stay.showLabel && !over);
    visible = true;
  }

  return {
    group,
    update,
    labelEl: label,
    isVisible: () => visible,
  };
}

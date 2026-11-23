/**
 * picking.js — selección con el ratón sobre la maqueta (F149 / RF-578).
 *
 * Raycast sobre puertas, linternas y domos de cámara. Devuelve qué se ha
 * pulsado y permite resaltar el elemento bajo el cursor.
 */
import * as THREE from 'three';

export function createPicking(camera, domElement, scene, options) {
  const opts = options || {};
  const raycaster = new THREE.Raycaster();
  const pointer = new THREE.Vector2();
  const onClick = opts.onClick || (() => {});
  const onHover = opts.onHover || (() => {});
  let enabled = true;
  let hovering = null;

  function toPointer(event) {
    const rect = domElement.getBoundingClientRect();
    pointer.x = ((event.clientX - rect.left) / rect.width) * 2 - 1;
    pointer.y = -((event.clientY - rect.top) / rect.height) * 2 + 1;
  }

  /** Un objeto es visible si él y todos sus ancestros lo son. */
  function isVisible(obj) {
    let node = obj;
    while (node) {
      if (node.visible === false) return false;
      node = node.parent;
    }
    return true;
  }

  function candidates() {
    const list = [];
    scene.traverse((obj) => {
      if (!obj.isMesh || !isVisible(obj)) return;
      const name = obj.name || '';
      if (name.startsWith('door-') || name.startsWith('room-') || name.startsWith('camera-')
        || name.startsWith('lantern-') || name.startsWith('person-')
        || name === 'elevator-core' || name.startsWith('elevator-door-')) {
        list.push(obj);
      }
    });
    return list;
  }

  function pick(event) {
    toPointer(event);
    raycaster.setFromCamera(pointer, camera);
    const hits = raycaster.intersectObjects(candidates(), false);
    if (hits.length === 0) return null;
    const obj = hits[0].object;
    let node = obj;
    while (node && !node.name) node = node.parent;
    const name = (node && node.name) || obj.name || '';
    if (name === 'elevator-core' || name.startsWith('elevator-door-')) {
      return { kind: 'elevator', object: obj };
    }
    if (name.startsWith('camera-')) {
      return { kind: 'camera', slot: name.replace('camera-', ''), object: node };
    }
    if (name.startsWith('room-')) {
      return { kind: 'room', code: name.replace('room-', ''), object: node };
    }
    if (name.startsWith('door-') || name.startsWith('lantern-') || name.startsWith('person-')) {
      return { kind: 'room', code: name.replace(/^(door|lantern|person)-/, ''), object: obj };
    }
    return null;
  }

  // Eventos de puntero (ratón y táctil).
  let downAt = null;
  let downPoint = null;

  function onPointerDown(event) {
    if (!enabled) return;
    downAt = Date.now();
    downPoint = { x: event.clientX, y: event.clientY };
  }

  function onPointerUp(event) {
    if (!enabled || downAt === null) return;
    const moved = Math.hypot(event.clientX - downPoint.x, event.clientY - downPoint.y);
    const elapsed = Date.now() - downAt;
    downAt = null;
    if (moved > 6 || elapsed > 700) return; // arrastre/orbitación, no clic
    const hit = pick(event);
    if (hit) onClick(hit, event);
  }

  function onPointerMove(event) {
    if (!enabled) return;
    const hit = pick(event);
    const key = hit ? hit.kind + ':' + (hit.code || hit.slot) : null;
    const prevKey = hovering ? hovering.kind + ':' + (hovering.code || hovering.slot) : null;
    if (key !== prevKey) {
      hovering = hit;
      domElement.style.cursor = hit ? 'pointer' : 'grab';
      onHover(hit, event);
    }
  }

  domElement.addEventListener('pointerdown', onPointerDown);
  domElement.addEventListener('pointerup', onPointerUp);
  domElement.addEventListener('pointermove', onPointerMove);

  return {
    pick,
    setEnabled(value) { enabled = value; },
    dispose() {
      domElement.removeEventListener('pointerdown', onPointerDown);
      domElement.removeEventListener('pointerup', onPointerUp);
      domElement.removeEventListener('pointermove', onPointerMove);
    },
  };
}

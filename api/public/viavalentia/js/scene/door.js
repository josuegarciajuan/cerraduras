/**
 * door.js — hoja de la puerta con bisagra y pestillo (F149 / RF-577).
 *
 * La puerta solo gira con el **sensor físico** (regla F56): nunca con el QR.
 * El giro se anima suavemente entre dos posiciones.
 */
import * as THREE from 'three';

export function createDoorController(leaf, options) {
  const opts = options || {};
  const hingeSign = leaf.userData.hinge === 'R' ? -1 : 1;
  const alongX = leaf.userData.alongX !== false;
  const base = leaf.position.clone();
  const width = opts.width || 0.8;
  let current = 0;
  let target = 0;
  let animating = false;

  function setOpen(open) {
    target = open ? (opts.openAngleDeg || 80) : 0;
    if (!animating) {
      animating = true;
      animate();
    }
  }

  function animate() {
    const delta = target - current;
    if (Math.abs(delta) < 0.5) {
      current = target;
      animating = false;
      apply();
      return;
    }
    current += delta * 0.25;
    apply();
    requestAnimationFrame(animate);
  }

  function apply() {
    const rad = current * Math.PI / 180;
    // La hoja gira sobre la bisagra: desplazamos el centro en el arco.
    const offset = width / 2;
    const cos = Math.cos(rad);
    const sin = Math.sin(rad);
    if (alongX) {
      leaf.position.set(base.x - hingeSign * offset * (1 - cos), leaf.position.y, base.z + hingeSign * offset * sin);
      leaf.rotation.y = -hingeSign * rad;
    } else {
      leaf.position.set(base.x + hingeSign * offset * sin, leaf.position.y, base.z - hingeSign * offset * (1 - cos));
      leaf.rotation.y = -Math.PI / 2 - hingeSign * rad;
    }
  }

  apply();

  return {
    setOpen,
    isAnimating: () => animating,
    angle: () => current,
  };
}

/** Pestillo verde en el marco cuando se concede el acceso. */
export function createLatch(width) {
  const mesh = new THREE.Mesh(
    new THREE.BoxGeometry(0.12, 0.06, 0.06),
    new THREE.MeshBasicMaterial({ color: 0x2fa36b })
  );
  mesh.visible = false;
  mesh.position.set(width / 2 * 0.8, 1.15, 0);
  return mesh;
}

/**
 * monigote.js — figura del huésped en el plano (F149 / F178).
 *
 * F178 sustituye el peón gris con cara emoji por una **figura femenina de
 * caricatura** (melena, busto marcado, falda acampanada, piernas) construida
 * con geometría low-poly. Tres situaciones:
 *
 *   - `AT_DOOR`: al leer un QR o una ficha con la habitación libre aparece
 *     delante del lector con un «pop» de escala y un balanceo de espera.
 *   - `INSIDE`: con la habitación ocupada camina hacia el centro y respira.
 *   - `NONE`:   no se dibuja.
 *
 * `set(pos, face, opacity)` se conserva por compatibilidad con el modelo
 * antiguo; la escena usa `setFigure(visual.figure)`.
 */
import * as THREE from 'three';

const SKIN = 0xd79a72;
const HAIR = 0x1e1510;
const BLOUSE = 0x3a2b4d;
const SKIRT = 0x8f1339;
const SHOES = 0x120e15;
const BUST = 0x4a375f;

/** Tamaño de la figura: se ve desde la vista general de la planta. */
const FIGURE_SCALE = 1.55;

const OFFSETS = {
  OUTSIDE: 2.4,
  NEAR_QR: 1.4,
  AT_QR: 0.75,
  WAITING: 0.45,
  CROSSING: 0.15,
  EXITING: 0.45,
  INSIDE: -1.1,
};

function mat(color, extra) {
  return new THREE.MeshStandardMaterial(Object.assign({ color, roughness: 0.62, metalness: 0.0 }, extra || {}));
}

export function createMonigote(room) {
  const group = new THREE.Group();
  group.name = 'person-' + room.code;
  group.userData.pick = null;

  const skinMat = mat(SKIN, { roughness: 0.55 });
  const skirtMat = mat(SKIRT, { roughness: 0.45, emissive: 0x3d0718, emissiveIntensity: 0.45 });
  const blouseMat = mat(BLOUSE, { emissive: 0x1c1327, emissiveIntensity: 0.5 });
  const hairMat = mat(HAIR, { roughness: 0.85 });
  const shoeMat = mat(SHOES, { roughness: 0.35 });

  // ── Piernas ────────────────────────────────────────────────────────
  const legGeo = new THREE.CylinderGeometry(0.045, 0.038, 0.42, 8);
  [-0.075, 0.075].forEach((x) => {
    const leg = new THREE.Mesh(legGeo, skinMat);
    leg.position.set(x, 0.21, 0);
    group.add(leg);
    const shoe = new THREE.Mesh(new THREE.BoxGeometry(0.09, 0.05, 0.16), shoeMat);
    shoe.position.set(x, 0.025, 0.03);
    group.add(shoe);
  });

  // ── Falda acampanada ───────────────────────────────────────────────
  const skirt = new THREE.Mesh(new THREE.CylinderGeometry(0.16, 0.31, 0.44, 14), skirtMat);
  skirt.position.y = 0.58;
  group.add(skirt);

  // ── Torso y busto ──────────────────────────────────────────────────
  const torso = new THREE.Mesh(new THREE.CylinderGeometry(0.145, 0.17, 0.44, 12), blouseMat);
  torso.position.y = 0.98;
  group.add(torso);
  const bustGeo = new THREE.SphereGeometry(0.098, 12, 10);
  const bustMat = mat(BUST, { emissive: 0x1c1327, emissiveIntensity: 0.45 });
  [-0.072, 0.072].forEach((x) => {
    const b = new THREE.Mesh(bustGeo, bustMat);
    b.position.set(x, 1.05, 0.075);
    b.scale.set(1, 0.92, 0.78);
    group.add(b);
  });

  // ── Brazos ─────────────────────────────────────────────────────────
  const armGeo = new THREE.CylinderGeometry(0.038, 0.032, 0.46, 8);
  const leftArm = new THREE.Mesh(armGeo, skinMat);
  leftArm.position.set(-0.205, 1.0, 0);
  leftArm.rotation.z = 0.22;
  group.add(leftArm);
  const rightArm = new THREE.Mesh(armGeo, skinMat);
  rightArm.position.set(0.205, 1.0, 0);
  rightArm.rotation.z = -0.22;
  group.add(rightArm);

  // ── Cabeza, melena y coleta ────────────────────────────────────────
  const head = new THREE.Mesh(new THREE.SphereGeometry(0.125, 16, 12), skinMat);
  head.position.y = 1.32;
  group.add(head);
  const hair = new THREE.Mesh(new THREE.SphereGeometry(0.14, 16, 12), hairMat);
  hair.position.set(0, 1.35, -0.03);
  hair.scale.set(1.02, 0.95, 1.0);
  group.add(hair);
  const fringe = new THREE.Mesh(new THREE.BoxGeometry(0.2, 0.06, 0.1), hairMat);
  fringe.position.set(0, 1.4, 0.1);
  group.add(fringe);
  const ponytail = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.025, 0.3, 8), hairMat);
  ponytail.position.set(0, 1.22, -0.16);
  ponytail.rotation.x = 0.5;
  group.add(ponytail);

  // Sombra de contacto.
  const shadow = new THREE.Mesh(
    new THREE.CircleGeometry(0.24, 20),
    new THREE.MeshBasicMaterial({ color: 0x000000, transparent: true, opacity: 0.18, depthWrite: false })
  );
  shadow.rotation.x = -Math.PI / 2;
  shadow.position.y = 0.012;
  group.add(shadow);

  // ── Estado y animación ─────────────────────────────────────────────
  const doorOffset = room.door || { x: 0, z: 0, nx: 0, nz: 1 };
  const depth = room.depth || 4;
  let kind = 'NONE';
  let visible = true;
  let scale = 0;
  let scaleTarget = 0;
  let walkFrom = new THREE.Vector3();
  let walkTo = new THREE.Vector3();
  let walkStart = 0;
  const walkMs = 1200;
  let walking = false;
  let bob = 0;
  let raf = null;

  function targetFor(nextKind) {
    if (nextKind === 'INSIDE') {
      return new THREE.Vector3(
        doorOffset.x - doorOffset.nx * (depth * 0.55),
        0,
        doorOffset.z - doorOffset.nz * (depth * 0.55)
      );
    }
    if (nextKind === 'AT_DOOR') {
      return new THREE.Vector3(
        doorOffset.x + doorOffset.nx * OFFSETS.AT_QR,
        0,
        doorOffset.z + doorOffset.nz * OFFSETS.AT_QR
      );
    }
    return group.position.clone();
  }

  function now() {
    return (typeof performance !== 'undefined' ? performance.now() : Date.now());
  }

  function tick() {
    raf = null;
    const t = now();
    let alive = false;

    if (walking) {
      const p = Math.min(1, (t - walkStart) / walkMs);
      const eased = p < 0.5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2;
      group.position.lerpVectors(walkFrom, walkTo, eased);
      bob = Math.sin(p * Math.PI * 4) * 0.03;
      if (p >= 1) walking = false;
      alive = true;
    } else {
      bob = kind === 'INSIDE' ? Math.sin(t / 700) * 0.012 : Math.sin(t / 420) * 0.02;
      alive = kind !== 'NONE' && visible && scaleTarget > 0;
    }

    group.position.y = bob;

    if (Math.abs(scale - scaleTarget) > 0.001) {
      scale += (scaleTarget - scale) * 0.18;
      if (Math.abs(scale - scaleTarget) <= 0.001) scale = scaleTarget;
      group.scale.setScalar(Math.max(0.001, scale));
      alive = true;
    }

    // Balanceo de espera en el lector.
    if (kind === 'AT_DOOR' && !walking) {
      group.rotation.y = Math.sin(t / 520) * 0.12;
      alive = true;
    } else if (kind === 'INSIDE') {
      group.rotation.y = Math.sin(t / 900) * 0.06;
      alive = true;
    } else if (!walking) {
      group.rotation.y = 0;
    }

    if (alive && visible) {
      raf = requestAnimationFrame(tick);
    }
  }

  function ensureLoop() {
    if (!raf) raf = requestAnimationFrame(tick);
  }

  /** Nuevo camino: figura femenina con su estado de representación. */
  function setFigure(figure) {
    const f = figure || {};
    const nextKind = f.kind || 'NONE';
    visible = f.visible !== false
      && (f.opacity === undefined || f.opacity > 0.05);
    group.visible = visible;
    const opacity = f.opacity === undefined ? 1 : f.opacity;
    [skinMat, skirtMat, blouseMat, hairMat, shoeMat, bustMat].forEach((m) => {
      m.transparent = opacity < 1;
      m.opacity = opacity;
    });
    shadow.material.opacity = 0.34 * opacity;

    if (nextKind === 'NONE') {
      kind = 'NONE';
      scaleTarget = 0;
      ensureLoop();
      return;
    }

    const target = targetFor(nextKind);
    if (kind === 'NONE') {
      // Primera aparición: no camina desde el origen, aparece con un «pop».
      group.position.copy(target);
      walkFrom = target.clone();
      walkTo = target.clone();
      walking = false;
      scale = FIGURE_SCALE * 0.35;
    } else if (kind !== nextKind) {
      walkFrom = group.position.clone();
      walkTo = target;
      walkStart = now();
      walking = group.position.distanceTo(target) > 0.05;
      if (!walking) group.position.copy(target);
    }
    kind = nextKind;
    scaleTarget = visible ? FIGURE_SCALE : 0;
    if (kind === 'AT_DOOR' && !walking) group.position.copy(target);
    ensureLoop();
  }

  /** Compatibilidad con el modelo anterior (posiciones del croquis). */
  function set(pos, faceName, nextOpacity) {
    const p = pos || 'OUTSIDE';
    const offset = OFFSETS[p] !== undefined ? OFFSETS[p] : OFFSETS.OUTSIDE;
    group.position.set(
      doorOffset.x + doorOffset.nx * offset,
      0,
      doorOffset.z + doorOffset.nz * offset
    );
    const opacity = nextOpacity === undefined ? 1 : nextOpacity;
    [skinMat, skirtMat, blouseMat, hairMat, shoeMat, bustMat].forEach((m) => {
      m.transparent = opacity < 1;
      m.opacity = opacity;
    });
    scale = FIGURE_SCALE;
    scaleTarget = FIGURE_SCALE;
    group.scale.setScalar(FIGURE_SCALE);
    kind = 'AT_DOOR';
    ensureLoop();
  }

  function setVisible(value) {
    visible = value;
    group.visible = value;
    if (value) ensureLoop();
  }

  // Arranque: invisible hasta que la vista diga lo contrario.
  group.scale.setScalar(0.001);
  group.visible = false;

  return {
    group,
    set,
    setFigure,
    setVisible,
    get position() { return kind; },
    isVisible: () => visible && group.visible,
    kind: () => kind,
  };
}

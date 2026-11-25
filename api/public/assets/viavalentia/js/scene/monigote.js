/**
 * monigote.js — figura del huésped en el plano (F149 / F178).
 *
 * F178 sustituye el peón gris con cara emoji por una **figura femenina de
 * caricatura elegante** (melena, cintura marcada, busto generoso, falda
 * acampanada, piernas y tacones) construida con geometría low-poly. Cuatro
 * situaciones:
 *
 *   - `AT_DOOR`: al leer un QR o una ficha con la habitación libre aparece
 *     delante del lector con un «pop» de escala y un balanceo de espera.
 *   - `THRESHOLD`: con la puerta abierta espera ligeramente dentro del umbral,
 *     con un interrogante flotante: el plano aún no sabe si entra o sale.
 *   - `INSIDE`: con la habitación ocupada y la puerta cerrada está dentro.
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
const FIGURE_SCALE = 1.7;

const OFFSETS = {
  OUTSIDE: 2.4,
  NEAR_QR: 1.4,
  AT_QR: 0.75,
  THRESHOLD: -0.4,
  WAITING: 0.45,
  CROSSING: 0.15,
  EXITING: 0.45,
  INSIDE: -1.1,
};

function mat(color, extra) {
  return new THREE.MeshStandardMaterial(Object.assign({ color, roughness: 0.62, metalness: 0.0 }, extra || {}));
}

/** Interrogante flotante dibujado en un canvas (sin recursos externos). */
function questionTexture() {
  const size = 128;
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext('2d');
  ctx.clearRect(0, 0, size, size);
  ctx.font = 'bold 96px system-ui, -apple-system, "Segoe UI", sans-serif';
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.lineWidth = 12;
  ctx.strokeStyle = 'rgba(14, 10, 18, 0.9)';
  ctx.strokeText('?', size / 2, size / 2 + 4);
  ctx.fillStyle = '#ffd166';
  ctx.fillText('?', size / 2, size / 2 + 4);
  const texture = new THREE.CanvasTexture(canvas);
  texture.needsUpdate = true;
  return texture;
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
  const bustMat = mat(BUST, { emissive: 0x1c1327, emissiveIntensity: 0.45 });
  const questionMat = new THREE.SpriteMaterial({
    map: questionTexture(), transparent: true, depthWrite: false, depthTest: false,
  });

  // ── Piernas y tacones ──────────────────────────────────────────────
  const legGeo = new THREE.CylinderGeometry(0.043, 0.032, 0.5, 10);
  [-0.085, 0.085].forEach((x) => {
    const leg = new THREE.Mesh(legGeo, skinMat);
    leg.position.set(x, 0.27, 0);
    group.add(leg);
    // Empeine y puntera.
    const toe = new THREE.Mesh(new THREE.BoxGeometry(0.085, 0.05, 0.19), shoeMat);
    toe.position.set(x, 0.03, 0.05);
    group.add(toe);
    // Tacón fino: la silueta se lee como zapato de mujer desde lejos.
    const heel = new THREE.Mesh(new THREE.CylinderGeometry(0.017, 0.011, 0.075, 6), shoeMat);
    heel.position.set(x, 0.038, -0.028);
    group.add(heel);
  });

  // ── Caderas y falda acampanada ─────────────────────────────────────
  const hips = new THREE.Mesh(new THREE.SphereGeometry(0.175, 14, 10), skirtMat);
  hips.position.y = 0.78;
  hips.scale.set(1.0, 0.62, 0.82);
  group.add(hips);
  const skirt = new THREE.Mesh(new THREE.CylinderGeometry(0.145, 0.345, 0.42, 18, 1, true), skirtMat);
  skirt.position.y = 0.58;
  group.add(skirt);
  const waistband = new THREE.Mesh(new THREE.TorusGeometry(0.135, 0.022, 8, 18), blouseMat);
  waistband.position.y = 0.8;
  waistband.rotation.x = Math.PI / 2;
  group.add(waistband);

  // ── Torso de reloj de arena y busto ────────────────────────────────
  const profile = [
    new THREE.Vector2(0.148, 0.78),
    new THREE.Vector2(0.112, 0.88),
    new THREE.Vector2(0.128, 0.96),
    new THREE.Vector2(0.158, 1.06),
    new THREE.Vector2(0.152, 1.14),
    new THREE.Vector2(0.118, 1.22),
    new THREE.Vector2(0.095, 1.27),
  ];
  const torso = new THREE.Mesh(new THREE.LatheGeometry(profile, 20), blouseMat);
  group.add(torso);
  const bustGeo = new THREE.SphereGeometry(0.118, 14, 12);
  [-0.082, 0.082].forEach((x) => {
    const b = new THREE.Mesh(bustGeo, bustMat);
    b.position.set(x, 1.08, 0.088);
    b.scale.set(1, 0.94, 0.82);
    group.add(b);
  });

  // ── Brazos ─────────────────────────────────────────────────────────
  const armGeo = new THREE.CylinderGeometry(0.036, 0.029, 0.5, 8);
  const leftArm = new THREE.Mesh(armGeo, skinMat);
  leftArm.position.set(-0.208, 1.02, 0);
  leftArm.rotation.z = 0.16;
  group.add(leftArm);
  const rightArm = new THREE.Mesh(armGeo, skinMat);
  rightArm.position.set(0.208, 1.02, 0);
  rightArm.rotation.z = -0.16;
  group.add(rightArm);

  // ── Cabeza, melena, flequillo y coleta ─────────────────────────────
  const head = new THREE.Mesh(new THREE.SphereGeometry(0.128, 18, 14), skinMat);
  head.position.y = 1.39;
  group.add(head);
  const hair = new THREE.Mesh(new THREE.SphereGeometry(0.152, 18, 14), hairMat);
  hair.position.set(0, 1.42, -0.035);
  hair.scale.set(1.04, 0.98, 1.02);
  group.add(hair);
  const fringe = new THREE.Mesh(new THREE.BoxGeometry(0.21, 0.065, 0.1), hairMat);
  fringe.position.set(0, 1.47, 0.105);
  group.add(fringe);
  [-0.13, 0.13].forEach((x) => {
    const strand = new THREE.Mesh(new THREE.CylinderGeometry(0.035, 0.028, 0.26, 8), hairMat);
    strand.position.set(x, 1.3, -0.02);
    strand.rotation.z = x > 0 ? -0.08 : 0.08;
    group.add(strand);
  });
  const ponytail = new THREE.Mesh(new THREE.CylinderGeometry(0.055, 0.026, 0.34, 8), hairMat);
  ponytail.position.set(0, 1.27, -0.19);
  ponytail.rotation.x = 0.55;
  group.add(ponytail);

  // ── Interrogante del umbral ────────────────────────────────────────
  const question = new THREE.Sprite(questionMat);
  // Nombre propio: no debe empezar por `person-<code>`, porque hay pruebas y
  // consumidores que buscan la figura recorriendo ese prefijo.
  question.name = 'question-' + room.code;
  question.position.set(0, 1.78, 0);
  question.scale.set(0.42, 0.42, 0.42);
  question.visible = false;
  group.add(question);

  // Sombra de contacto.
  const shadow = new THREE.Mesh(
    new THREE.CircleGeometry(0.27, 22),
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
    if (nextKind === 'THRESHOLD') {
      const offset = OFFSETS.THRESHOLD;
      return new THREE.Vector3(
        doorOffset.x + doorOffset.nx * offset,
        0,
        doorOffset.z + doorOffset.nz * offset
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

    // Interrogante: flota sobre la cabeza mientras la puerta está abierta.
    if (kind === 'THRESHOLD') {
      question.position.y = 1.78 + Math.sin(t / 300) * 0.05;
      alive = true;
    }

    // Balanceo de espera en el lector; respiración dentro.
    if (kind === 'AT_DOOR' && !walking) {
      group.rotation.y = Math.sin(t / 520) * 0.12;
      alive = true;
    } else if (kind === 'THRESHOLD') {
      group.rotation.y = Math.sin(t / 900) * 0.05;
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
    questionMat.opacity = opacity;
    shadow.material.opacity = 0.34 * opacity;
    question.visible = visible && nextKind === 'THRESHOLD';

    if (nextKind === 'NONE') {
      kind = 'NONE';
      scaleTarget = 0;
      question.visible = false;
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
    if ((kind === 'AT_DOOR' || kind === 'THRESHOLD') && !walking) group.position.copy(target);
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
    questionMat.opacity = opacity;
    question.visible = false;
    scale = FIGURE_SCALE;
    scaleTarget = FIGURE_SCALE;
    group.scale.setScalar(FIGURE_SCALE);
    kind = p === 'THRESHOLD' ? 'THRESHOLD' : 'AT_DOOR';
    ensureLoop();
  }

  function setVisible(value) {
    visible = value;
    group.visible = value;
    if (!value) question.visible = false;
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

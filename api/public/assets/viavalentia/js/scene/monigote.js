/**
 * monigote.js — figura del huésped en el plano (F149 / F149.10).
 *
 * F149.10 sustituye la caricatura con ropa por una **silueta femenina simple y
 * completamente negra**: cabeza, cuello, moño, torso con cintura y cadera,
 * brazos, piernas y pies. Todos los meshes comparten un único material.
 *
 * La escala se reduce para que la figura quepa dentro del volumen de la
 * habitación (`room-lantern.js` usa 1.14 de alto y 0.85 de ancho):
 *
 *   - alto de la figura  ~1.51 × 0.58 ≈ 0.88
 *   - ancho máximo       ~0.20 × 0.58 ≈ 0.12
 *
 * Cuatro situaciones:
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

/** Negro puro de la silueta. Un solo color para toda la figura. */
const FIGURE_COLOR = 0x000000;

/** Escala para caber en la habitación sin tocar el techo ni las paredes. */
const FIGURE_SCALE = 0.58;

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

  // Un único material para toda la silueta. Sin piel, ropa, pelo ni zapatos
  // de colores distintos.
  const bodyMat = new THREE.MeshStandardMaterial({
    color: FIGURE_COLOR,
    roughness: 1.0,
    metalness: 0.0,
  });
  const questionMat = new THREE.SpriteMaterial({
    map: questionTexture(), transparent: true, depthWrite: false, depthTest: false,
  });

  /** Añade un mesh del cuerpo con la marca que usan las pruebas de encaje. */
  function body(mesh) {
    mesh.userData.figureBody = true;
    group.add(mesh);
    return mesh;
  }

  // ── Piernas y pies ────────────────────────────────────────────────
  const legGeo = new THREE.CylinderGeometry(0.034, 0.028, 0.72, 10);
  const footGeo = new THREE.BoxGeometry(0.07, 0.045, 0.14);
  [-0.055, 0.055].forEach((x) => {
    const leg = body(new THREE.Mesh(legGeo, bodyMat));
    leg.position.set(x, 0.36, 0);
    const foot = body(new THREE.Mesh(footGeo, bodyMat));
    foot.position.set(x, 0.026, 0.035);
  });

  // ── Torso y vestido: un solo perfil de reloj de arena ─────────────
  const profile = [
    new THREE.Vector2(0.155, 0.72), // bajo acampanado
    new THREE.Vector2(0.120, 0.86), // cadera
    new THREE.Vector2(0.090, 1.00), // cintura marcada
    new THREE.Vector2(0.125, 1.12), // busto
    new THREE.Vector2(0.105, 1.22), // hombros
    new THREE.Vector2(0.052, 1.29), // cuello
  ];
  body(new THREE.Mesh(new THREE.LatheGeometry(profile, 20), bodyMat));

  // ── Cuello ────────────────────────────────────────────────────────
  const neck = body(new THREE.Mesh(new THREE.CylinderGeometry(0.040, 0.040, 0.09, 10), bodyMat));
  neck.position.y = 1.29;

  // ── Brazos ────────────────────────────────────────────────────────
  const armGeo = new THREE.CylinderGeometry(0.032, 0.025, 0.42, 8);
  [-1, 1].forEach((side) => {
    const arm = body(new THREE.Mesh(armGeo, bodyMat));
    arm.position.set(side * 0.140, 1.03, 0);
    arm.rotation.z = side * -0.14;
  });

  // ── Cabeza y moño: la forma femenina, sin rasgos ni colores ────────
  const head = body(new THREE.Mesh(new THREE.SphereGeometry(0.115, 18, 14), bodyMat));
  head.position.y = 1.39;
  head.scale.set(0.95, 1.05, 0.92);

  const bun = body(new THREE.Mesh(new THREE.SphereGeometry(0.075, 14, 12), bodyMat));
  bun.position.set(0, 1.37, -0.105);
  bun.scale.set(1.0, 0.9, 0.9);

  const ponytail = body(new THREE.Mesh(new THREE.CylinderGeometry(0.045, 0.018, 0.30, 8), bodyMat));
  ponytail.position.set(0, 1.24, -0.16);
  ponytail.rotation.x = 0.55;

  // ── Interrogante del umbral ────────────────────────────────────────
  const question = new THREE.Sprite(questionMat);
  // Nombre propio: no debe empezar por `person-<code>`, porque hay pruebas y
  // consumidores que buscan la figura recorriendo ese prefijo.
  question.name = 'question-' + room.code;
  question.position.set(0, 1.64, 0);
  question.scale.set(0.42, 0.42, 0.42);
  question.visible = false;
  group.add(question);

  // Sombra de contacto.
  const shadow = new THREE.Mesh(
    new THREE.CircleGeometry(0.22, 22),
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
      bob = Math.abs(Math.sin(p * Math.PI * 4)) * 0.03;
      if (p >= 1) walking = false;
      alive = true;
    } else {
      bob = kind === 'INSIDE'
        ? 0.006 + Math.sin(t / 700) * 0.006
        : 0.010 + Math.sin(t / 420) * 0.010;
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
      question.position.y = 1.64 + Math.sin(t / 300) * 0.05;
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

  /** Nuevo camino: silueta femenina con su estado de representación. */
  function setFigure(figure) {
    const f = figure || {};
    const nextKind = f.kind || 'NONE';
    visible = f.visible !== false
      && (f.opacity === undefined || f.opacity > 0.05);
    group.visible = visible;
    const opacity = f.opacity === undefined ? 1 : f.opacity;
    bodyMat.transparent = opacity < 1;
    bodyMat.opacity = opacity;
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
    bodyMat.transparent = opacity < 1;
    bodyMat.opacity = opacity;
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

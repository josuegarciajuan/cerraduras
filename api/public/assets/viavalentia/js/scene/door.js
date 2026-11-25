/**
 * door.js — hoja de la puerta con bisagra (F149 / F178).
 *
 * Regla F56 intacta: la puerta solo gira con el **sensor físico**, nunca con el
 * QR. Lo que cambia en F178 es **cómo se representa**:
 *
 *   - animación por tiempo con easing (abrir 900 ms con rebote, cerrar 600 ms
 *     con golpe final), no un 25 % por fotograma;
 *   - apertura de 95° (antes 80°, apenas se apreciaba);
 *   - ciclo visual mínimo: si el sensor informa de cierre inmediato, la puerta
 *     sigue abierta 1,5 s en pantalla para que el gesto se vea. El estado real
 *     no se toca (es una cola de representación);
 *   - brillo del marco y charco de luz mientras está abierta.
 */
import * as THREE from 'three';

export const OPEN_MS = 900;
export const CLOSE_MS = 600;
export const MIN_OPEN_MS = 1500;

function easeOutBack(t) {
  const c1 = 1.70158;
  const c3 = c1 + 1;
  return 1 + c3 * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2);
}

function easeInCubic(t) {
  return t * t * t;
}

export function createDoorController(leaf, options) {
  const opts = options || {};
  const hingeSign = leaf.userData.hinge === 'R' ? -1 : 1;
  const alongX = leaf.userData.alongX !== false;
  const base = leaf.position.clone();
  const width = opts.width || 0.8;
  const openAngle = opts.openAngleDeg || 95;
  const minOpenMs = opts.minOpenMs === undefined ? MIN_OPEN_MS : opts.minOpenMs;
  const glow = opts.glow || null;

  let angle = 0;
  let from = 0;
  let to = 0;
  let phaseStart = 0;
  let phaseDur = 0;
  let ease = easeOutBack;
  let phase = 'closed'; // closed | opening | open | closing
  let sensorOpen = false;
  let holdUntil = 0;
  let raf = null;

  function now() {
    return (typeof performance !== 'undefined' ? performance.now() : Date.now());
  }

  function startPhase(next, target, duration, easing) {
    phase = next;
    from = angle;
    to = target;
    phaseStart = now();
    phaseDur = Math.max(1, duration);
    ease = easing;
    if (!raf) raf = requestAnimationFrame(tick);
  }

  function apply() {
    const rad = angle * Math.PI / 180;
    const offset = width / 2;
    const cos = Math.cos(rad);
    const sin = Math.sin(rad);
    if (alongX) {
      leaf.position.set(base.x - hingeSign * offset * (1 - cos), base.y, base.z + hingeSign * offset * sin);
      leaf.rotation.y = -hingeSign * rad;
    } else {
      leaf.position.set(base.x + hingeSign * offset * sin, base.y, base.z - hingeSign * offset * (1 - cos));
      leaf.rotation.y = -Math.PI / 2 - hingeSign * rad;
    }
    if (glow) {
      const openness = Math.min(1, Math.abs(angle) / Math.max(1, openAngle));
      glow.visible = openness > 0.02;
      if (glow.userData.jambs) {
        glow.userData.jambs.emissiveIntensity = 0.4 + openness * 1.6;
        glow.userData.jambs.opacity = 0.35 + openness * 0.6;
      }
      if (glow.userData.beam) {
        glow.userData.beam.material.opacity = openness * 0.55;
      }
    }
  }

  function tick() {
    raf = null;
    const t = Math.min(1, (now() - phaseStart) / phaseDur);
    angle = from + (to - from) * ease(t);
    apply();

    if (t < 1) {
      raf = requestAnimationFrame(tick);
      return;
    }

    if (phase === 'opening') {
      // Rebote: easeOutBack puede pasarse del objetivo; se asienta en él.
      angle = to;
      apply();
      phase = 'open';
      if (!sensorOpen) {
        const wait = holdUntil - now();
        if (wait > 0) setTimeout(schedule, wait + 5);
        else startPhase('closing', 0, CLOSE_MS, easeInCubic);
      }
      return;
    }

    if (phase === 'closing') {
      angle = 0;
      apply();
      phase = 'closed';
      // Golpe seco al cerrar: micro-temblor del marco.
      if (glow && glow.userData.jambs) glow.userData.jambs.emissiveIntensity = 0.9;
      setTimeout(() => apply(), 120);
      return;
    }
  }

  function schedule() {
    if (phase === 'opening' || phase === 'closing') return;
    if (sensorOpen) {
      if (phase !== 'open' && angle !== openAngle) {
        holdUntil = now() + minOpenMs;
        startPhase('opening', openAngle, OPEN_MS, easeOutBack);
      } else if (phase === 'closed') {
        holdUntil = now() + minOpenMs;
        startPhase('opening', openAngle, OPEN_MS, easeOutBack);
      } else {
        holdUntil = Math.max(holdUntil, now() + minOpenMs);
      }
    } else {
      if (angle === 0 && phase !== 'opening') {
        phase = 'closed';
        return;
      }
      const wait = holdUntil - now();
      if (wait > 0) {
        phase = 'open';
        setTimeout(schedule, wait + 5);
      } else {
        startPhase('closing', 0, CLOSE_MS, easeInCubic);
      }
    }
  }

  /** `open` es el estado del SENSOR. */
  function setOpen(open) {
    sensorOpen = Boolean(open);
    if (sensorOpen) {
      holdUntil = Math.max(holdUntil, now() + minOpenMs);
    }
    schedule();
  }

  apply();

  return {
    setOpen,
    isAnimating: () => phase === 'opening' || phase === 'closing',
    angle: () => angle,
    phase: () => phase,
    sensorOpen: () => sensorOpen,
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

/** Utillaje para pruebas: ¿la curva de apertura se pasa y vuelve? */
export const __easing = { easeOutBack, easeInCubic };

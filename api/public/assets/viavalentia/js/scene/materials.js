/**
 * materials.js — paleta y materiales del plano (F149).
 *
 * Materiales PBR sencillos y procedimentales (sin texturas fotográficas) según
 * lo observado en las cámaras: yeso cálido, moqueta gris/azul, mármol beige y
 * negro, pilares azul marino, puertas de cerezo y acero cepillado.
 */
import * as THREE from 'three';

export const PALETTE = {
  plaster: 0xeceae6,
  cutLine: 0xffffff,
  carpetLobby: 0xa7abb1,
  carpetUpper: 0x3e6fb8,
  navy: 0x1f2a44,
  wood: 0xb0703a,
  marbleBeige: 0xd9cdb4,
  marbleBlack: 0x15161a,
  steel: 0xb9c0c9,
  glass: 0xdfe7f2,
  lightOn: 0xffb547,
  lightOff: 0x9aa4b2,
  ok: 0x2fa36b,
  verifying: 0x3b82f6,
  danger: 0xd64545,
  stale: 0x6b7280,
  ghost: 0x0f172a,
};

function mesh(parameters) {
  return new THREE.MeshStandardMaterial(parameters);
}

export function createMaterials() {
  return {
    plaster: mesh({ color: PALETTE.plaster, roughness: 0.9, metalness: 0.0 }),
    cut: new THREE.LineBasicMaterial({ color: PALETTE.cutLine }),
    carpetLobby: mesh({ color: PALETTE.carpetLobby, roughness: 0.95 }),
    carpetUpper: mesh({ color: PALETTE.carpetUpper, roughness: 0.95 }),
    navy: mesh({ color: PALETTE.navy, roughness: 0.6, metalness: 0.1 }),
    wood: mesh({ color: PALETTE.wood, roughness: 0.7 }),
    marbleBeige: mesh({ color: PALETTE.marbleBeige, roughness: 0.35, metalness: 0.05 }),
    marbleBlack: mesh({ color: PALETTE.marbleBlack, roughness: 0.25, metalness: 0.2 }),
    steel: mesh({ color: PALETTE.steel, roughness: 0.35, metalness: 0.8 }),
    // Vidrio esmerilado sin envMap (transmission lo dejaría negro en headless).
    glass: mesh({ color: PALETTE.glass, roughness: 0.45, metalness: 0.0, transparent: true, opacity: 0.42 }),
    ghost: new THREE.MeshBasicMaterial({ color: PALETTE.ghost, transparent: true, opacity: 0.08, depthWrite: false }),
    dome: mesh({ color: 0x30363d, roughness: 0.4, metalness: 0.3 }),
  };
}

/** Clona un material cambiando opacidad (capas fantasma de otras plantas). */
export function withOpacity(material, opacity) {
  const copy = material.clone();
  copy.transparent = true;
  copy.opacity = opacity;
  copy.depthWrite = opacity > 0.5;
  return copy;
}

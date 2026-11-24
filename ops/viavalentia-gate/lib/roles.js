'use strict';

/**
 * lib/roles.js — acceso de solo lectura vs edición del plano.
 *
 * El gate acepta dos patrones distintos y cada uno concede un rol:
 *   - `viewer`  → ve el plano y sus controles, pero no puede editar posiciones;
 *   - `editor`  → además puede editar y publicar el plano.
 *
 * El rol nunca llega desde el navegador: lo decide el gate al verificar el
 * patrón y viaja a PHP en una cabecera de confianza que el cliente no puede
 * falsificar (el proxy la borra siempre antes de añadir la suya).
 */

const VIEWER = 'viewer';
const EDITOR = 'editor';

/** Normaliza cualquier valor al rol permitido más conservador. */
function normalizeRole(value) {
  return value === EDITOR ? EDITOR : VIEWER;
}

/**
 * Decide el rol a partir de qué hashes coincide.
 *
 * Si el mismo patrón vale para los dos roles (configuración ambigua), gana
 * `viewer`: nunca se concede edición por accidente. `editorMatched` solo se
 * acepta cuando es explícitamente cierto y el hash de editor está definido.
 *
 * @param {{viewerMatched:boolean, editorMatched:boolean, editorConfigured:boolean}} input
 * @returns {'viewer'|'editor'}
 */
function resolveRole(input) {
  const viewerMatched = !!(input && input.viewerMatched);
  const editorMatched = !!(input && input.editorMatched);
  const editorConfigured = !!(input && input.editorConfigured);
  if (editorMatched && editorConfigured && !viewerMatched) return EDITOR;
  return VIEWER;
}

module.exports = { VIEWER, EDITOR, normalizeRole, resolveRole };

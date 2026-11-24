'use strict';

/**
 * lib/grid.js — numeración de la rejilla 3x3.
 *
 * Hay dos formas de nombrar los puntos y confundirlas deja el patrón inservible:
 *
 *   - **visual (1–9)**: como lo cuenta una persona mirando la pantalla,
 *     `1` arriba a la izquierda y `9` abajo a la derecha;
 *   - **interno (0–8)**: como lo envía el lienzo (`public/pattern.js`), `0`
 *     arriba a la izquierda y `8` abajo a la derecha.
 *
 * La equivalencia es `interno = visual - 1`. Esta librería es la única fuente
 * de esa conversión para el configurador y las pruebas.
 */

const GRID = 3;

function parse(pattern) {
  if (typeof pattern !== 'string') return null;
  const raw = pattern.trim();
  if (!raw) return null;
  const parts = raw.split('-');
  const nodes = [];
  for (const part of parts) {
    if (!/^\d+$/.test(part)) return null;
    nodes.push(Number(part));
  }
  return nodes;
}

/**
 * Convierte un patrón visual (1–9) al interno del lienzo (0–8).
 * Devuelve `null` si algún punto no es 1..9.
 */
function visualToInternal(pattern) {
  const nodes = parse(pattern);
  if (!nodes) return null;
  const out = [];
  for (const node of nodes) {
    if (!Number.isInteger(node) || node < 1 || node > GRID * GRID) return null;
    out.push(node - 1);
  }
  return out;
}

/**
 * Valida que un patrón ya esté en numeración interna (0–8).
 * Devuelve `null` si algún punto queda fuera.
 */
function normalizeInternal(pattern) {
  const nodes = parse(pattern);
  if (!nodes) return null;
  for (const node of nodes) {
    if (!Number.isInteger(node) || node < 0 || node > GRID * GRID - 1) return null;
  }
  return nodes;
}

module.exports = { GRID, parse, visualToInternal, normalizeInternal };

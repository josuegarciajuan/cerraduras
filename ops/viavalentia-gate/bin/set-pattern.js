#!/usr/bin/env node
'use strict';

/**
 * bin/set-pattern.js — fija uno de los dos patrones del plano.
 *
 *   node bin/set-pattern.js --role=viewer                      (lee el patrón por stdin)
 *   node bin/set-pattern.js --role=editor 1-2-3-6-9
 *   node bin/set-pattern.js --role=viewer --grid=0-8 0-1-2-5-8
 *
 * El patrón se escribe con la numeración **visual (1–9)**: `1` es la esquina
 * superior izquierda y `9` la inferior derecha, igual que lo cuenta una persona
 * frente a la pantalla. Con `--grid=0-8` se acepta la numeración interna del
 * lienzo (`0`…`8`), que es la que viaja por HTTP.
 *
 * Nunca imprime el patrón ni el hash completo: solo el rol y el número de
 * puntos. El patrón en claro no se guarda; se persiste un digest scrypt con sal.
 *
 * `viewer` escribe PATTERN_HASH_VIEWER y mantiene `PATTERN_HASH` en sincronía
 * (compatibilidad con instalaciones anteriores). `editor` escribe
 * PATTERN_HASH_EDITOR.
 */

const fs = require('fs');
const path = require('path');

const { setEnvVars, readEnvFile } = require('../lib/env');
const grid = require('../lib/grid');
const pattern = require('../lib/pattern');

function fail(message) {
  console.error(`set-pattern: ${message}`);
  process.exit(1);
}

function parseArgs(argv) {
  const args = { role: '', pattern: '', stdin: false, grid: '1-9' };
  for (const raw of argv) {
    if (raw === '--stdin') {
      args.stdin = true;
    } else if (raw.startsWith('--role=')) {
      args.role = raw.slice('--role='.length).trim();
    } else if (raw.startsWith('--grid=')) {
      const value = raw.slice('--grid='.length).trim();
      if (value === '1-9' || value === 'visual') args.grid = '1-9';
      else if (value === '0-8' || value === 'internal') args.grid = '0-8';
      else fail('--grid debe ser 1-9 (visual) o 0-8 (interno)');
    } else if (!raw.startsWith('-') && !args.pattern) {
      args.pattern = raw;
    } else {
      fail(`argumento no reconocido: ${raw}`);
    }
  }
  if (args.role !== 'viewer' && args.role !== 'editor') {
    fail('usa --role=viewer o --role=editor');
  }
  return args;
}

/** Lee stdin completo (evita dejar el patrón en el historial del shell). */
function readStdin() {
  try {
    return fs.readFileSync(0, 'utf8').trim();
  } catch (_) {
    return '';
  }
}

/** Traduce el patrón recibido a la numeración interna del lienzo (0–8). */
function toInternal(candidate, gridMode) {
  if (gridMode === '0-8') {
    const nodes = grid.normalizeInternal(candidate);
    if (!nodes) fail('con --grid=0-8 los puntos deben estar entre 0 y 8');
    return nodes;
  }
  const nodes = grid.visualToInternal(candidate);
  if (!nodes) fail('con la numeración visual los puntos deben estar entre 1 y 9');
  return nodes;
}

function main() {
  const args = parseArgs(process.argv.slice(2));
  const candidate = args.stdin ? readStdin() : args.pattern;
  if (!candidate) fail('falta el patrón (argumento o --stdin)');

  const nodes = toInternal(candidate, args.grid);
  const internal = nodes.join('-');
  const valid = pattern.validate(internal, pattern.MIN_POINTS);
  if (!valid.ok) fail(valid.error);

  const digest = pattern.hashPattern(internal);
  const key = args.role === 'editor' ? 'PATTERN_HASH_EDITOR' : 'PATTERN_HASH_VIEWER';
  const updates = { [key]: digest };
  if (args.role === 'viewer') updates.PATTERN_HASH = digest;

  setEnvVars(updates);

  // Diagnóstico sin filtrar secretos.
  const env = readEnvFile();
  const otherKey = args.role === 'editor' ? 'PATTERN_HASH_VIEWER' : 'PATTERN_HASH_EDITOR';
  const other = env[otherKey] || (args.role === 'editor' ? env.PATTERN_HASH : '');
  console.log(
    `set-pattern: rol ${args.role} actualizado en ${path.join(__dirname, '..', '.env')}` +
      ` (${nodes.length} puntos, numeración ${args.grid === '0-8' ? 'interna 0-8' : 'visual 1-9'})`
  );
  if (!other) {
    console.log(
      args.role === 'editor'
        ? 'set-pattern: aviso: no hay patrón de solo lectura configurado'
        : 'set-pattern: sin patrón de edición; /viavalentia será solo lectura'
    );
  } else if (other === digest) {
    console.log('set-pattern: aviso: los dos roles comparten patrón; se aplicará solo lectura');
  }
}

main();

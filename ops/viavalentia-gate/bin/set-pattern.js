#!/usr/bin/env node
'use strict';

/**
 * bin/set-pattern.js — fija uno de los dos patrones del plano.
 *
 *   node bin/set-pattern.js --role=viewer            (lee el patrón por stdin)
 *   node bin/set-pattern.js --role=editor 7-4-1-2-3-6-8
 *
 * Nunca imprime el patrón ni el hash completo. El patrón en claro no se guarda:
 * solo el digest scrypt con sal (mismo formato que PATTERN_HASH de F149).
 *
 * `viewer` escribe PATTERN_HASH_VIEWER y mantiene `PATTERN_HASH` en sincronía
 * (compatibilidad con instalaciones antiguas). `editor` escribe
 * PATTERN_HASH_EDITOR.
 */

const fs = require('fs');
const path = require('path');

const { setEnvVars, readEnvFile } = require('../lib/env');
const pattern = require('../lib/pattern');

function fail(message) {
  console.error(`set-pattern: ${message}`);
  process.exit(1);
}

function parseArgs(argv) {
  const args = { role: '', pattern: '', stdin: false };
  for (const raw of argv) {
    if (raw === '--stdin') {
      args.stdin = true;
    } else if (raw.startsWith('--role=')) {
      args.role = raw.slice('--role='.length).trim();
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

function main() {
  const args = parseArgs(process.argv.slice(2));
  let candidate = args.stdin ? readStdin() : args.pattern;
  if (!candidate) fail('falta el patrón (argumento o --stdin)');

  const valid = pattern.validate(candidate, pattern.MIN_POINTS);
  if (!valid.ok) fail(valid.error);

  const digest = pattern.hashPattern(candidate);
  const key = args.role === 'editor' ? 'PATTERN_HASH_EDITOR' : 'PATTERN_HASH_VIEWER';
  const updates = { [key]: digest };
  if (args.role === 'viewer') updates.PATTERN_HASH = digest;

  setEnvVars(updates);

  // Diagnóstico sin filtrar secretos.
  const env = readEnvFile();
  const otherKey = args.role === 'editor' ? 'PATTERN_HASH_VIEWER' : 'PATTERN_HASH_EDITOR';
  const other = env[otherKey] || (args.role === 'editor' ? env.PATTERN_HASH : '');
  console.log(`set-pattern: rol ${args.role} actualizado en ${path.join(__dirname, '..', '.env')}`);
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

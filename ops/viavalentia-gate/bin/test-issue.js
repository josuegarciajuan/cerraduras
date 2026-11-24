#!/usr/bin/env node
'use strict';

/**
 * test-issue.js — emite un `vv_session` válido **solo para pruebas locales**.
 *
 * No se sirve por HTTP. Lee el GATE_SECRET del .env del gate y firma una sesión
 * con el mismo formato que `server.js`, para poder ejercitar el flujo completo
 * (gate → PHP → cookie `map_session`) sin conocer el patrón de desbloqueo.
 *
 * Uso:
 *   node bin/test-issue.js [--ttl=60] [--role=viewer|editor] [--json]
 *
 * Salida: el token (o `{"token":"…","exp":…}` con --json). Nunca imprime el
 * secreto.
 */

const { loadEnv } = require('../lib/env');
const session = require('../lib/session');
const roles = require('../lib/roles');

loadEnv();

const secret = process.env.GATE_SECRET || '';
if (!secret) {
  console.error('Falta GATE_SECRET en el .env del gate');
  process.exit(1);
}

let ttlDays = 1;
let json = false;
let role = roles.VIEWER;
for (const arg of process.argv.slice(2)) {
  const m = /^--ttl=(\d+)$/.exec(arg);
  if (m) {
    // minutos de vida (se expresa en días para la librería)
    ttlDays = Math.max(1, Math.ceil(Number(m[1]) / 1440));
  }
  const r = /^--role=(viewer|editor)$/.exec(arg);
  if (r) role = r[1];
  if (arg === '--json') json = true;
}

const { token, payload } = session.issue(secret, ttlDays, { role: roles.normalizeRole(role) });
if (json) {
  console.log(JSON.stringify({ token, exp: payload.exp, jti: payload.jti, role: payload.role }));
} else {
  console.log(token);
}

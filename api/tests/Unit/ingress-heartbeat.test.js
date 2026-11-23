#!/usr/bin/env node
'use strict';

/**
 * F150.1 — latido del estado de la ingesta.
 *
 * Una antena sin dispositivos no publica nada. El fichero de estado debe
 * seguir fresco por el latido del propio proceso, sin abrir MQTT ni sondear.
 *
 * Run: node api/tests/Unit/ingress-heartbeat.test.js
 */

const fs = require('fs');
const os = require('os');
const path = require('path');
const { createIngress } = require(path.join(__dirname, '..', '..', 'bin', 'zigbee-ingress', 'ingress.js'));

let passed = 0;
let failed = 0;
function check(name, cond) {
  if (cond) {
    passed++;
    console.log('  ok  ' + name);
    return;
  }
  failed++;
  console.log('  FAIL ' + name);
}

const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ingress-heartbeat-'));
let now = new Date('2026-11-23T15:00:00.000Z');
const statuses = [];

const ingress = createIngress({
  spoolDir: dir,
  clock: () => now,
  log: () => {},
  onStatus: (stats) => statuses.push(stats),
  topicFilter: () => true,
});

check('expone flush para forzar el volcado', typeof ingress.flush === 'function');
check('stats sigue devolviendo el snapshot', typeof ingress.stats === 'function');

const snap = ingress.stats();
check('el snapshot trae heartbeat_at', typeof snap.heartbeat_at === 'string');
check('heartbeat_at iso', snap.heartbeat_at === '2026-11-23T15:00:00.000Z');
check('uptime_s inicial 0', snap.uptime_s === 0);
check('updated_at sigue presente', snap.updated_at === '2026-11-23T15:00:00.000Z');
check('last_received_at sigue vacío sin mensajes', snap.last_received_at === null);

check('stats no escribe (sin llamadas a onStatus todavía)', statuses.length === 0);

ingress.flush();
check('flush escribe el estado', statuses.length === 1);
check('el volcado incluye latido', statuses[0].heartbeat_at === '2026-11-23T15:00:00.000Z');

now = new Date('2026-11-23T15:00:15.000Z');
ingress.flush();
check('el latido avanza updated_at sin tráfico', statuses[1].updated_at === '2026-11-23T15:00:15.000Z');
check('heartbeat_at avanza', statuses[1].heartbeat_at === '2026-11-23T15:00:15.000Z');
check('uptime_s refleja 15 s', statuses[1].uptime_s === 15);
check('sin mensajes no hay last_received_at', statuses[1].last_received_at === null);
check('los contadores no cambian con el latido', statuses[1].received === 0 && statuses[1].persisted === 0);

now = new Date('2026-11-23T15:00:45.000Z');
ingress.flush();
check('tres latidos seguidos', statuses.length === 3);
check('uptime_s 45 s', statuses[2].uptime_s === 45);
check('quarantine sigue a 0', (statuses[2].quarantine_files || 0) === 0);

fs.rmSync(dir, { recursive: true, force: true });

console.log('\n' + (failed === 0 ? 'OK' : 'FAIL') + ` — ${passed} passed, ${failed} failed`);
process.exit(failed === 0 ? 0 : 1);

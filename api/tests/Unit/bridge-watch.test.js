#!/usr/bin/env node
'use strict';

/**
 * F150 — captura de bridge de Zigbee2MQTT.
 *
 * Comprueba que bridge-watch persiste el estado real de Z2M (online/offline),
 * la ventana de emparejamiento, el coordinador y los eventos de unión y
 * entrevista, sin abrir conexiones.
 *
 * Run: node api/tests/Unit/bridge-watch.test.js
 */

const fs = require('fs');
const os = require('os');
const path = require('path');
const { createBridgeWatch, deriveEventsPath } = require(path.join(__dirname, '..', '..', 'bin', 'zigbee-ingress', 'bridge-watch.js'));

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

const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'bridge-watch-'));
const ingressStatusPath = path.join(dir, 'zigbee-ingress-status-dev.json');
const statusPath = path.join(dir, 'zigbee-bridge-status-dev.json');
const eventsPath = deriveEventsPath(ingressStatusPath);

check('deriva el fichero de eventos del estado del ingress', eventsPath.endsWith('zigbee-bridge-events-dev.jsonl'));
check(
  'deriva eventos con el sufijo correcto',
  deriveEventsPath('/root/cerraduras/api/run/zigbee-ingress-status.json').endsWith('zigbee-bridge-events.jsonl')
);
check(
  'un nombre no estándar no rompe la derivación',
  deriveEventsPath('/tmp/custom.json').endsWith('zigbee-bridge-events.jsonl')
);

let clock = 1764000000000;
const watch = createBridgeWatch({
  statusPath,
  eventsPath,
  now: () => clock,
  log: () => {}
});

check('topic ajeno no se captura', watch.observe('zigbee2mqtt/salon/puerta', Buffer.from('{}'), 'zigbee2mqtt') === false);
check('prefijo alternativo reconocido', watch.observe('z2m/bridge/state', Buffer.from('online'), 'z2m') === true);

watch.observe('zigbee2mqtt/bridge/state', Buffer.from(JSON.stringify({ state: 'online' })), 'zigbee2mqtt');
let snap = watch.snapshot();
check('estado online', snap.state === 'online');
check('instante del estado', typeof snap.state_at === 'string');
check('estado ausente de permit_join hasta el info', snap.permit_join === null);

watch.observe(
  'zigbee2mqtt/bridge/info',
  Buffer.from(JSON.stringify({
    permit_join: true,
    permit_join_timeout: 240,
    coordinator: { ieee_address: '0xF044D3FFFE487A3C' },
    network: { channel: 20, pan_id: 6754 },
    version: '2.4.0'
  })),
  'zigbee2mqtt'
);
snap = watch.snapshot();
check('ventana abierta', snap.permit_join === true);
check('fin de ventana calculado', snap.permit_join_end !== null);
check('coordinador en minúsculas', snap.coordinator_ieee === '0xf044d3fffe487a3c');
check('canal', snap.channel === 20);
check('pan_id', snap.pan_id === 6754);
check('versión de Z2M', snap.z2m_version === '2.4.0');

watch.observe(
  'zigbee2mqtt/bridge/event',
  Buffer.from(JSON.stringify({ type: 'device_joined', data: { ieee_address: '0x983268fffe99107b' } })),
  'zigbee2mqtt'
);
watch.observe(
  'zigbee2mqtt/bridge/event',
  Buffer.from(JSON.stringify({
    type: 'device_interview',
    data: { ieee_address: '0x983268FFFE99107B', status: 'successful', friendly_name: 'hotel1-zb-puerta' }
  })),
  'zigbee2mqtt'
);
snap = watch.snapshot();
check('último evento registrado', snap.last_event && snap.last_event.type === 'device_interview');
check('dos eventos en el contador', snap.events_count === 2);

const lines = fs.readFileSync(eventsPath, 'utf8').trim().split('\n');
check('JSONL con dos líneas', lines.length === 2);
const first = JSON.parse(lines[0]);
const second = JSON.parse(lines[1]);
check('primer evento unido', first.type === 'device_joined' && first.ieee === '0x983268fffe99107b');
check('segundo evento entrevista', second.type === 'device_interview' && second.status === 'successful');
check('ieee normalizado en minúsculas', second.ieee === '0x983268fffe99107b');
check('marca temporal en ms', typeof second.ms === 'number' && second.ms >= 1764000000000);

check('el estado se escribe en disco', fs.existsSync(statusPath));
const disk = JSON.parse(fs.readFileSync(statusPath, 'utf8'));
check('disco con state online', disk.state === 'online');
check('disco con ventana abierta', disk.permit_join === true);
check('disco con coordinador', disk.coordinator_ieee === '0xf044d3fffe487a3c');

watch.observe('zigbee2mqtt/bridge/state', Buffer.from('offline'), 'zigbee2mqtt');
snap = watch.snapshot();
check('acepta state como texto plano', snap.state === 'offline');

watch.observe('zigbee2mqtt/bridge/info', Buffer.from(JSON.stringify({ permit_join: false })), 'zigbee2mqtt');
snap = watch.snapshot();
check('cierra la ventana', snap.permit_join === false);
check('fin de ventana limpiado', snap.permit_join_end === null);
check('mantiene el coordinador previo', snap.coordinator_ieee === '0xf044d3fffe487a3c');

const broken = createBridgeWatch({ statusPath: path.join(dir, 'x', 'y.json'), now: () => clock, log: () => {} });
let threw = false;
try {
  broken.observe('zigbee2mqtt/bridge/state', Buffer.from('{"state":"online"}'), 'zigbee2mqtt');
} catch (_) {
  threw = true;
}
check('crea el directorio de estado si falta', threw === false);

fs.rmSync(dir, { recursive: true, force: true });

console.log('\n' + (failed === 0 ? 'OK' : 'FAIL') + ` — ${passed} passed, ${failed} failed`);
process.exit(failed === 0 ? 0 : 1);

#!/usr/bin/env node
'use strict';

/**
 * Publish one Zigbee2MQTT *bridge request* and wait for its response.
 *
 * Usage:
 *   node publish-request.js <action> '<json>' [timeoutSeconds]
 *     action: permit_join | device/rename | device/remove | health_check
 *
 * Publishes `zigbee2mqtt/bridge/request/<action>` and subscribes to
 * `zigbee2mqtt/bridge/response/<action>`. Prints the response payload as JSON
 * and exits 0 only when `status === "ok"`.
 *
 * Credenciales: api/.env o el entorno del perfil MQTT (DEV incluido). Nunca
 * por argv. No toca la base de datos ni el mapa de dispositivos.
 */

const fs = require('fs');
const path = require('path');

(function loadEnv() {
  const envFile = path.join(__dirname, '..', '..', '.env');
  if (!fs.existsSync(envFile)) return;
  for (const line of fs.readFileSync(envFile, 'utf8').split('\n')) {
    const trimmed = line.trim();
    if (!trimmed || trimmed.startsWith('#')) continue;
    const eq = trimmed.indexOf('=');
    if (eq <= 0) continue;
    const key = trimmed.slice(0, eq).trim();
    const value = trimmed.slice(eq + 1).trim().replace(/^["']|["']$/g, '');
    if (!(key in process.env)) process.env[key] = value;
  }
})();

function fail(message, code = 1) {
  console.error(message);
  process.exit(code);
}

function readPassword() {
  const file = process.env.ZIGBEE_MQTT_PASSWORD_FILE || '';
  if (file !== '') {
    const resolved = path.isAbsolute(file) ? file : path.join(__dirname, '..', '..', file);
    if (!fs.existsSync(resolved)) fail('password_file_missing');
    return fs.readFileSync(resolved, 'utf8').trim();
  }
  return process.env.ZIGBEE_MQTT_PASSWORD || '';
}

const ALLOWED_ACTIONS = new Set(['permit_join', 'device/rename', 'device/remove', 'health_check']);

const action = process.argv[2] || '';
const rawPayload = process.argv[3] || '{}';
const timeoutSeconds = Math.max(1, Math.min(30, parseInt(process.argv[4] || '10', 10) || 10));

if (!ALLOWED_ACTIONS.has(action)) {
  fail('invalid_action');
}
let payload;
try {
  payload = JSON.parse(rawPayload);
} catch (_) {
  fail('invalid_payload');
}

const host = process.env.ZIGBEE_MQTT_HOST || '127.0.0.1';
const port = parseInt(process.env.ZIGBEE_MQTT_PORT || '1883', 10) || 1883;
const username = process.env.ZIGBEE_MQTT_USERNAME || '';
const password = readPassword();
const prefix = process.env.ZIGBEE_MQTT_TOPIC_PREFIX || 'zigbee2mqtt';
const clientId = (process.env.ZIGBEE_MQTT_CLIENT_ID || 'cerraduras-request') + '-req-' + process.pid;

let mqtt;
try {
  mqtt = require('mqtt');
} catch (_) {
  fail('mqtt_module_missing');
}

const requestTopic = `${prefix}/bridge/request/${action}`;
const responseTopic = `${prefix}/bridge/response/${action}`;

const client = mqtt.connect(`mqtt://${host}:${port}`, {
  username,
  password,
  clientId,
  reconnectPeriod: 0,
  connectTimeout: timeoutSeconds * 1000,
});

let done = false;
function finish(code, output) {
  if (done) return;
  done = true;
  if (output !== undefined) console.log(JSON.stringify(output));
  try { client.end(true); } catch (_) { /* noop */ }
  process.exit(code);
}

const timer = setTimeout(() => finish(3, { status: 'timeout', topic: responseTopic }), timeoutSeconds * 1000);

client.on('error', (err) => fail('mqtt_error: ' + err.message));

client.on('connect', () => {
  client.subscribe(responseTopic, { qos: 1 }, (err) => {
    if (err) fail('subscribe_failed: ' + err.message);
    client.publish(requestTopic, JSON.stringify(payload), { qos: 1 }, (pubErr) => {
      if (pubErr) fail('publish_failed: ' + pubErr.message);
    });
  });
});

client.on('message', (topic, message) => {
  if (topic !== responseTopic) return;
  let parsed = null;
  try {
    parsed = JSON.parse(message.toString('utf8'));
  } catch (_) {
    parsed = { status: 'unparsed', raw: message.toString('utf8') };
  }
  clearTimeout(timer);
  finish(parsed && parsed.status === 'ok' ? 0 : 4, parsed);
});

'use strict';

/**
 * bridge-watch.js — F150.
 *
 * Captura los mensajes del propio Zigbee2MQTT (`bridge/state`, `bridge/info`,
 * `bridge/event`) que ya llegan por la suscripción `zigbee2mqtt/#` del ingress.
 * No abre conexiones nuevas, no publica nada y no sondea: solo persiste lo que
 * el broker entrega.
 *
 * Salidas:
 *   - un JSON de estado (conexión real de Z2M, ventana de emparejamiento y
 *     coordinador) que la API lee para saber si una antena está conectada;
 *   - un JSONL de eventos (`device_joined`, `device_interview`, `device_leave`,
 *     `device_announce`) para confirmar en vivo qué está pasando durante una
 *     transferencia de pack.
 */

const fs = require('fs');
const path = require('path');

const BRIDGE_TOPICS = new Set(['bridge/state', 'bridge/info', 'bridge/event']);

function deriveEventsPath(statusFile) {
  const base = path.basename(statusFile);
  const match = /^zigbee-ingress-status(.*)\.json$/.exec(base);
  const name = match
    ? `zigbee-bridge-events${match[1]}.jsonl`
    : 'zigbee-bridge-events.jsonl';
  return path.join(path.dirname(statusFile), name);
}

function parsePayload(payload) {
  const text = Buffer.isBuffer(payload) ? payload.toString('utf8') : String(payload || '');
  const trimmed = text.trim();
  if (trimmed === '') return null;
  try {
    return JSON.parse(trimmed);
  } catch (_) {
    // Z2M publica `bridge/state` como texto plano "online"/"offline" en versiones
    // antiguas y como JSON en las nuevas.
    return trimmed;
  }
}

function createBridgeWatch(options) {
  const statusPath = options.statusPath;
  const eventsPath = options.eventsPath || deriveEventsPath(statusPath);
  const maxEvents = Number.isFinite(options.maxEvents) ? options.maxEvents : 500;
  const now = typeof options.now === 'function' ? options.now : Date.now;
  const log = typeof options.log === 'function' ? options.log : () => {};

  const state = {
    state: null,
    state_at: null,
    permit_join: null,
    permit_join_end: null,
    coordinator_ieee: null,
    channel: null,
    pan_id: null,
    z2m_version: null,
    last_event_at: null,
    last_event: null,
    events_count: 0,
    updated_at: null,
  };

  function iso(ms) {
    return new Date(ms).toISOString();
  }

  function writeStatus() {
    if (!statusPath) return;
    const dir = path.dirname(statusPath);
    fs.mkdirSync(dir, { recursive: true, mode: 0o700 });
    const payload = { ...state, updated_at: iso(now()) };
    const tmp = path.join(dir, `.bridge-watch-${process.pid}-${Date.now()}.tmp`);
    fs.writeFileSync(tmp, JSON.stringify(payload, null, 2), { mode: 0o600 });
    fs.renameSync(tmp, statusPath);
  }

  function trimEvents() {
    try {
      if (!fs.existsSync(eventsPath)) return;
      const stat = fs.statSync(eventsPath);
      if (stat.size < 1048576) return;
      const lines = fs.readFileSync(eventsPath, 'utf8').split('\n').filter((l) => l.trim() !== '');
      const keep = lines.slice(-Math.max(1, Math.floor(maxEvents / 2)));
      fs.writeFileSync(eventsPath, keep.join('\n') + '\n', { mode: 0o600 });
    } catch (err) {
      log(`bridge events trim failed: ${err.message}`);
    }
  }

  function appendEvent(entry) {
    try {
      fs.mkdirSync(path.dirname(eventsPath), { recursive: true, mode: 0o700 });
      fs.appendFileSync(eventsPath, JSON.stringify(entry) + '\n', { mode: 0o600 });
      state.events_count += 1;
      trimEvents();
    } catch (err) {
      log(`bridge event write failed: ${err.message}`);
    }
  }

  /**
   * @param {string} topic topic completo recibido del broker
   * @param {Buffer|string} payload
   * @param {string} prefix prefijo configurado (p. ej. zigbee2mqtt)
   * @returns {boolean} true si el topic era un topic de bridge conocido
   */
  function observe(topic, payload, prefix) {
    const base = String(topic || '');
    const root = String(prefix || 'zigbee2mqtt').replace(/\/+$/, '');
    const suffix = base.startsWith(`${root}/`) ? base.slice(root.length + 1) : base;
    if (!BRIDGE_TOPICS.has(suffix)) return false;

    const parsed = parsePayload(payload);
    const at = now();

    if (suffix === 'bridge/state') {
      const value = typeof parsed === 'object' && parsed !== null
        ? parsed.state
        : parsed;
      state.state = typeof value === 'string' ? value.trim().toLowerCase() : null;
      state.state_at = iso(at);
    } else if (suffix === 'bridge/info' && typeof parsed === 'object' && parsed !== null) {
      if (typeof parsed.permit_join === 'boolean') {
        state.permit_join = parsed.permit_join;
      }
      if (typeof parsed.permit_join_timeout === 'number') {
        state.permit_join_end = iso(at + parsed.permit_join_timeout * 1000);
      } else if (parsed.permit_join === false) {
        state.permit_join_end = null;
      }
      const coordinator = parsed.coordinator;
      if (coordinator && typeof coordinator === 'object' && coordinator.ieee_address) {
        state.coordinator_ieee = String(coordinator.ieee_address).toLowerCase();
      }
      const network = parsed.network;
      if (network && typeof network === 'object') {
        if (network.channel !== undefined) state.channel = Number(network.channel) || null;
        if (network.pan_id !== undefined) state.pan_id = Number(network.pan_id) || null;
      }
      if (parsed.version !== undefined) state.z2m_version = String(parsed.version);
    } else if (suffix === 'bridge/event' && typeof parsed === 'object' && parsed !== null) {
      const type = String(parsed.type || 'event');
      const data = parsed.data && typeof parsed.data === 'object' ? parsed.data : {};
      const ieee = data.ieee_address ? String(data.ieee_address).toLowerCase() : null;
      const entry = {
        ms: at,
        at: iso(at),
        type,
        ieee,
        status: data.status !== undefined ? String(data.status) : null,
        friendly_name: data.friendly_name ? String(data.friendly_name) : null,
      };
      state.last_event_at = iso(at);
      state.last_event = { type, ieee, status: entry.status };
      appendEvent(entry);
      // Un `device_interview` con status "started" o "successful" indica que el
      // dispositivo está apareciendo en esta antena.
      writeStatus();
      return true;
    }

    writeStatus();
    return true;
  }

  function snapshot() {
    return { ...state };
  }

  return { observe, snapshot, eventsPath, statusPath, deriveEventsPath };
}

module.exports = { createBridgeWatch, deriveEventsPath, parsePayload, BRIDGE_TOPICS };

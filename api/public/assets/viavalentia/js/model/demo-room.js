/**
 * demo-room.js — habitación de demostración sin efectos reales (F149.1 / RF-595, RF-596).
 *
 * `?demo=320` superpone a la habitación 320 una vista **ocupada, iluminada y
 * operable** construida sobre el contrato real de `MapRoomView`. No escribe en
 * la base de datos, no llama a la API de control y no altera el estado real:
 * todas las mutaciones son copias locales que el consumidor guarda en memoria.
 *
 * Solo se acepta el código exacto `320`. Cualquier otra variante desactiva la
 * demo (mejor no demostrar nada que demostrar de más).
 *
 * UMD: `window.VVDemoRoom` / `module.exports`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVDemoRoom = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var DEMO_ROOM = '320';
  var DEMO_FLOOR = 3;

  function parse(search) {
    var params;
    try {
      params = new URLSearchParams(search || '');
    } catch (e) {
      return { enabled: false, roomCode: null };
    }
    if (!params.has('demo')) return { enabled: false, roomCode: null };
    // Un valor duplicado es ambiguo: se desactiva en lugar de adivinar.
    if (params.getAll('demo').length !== 1) return { enabled: false, roomCode: null };
    var value = String(params.get('demo') || '').trim();
    if (value !== DEMO_ROOM) return { enabled: false, roomCode: null };
    return { enabled: true, roomCode: DEMO_ROOM };
  }

  function findAssignment(assignments, code) {
    var list = assignments || [];
    for (var i = 0; i < list.length; i++) {
      var a = list[i];
      if (!a) continue;
      if (String(a.kind || '').toUpperCase() !== 'ROOM') continue;
      if (String(a.room_code) === String(code)) return a;
    }
    return null;
  }

  /** La posición real de la sala demo (nunca se inventa un `room_id`). */
  function assignmentFor(assignments, code) {
    return findAssignment(assignments, code || DEMO_ROOM);
  }

  function isoNow(now) {
    return new Date(now === undefined ? Date.now() : Number(now)).toISOString();
  }

  /**
   * Superpone el estado demo a la vista real de la sala.
   * @param {object} base MapRoomView real (puede ser null)
   * @param {object} assignment asignación `ROOM` del layout
   * @param {number} [now]
   */
  function createView(base, assignment, now) {
    var at = now === undefined ? Date.now() : Number(now);
    var b = base || {};
    var a = assignment || {};
    return Object.assign({}, b, {
      room_id: a.room_id !== undefined && a.room_id !== null ? Number(a.room_id) : (b.room_id || null),
      code: DEMO_ROOM,
      floor: DEMO_FLOOR,
      slot_key: a.slot_key || b.slot_key || null,
      status: 'OCCUPIED',
      device_state: 'OK',
      capabilities: { lock: true, light: true, door: true, presence: true, camera: true },
      live: Object.assign({}, b.live || {}, {
        door_state: 'CLOSED',
        presence_state: 'PRESENT',
        door_stale: false,
        presence_stale: false,
        last_open_at: null,
        last_close_at: isoNow(at),
      }),
      occupancy: {
        state: 'OCCUPIED',
        since: isoNow(at),
        deadline_at: null,
        light_desired: 'ON',
      },
      light: {
        installed: true,
        state: 'ON',
        state_at: isoNow(at),
        confirmed: true,
        pending_confirmation: false,
        unreachable: false,
        last_command: 'ON',
        last_error: null,
      },
      stay: { guest_inside: true, demo: true },
      reservation: {
        active: true,
        status: 'DEMO',
        guest_name: 'Habitación de demostración',
        reserved_at: isoNow(at),
      },
      anomalies_open: 0,
      last_access: null,
      demo: {
        enabled: true,
        label: 'Vista de demostración',
        realAssignment: Boolean(a.room_id),
      },
    });
  }

  /** Copia con el estado de luz pedido (solo memoria). */
  function applyLight(view, state, now) {
    var next = String(state || '').toUpperCase() === 'ON' ? 'ON' : 'OFF';
    var v = Object.assign({}, view || {});
    v.light = Object.assign({}, v.light || {}, {
      installed: true,
      state: next,
      state_at: isoNow(now),
      confirmed: true,
      pending_confirmation: false,
      last_command: next,
    });
    if (v.occupancy) v.occupancy = Object.assign({}, v.occupancy, { light_desired: next });
    return v;
  }

  /** Copia con la puerta abierta o cerrada (pulso local). */
  function applyDoor(view, open, now) {
    var at = now === undefined ? Date.now() : Number(now);
    var v = Object.assign({}, view || {});
    v.live = Object.assign({}, v.live || {});
    if (open) {
      v.live.door_state = 'OPEN';
      v.live.last_open_at = isoNow(at);
    } else {
      v.live.door_state = 'CLOSED';
      v.live.last_close_at = isoNow(at);
      v.live.last_open_at = null;
    }
    return v;
  }

  /** Cronología mínima para el histórico demo (sin datos personales). */
  function events(now) {
    var at = now === undefined ? Date.now() : Number(now);
    return {
      items: [
        { category: 'demo', type: 'ENTRY', occurred_at: isoNow(at - 3600000) },
        { category: 'demo', type: 'LIGHT_ON', occurred_at: isoNow(at - 3500000) },
      ],
    };
  }

  /**
   * Ocupaciones de la demo (F149.11): misma forma que el servidor y el mismo
   * filtrado por periodo, para poder probar «Hoy / 7 días / 30 días / Todas»
   * sin red. `query` acepta `from`/`to` en `YYYY-MM-DD`.
   */
  function occupations(now, query) {
    var at = now === undefined ? Date.now() : Number(now);
    var q = query || {};
    var day = 86400000;
    var items = [
      {
        id: 'demo-320',
        status: 'OCCUPIED',
        status_label: 'Ocupada',
        origin: 'CREDENTIAL',
        opened_at: isoNow(at - 3600000),
        closed_at: null,
        open: true,
        duration_seconds: 3600,
        participants: [{ display_label: 'Demostración', participant_type: 'worker' }],
        video: { state: 'SAVED', clips: 1, saved: 1 },
        attention: [],
      },
      {
        id: 'demo-320-2',
        status: 'COMPLETED',
        status_label: 'Completada',
        origin: 'CREDENTIAL',
        opened_at: isoNow(at - day * 2),
        closed_at: isoNow(at - day * 2 + 2700000),
        open: false,
        duration_seconds: 2700,
        participants: [{ display_label: 'Demostración', participant_type: 'worker' }],
        video: { state: 'SAVED', clips: 1, saved: 1 },
        attention: [],
      },
      {
        id: 'demo-320-3',
        status: 'COMPLETED',
        status_label: 'Completada',
        origin: 'SENSORS',
        opened_at: isoNow(at - day * 21),
        closed_at: isoNow(at - day * 21 + 600000),
        open: false,
        duration_seconds: 600,
        participants: [],
        video: { state: 'NO_CAMERA', clips: 0, saved: 0 },
        attention: ['no_camera'],
      },
    ];
    var from = localDayStart(q.from);
    var to = localDayEnd(q.to);
    var filtered = items.filter(function (item) {
      var opened = Date.parse(item.opened_at);
      if (!isFinite(opened)) return true;
      if (from !== null && opened < from) return false;
      if (to !== null && opened > to) return false;
      if (q.status && item.status !== q.status) return false;
      if (q.origin && item.origin !== q.origin) return false;
      if (q.with_video && !(item.video && item.video.saved > 0)) return false;
      return true;
    });
    return { items: filtered, next_cursor: null };
  }

  /** `YYYY-MM-DD` → 00:00 local; `null` si no es una fecha válida. */
  function localDayStart(value) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || ''));
    if (!m) return null;
    return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), 0, 0, 0, 0).getTime();
  }

  /** `YYYY-MM-DD` → 23:59:59.999 local; `null` si no es una fecha válida. */
  function localDayEnd(value) {
    var start = localDayStart(value);
    return start === null ? null : start + 86399999;
  }

  return {
    DEMO_ROOM: DEMO_ROOM,
    DEMO_FLOOR: DEMO_FLOOR,
    parse: parse,
    assignmentFor: assignmentFor,
    createView: createView,
    applyLight: applyLight,
    applyDoor: applyDoor,
    events: events,
    occupations: occupations,
  };
});

/**
 * replay-view.js — F178: parches de estado para el modo Reproducir.
 *
 * Funciones **puras** (testeables con node) que aplican los eventos que devuelve
 * `/api/v1/map/replay` a la vista de una sala, con la misma forma que
 * `MapRoomViewBuilder`. El cliente reutiliza `VVRoomVisual.derive()` sin
 * cambios: la reproducción es solo otra fuente de vistas.
 *
 * UMD: `window.VVReplayView` / `module.exports`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVReplayView = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  function clone(view) {
    return JSON.parse(JSON.stringify(view));
  }

  function applyEvent(view, ev) {
    if (!view || !ev) return view;
    const data = ev.data || {};
    const at = ev.t;
    switch (ev.type) {
      case 'door':
        view.live = view.live || {};
        view.live.door_state = data.value === 'OPEN' ? 'OPEN' : 'CLOSED';
        if (data.value === 'OPEN') view.live.last_open_at = at;
        else view.live.last_close_at = at;
        break;
      case 'presence':
        view.live = view.live || {};
        view.live.presence_state = data.value === 'PRESENT' ? 'PRESENT' : 'ABSENT';
        if (data.value === 'ABSENT') view.live.last_absent_since = at;
        break;
      case 'occupancy':
        view.live = view.live || {};
        view.live.occupancy_state = data.value;
        view.occupancy = view.occupancy || {};
        view.occupancy.state = data.value;
        break;
      case 'light':
        view.light = view.light || {};
        view.light.installed = true;
        view.light.state = data.value;
        view.light.confirmed = true;
        view.light.pending_confirmation = false;
        break;
      case 'room_status':
        view.status = data.value;
        break;
      case 'access':
        view.last_access = {
          occurred_at: at,
          result: data.result,
          kind: data.kind,
          credential: data.credential || 'QR',
        };
        if (data.result === 'FAIL') {
          view.last_denied = {
            occurred_at: at,
            reason: data.reason || null,
            credential: data.credential || 'QR',
          };
        } else if (data.kind === 'QR_VALIDATE' || data.kind === 'OPEN') {
          view.key_episode = { phase: 'pending', occurred_at: at, credential_type: data.credential || 'QR' };
        }
        break;
      case 'key':
        view.last_access = {
          occurred_at: at,
          result: data.result,
          kind: 'OPEN',
          credential: data.credential || 'NFC',
        };
        if (data.result === 'FAIL') {
          view.last_denied = { occurred_at: at, reason: null, credential: data.credential || 'NFC' };
        } else {
          view.key_episode = { phase: 'pending', occurred_at: at, credential_type: data.credential || 'NFC' };
        }
        break;
      case 'stay_entry':
        view.stay = Object.assign({}, view.stay || {}, {
          status: 'OCCUPIED', guest_inside: true, entry_confirmed_at: at,
        });
        view.occupancy = Object.assign({}, view.occupancy || {}, { state: 'OCCUPIED' });
        view.live = Object.assign({}, view.live || {}, { occupancy_state: 'OCCUPIED' });
        // El acceso ya se ha consumido: la fase de llave deja de estar pendiente.
        if ((view.key_episode || {}).phase === 'pending') {
          view.key_episode = Object.assign({}, view.key_episode, { phase: 'inside' });
        }
        break;
      case 'stay_exit':
        view.stay = Object.assign({}, view.stay || {}, { status: 'EXITED', guest_inside: false });
        view.occupancy = Object.assign({}, view.occupancy || {}, { state: 'VACANT_CONFIRMED' });
        view.live = Object.assign({}, view.live || {}, { occupancy_state: 'VACANT_CONFIRMED' });
        break;
      case 'qr_issued':
        view.qr = { status: 'SCANNABLE', valid_until: data.valid_until || null };
        break;
      case 'qr_used':
        view.qr = { status: 'IN_USE', valid_until: (view.qr || {}).valid_until || null };
        break;
      case 'qr_revoked':
        view.qr = { status: 'REVOKED', valid_until: (view.qr || {}).valid_until || null };
        break;
      case 'anomaly':
        view.anomalies_open = (view.anomalies_open || 0) + 1;
        view.anomalies = [{
          type: data.anomaly_type || '',
          severity: data.severity || 'MEDIUM',
          detected_at: at,
        }].concat(view.anomalies || []).slice(0, 10);
        break;
      default:
        break;
    }
    return view;
  }

  /** Crea el mapa `room_id → vista` en el instante inicial. */
  function initialState(rooms) {
    const map = {};
    (rooms || []).forEach((room) => {
      if (!room || room.room_id === undefined) return;
      map[room.room_id] = clone(room);
    });
    return map;
  }

  /** Aplica todos los eventos con `t <= target`. Devuelve cuántos aplicó. */
  function advance(stateMap, events, index, targetIso) {
    let i = index;
    while (i < events.length && events[i].t <= targetIso) {
      const ev = events[i];
      const view = stateMap[ev.room_id];
      if (view) applyEvent(view, ev);
      i++;
    }
    return i;
  }

  /** Reconstruye desde el inicio hasta `targetIso` (para saltar en la línea). */
  function viewAt(rooms, events, targetIso) {
    const map = initialState(rooms);
    advance(map, events, 0, targetIso);
    return map;
  }

  return { applyEvent, initialState, advance, viewAt, clone };
});

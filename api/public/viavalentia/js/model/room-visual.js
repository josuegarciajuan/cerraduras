/**
 * room-visual.js — F149 / RF-577.
 *
 * Función **pura**: (vista de sala del plano, ahora) → cómo se dibuja la sala.
 * No toca el DOM ni Three.js, y reutiliza exactamente las mismas reglas que el
 * croquis de `/dashboard`:
 *
 *   - `CroquisLogic.resolveStandardMonigote()` para los 7 estados de ocupación,
 *   - `DashboardStates.STATES` / `MONIGOTE_POS` (tabla compartida),
 *   - `Choreography.DEFAULT_EXIT_VERIFY_SECONDS` para las cuentas atrás.
 *
 * UMD: `window.VVRoomVisual` / `module.exports`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory(root);
  } else {
    root.VVRoomVisual = factory(root);
  }
})(typeof self !== 'undefined' ? self : this, function (root) {
  'use strict';

  function croquis() {
    return root.CroquisLogic || (typeof require === 'function' ? require('../../../assets/croquis-logic.js') : null);
  }

  function states() {
    return root.DashboardStates || (typeof require === 'function' ? require('../../../assets/dashboard-states.js') : null);
  }

  var DEFAULT_EXIT_VERIFY_SECONDS = 20;
  var DOOR_PULSE_MS = 1200;
  var LATCH_MS = 15000;

  function ts(value) {
    if (value === null || value === undefined || value === '') return null;
    var ms = Date.parse(String(value).replace(' ', 'T') + (String(value).endsWith('Z') ? '' : 'Z'));
    return isFinite(ms) ? ms : null;
  }

  function num(value) {
    var n = Number(value);
    return isFinite(n) ? n : null;
  }

  /** Estado del badge equivalente al del dashboard. */
  function stateNameFor(view) {
    var live = view.live || {};
    var occ = (view.occupancy || {}).state;
    var key = (view.key_episode || {}).phase;
    var stay = view.stay || null;
    var reserved = view.reservation && view.reservation.active;

    if (view.device_state === 'NO_DEVICES') return 'SIN_CONFIGURAR';
    if (view.status === 'OUT_OF_SERVICE') return 'FUERA_SERVICIO';
    if (view.status === 'CLEANING') return 'LIMPIEZA';

    // Acceso concedido reciente (QR/llave) o acceso pendiente.
    if (key === 'pending' || occ === 'ACCESS_PENDING') return 'QR_OK';

    // Verificaciones y salidas.
    if (occ === 'ENTRY_VERIFY') return 'VERIFICANDO_ENTRADA';
    if (occ === 'EXIT_VERIFY' || view.exit_deadline) return 'VERIFICANDO_PRESENCIA';
    if (occ === 'OCCUPANCY_UNCERTAIN') return 'VERIFICANDO_PRESENCIA';

    // Dentro.
    if (occ === 'OCCUPIED' || (stay && stay.guest_inside)) return 'OCUPADA';

    // Cruce.
    if (live.door_state === 'OPEN' && live.presence_state === 'PRESENT') return 'HUESPED_EN_PUERTA';

    // Alertas.
    if (view.anomalies_open > 0) return 'ANOMALIA_RP';
    if (live.door_stale === true && live.presence_stale === true) return 'SENSORES_DESCONECTADOS';

    // Libre con reserva o simplemente libre.
    if (reserved) return 'ESPERANDO_HUESPED';
    if (live.door_state === 'OPEN') return 'PUERTA_ABIERTA';
    if (live.presence_state === 'PRESENT') return 'OCUPADA';
    return 'ESPERANDO';
  }

  /** Posición del monigote, con la misma función que el dashboard. */
  function monigotePosition(view, stateName, doorOpen) {
    var c = croquis();
    var occ = (view.occupancy || {}).state;
    // Un acceso concedido (QR/llave) manda sobre la ocupación: el monigote está
    // en el lector, no "fuera", aunque la sala aún figure como vacía.
    if (stateName === 'QR_OK') return 'AT_QR';
    if (stateName === 'QR_DISPONIBLE') return 'NEAR_QR';
    if (stateName === 'QR_ESPERANDO') return 'AT_QR';
    if (c && occ) {
      var pos = c.resolveStandardMonigote(occ, doorOpen);
      if (pos) return pos;
    }
    var table = states();
    var def = table && table.STATES ? table.STATES[stateName] : null;
    return def ? def.moni : 'OUTSIDE';
  }

  /** Cara del monigote (coherente con el dashboard). */
  function faceFor(stateName, pos) {
    if (stateName === 'QR_OK' || stateName === 'QR_DISPONIBLE') return 'thumbs';
    if (stateName === 'QR_RECHAZADO') return 'denied';
    if (stateName === 'VERIFICANDO_ENTRADA' || stateName === 'VERIFICANDO_PRESENCIA') return 'question';
    if (stateName === 'HUESPED_HA_SAIDO' || pos === 'EXITING') return 'exit';
    if (pos === 'INSIDE') return 'happy';
    if (stateName === 'SIN_CONFIGURAR' || stateName === 'SENSORES_DESCONECTADOS') return 'question';
    return 'idle';
  }

  function ringFor(view, now) {
    var occ = (view.occupancy || {}).state;
    var deadline = ts((view.occupancy || {}).deadline_at || view.exit_deadline);
    switch (occ) {
      case 'ACCESS_PENDING':
        return { kind: 'pending', progress: null };
      case 'ENTRY_VERIFY':
      case 'EXIT_VERIFY': {
        var total = DEFAULT_EXIT_VERIFY_SECONDS * 1000;
        var left = deadline ? Math.max(0, deadline - now) : total;
        return { kind: 'countdown', progress: Math.min(1, Math.max(0, 1 - left / total)) };
      }
      case 'OCCUPIED':
        return { kind: 'occupied', progress: null };
      case 'OCCUPANCY_UNCERTAIN':
        return { kind: 'uncertain', progress: null };
      case 'VACANT_CONFIRMED':
      default:
        return { kind: 'none', progress: null };
    }
  }

  function countdownFor(view, now) {
    var deadline = ts(view.exit_deadline || (view.occupancy || {}).deadline_at);
    if (!deadline) return null;
    var left = Math.max(0, Math.round((deadline - now) / 1000));
    return { secondsLeft: left, expired: left === 0, kind: view.exit_deadline ? 'exit' : 'entry' };
  }

  /**
   * @param {object} view MapRoomView
   * @param {number} now epoch ms
   * @param {object} [options]
   * @returns {object} estado visual de la sala
   */
  function derive(view, now, options) {
    var opts = options || {};
    now = now || Date.now();
    view = view || {};
    var live = view.live || {};
    var light = view.light || {};
    var stateName = stateNameFor(view);

    var lastOpen = ts(live.last_open_at);
    var doorOpen = live.door_state === 'OPEN' || (lastOpen !== null && now - lastOpen < DOOR_PULSE_MS);
    var noDevices = view.device_state === 'NO_DEVICES';

    var pos = monigotePosition(view, stateName, doorOpen);
    var lastAccessAt = ts((view.last_access || {}).occurred_at);
    var latch = (view.key_episode || {}).phase === 'pending'
      || (lastAccessAt !== null && now - lastAccessAt < LATCH_MS);

    var installed = light.installed === true && !noDevices;
    var lightOn = installed && light.state === 'ON';
    var lightUnconfirmed = installed && (light.pending_confirmation === true || light.state === null);
    var lightStale = installed && !light.confirmed && !light.pending_confirmation;

    var reserved = view.reservation && view.reservation.active;

    return {
      code: view.code,
      roomId: view.room_id,
      floor: view.floor,
      slot: view.slot_key,
      stateName: stateName,
      noDevices: noDevices,
      door: {
        state: live.door_state || null,
        open: doorOpen && !noDevices,
        angle: doorOpen && !noDevices ? 80 : 0,
        latch: latch && !noDevices,
        stale: live.door_stale === true,
      },
      light: {
        installed: installed,
        on: lightOn && !noDevices,
        unconfirmed: lightUnconfirmed && !noDevices,
        stale: lightStale,
        unreachable: light.unreachable === true,
      },
      ring: noDevices ? { kind: 'none', progress: null } : ringFor(view, now),
      monigote: {
        pos: noDevices ? 'OUTSIDE' : pos,
        face: faceFor(stateName, pos),
        opacity: noDevices ? 0.25 : (stateName === 'FUERA_SERVICIO' ? 0.3 : 1),
        visible: !noDevices || Boolean(opts.showNoDevices),
      },
      badges: {
        door: live.door_stale ? 'SIN DATOS' : (live.door_state === 'OPEN' ? 'ABIERTA' : (live.door_state === 'CLOSED' ? 'CERRADA' : '—')),
        presence: live.presence_stale ? 'SIN DATOS' : (live.presence_state || '—'),
        light: !installed
          ? '—'
          : (light.confirmed === true && light.state !== null
              ? (lightOn ? 'ON' : 'OFF')
              : ((light.last_command === 'ON' ? 'ON' : (light.state === 'ON' ? 'ON' : 'OFF')) + '?')),
      },
      flags: {
        // Una sala sin dispositivos no está «sin datos»: no tiene sensores.
        stale: !noDevices && live.door_stale === true && live.presence_stale === true,
        anomaly: (view.anomalies_open || 0) > 0,
        anomalies: view.anomalies_open || 0,
        reserved: Boolean(reserved),
        guestInside: Boolean(view.stay && view.stay.guest_inside),
      },
      countdown: countdownFor(view, now),
    };
  }

  return {
    derive: derive,
    stateNameFor: stateNameFor,
    monigotePosition: monigotePosition,
    faceFor: faceFor,
    ringFor: ringFor,
    countdownFor: countdownFor,
    DOOR_PULSE_MS: DOOR_PULSE_MS,
    LATCH_MS: LATCH_MS,
    DEFAULT_EXIT_VERIFY_SECONDS: DEFAULT_EXIT_VERIFY_SECONDS,
  };
});

/**
 * room-visual.js — F149 / RF-577 · F178 efectos de habitación.
 *
 * Función **pura**: (vista de sala del plano, ahora) → cómo se dibuja la sala.
 * No toca el DOM ni Three.js, y reutiliza exactamente las mismas reglas que el
 * croquis de `/dashboard` para los 7 estados de ocupación estándar.
 *
 * F178 añade al resultado:
 *   - `slot`        UNASSIGNED | NO_DEVICES | OPERATIVE,
 *   - `figure`      NONE | AT_DOOR | THRESHOLD | INSIDE (monigote femenino, sin emojis),
 *   - `presence`    LATCHED | UNCERTAIN | NONE (aristas rojas),
 *   - `stay`        tiempo restante real (QR = primer uso + duración),
 *   - `qrToken`     QR emitido y sin usar,
 *   - `denied`      último acceso denegado con motivo legible,
 *   - `health`      dispositivos caídos y batería baja,
 *   - `anomalies`   lista abierta con nombre legible.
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
    return root.CroquisLogic || (typeof require === 'function' ? require('../../../croquis-logic.js') : null);
  }

  function states() {
    return root.DashboardStates || (typeof require === 'function' ? require('../../../dashboard-states.js') : null);
  }

  var DEFAULT_EXIT_VERIFY_SECONDS = 20;
  // Pulso del sensor (compartido con croquis/timbre): no se toca.
  var DOOR_PULSE_MS = 1200;
  // Representación: la puerta se mantiene abierta al menos este tiempo en el
  // mapa, aunque el sensor ya haya informado del cierre.
  var DOOR_VISUAL_MIN_OPEN_MS = 1500;
  var LATCH_MS = 15000;
  var KEY_PENDING_MAX_MS = 90000;
  var ACCESS_FLASH_MS = 15000;
  // F195: las aristas rojas solo parpadean en los momentos clave (entrada y
  // salida). Se acotan en el tiempo aunque el motor tarde en resolver.
  var ENTRY_VERIFY_CAP_MS = 20000;
  var VERIFY_HARD_CAP_MS = 25000;

  var ANOMALY_NAMES = {
    A1: 'Presencia sin apertura de puerta',
    A2: 'Presencia sin estancia',
    A3: 'Puerta abierta sin QR',
    A4: 'Presencia sin actividad de puerta',
    A5: 'Salida sin apertura de puerta',
    A6: 'Presencia tras la salida',
    A7: 'Puerta abierta sin presencia',
    A8: 'Sensor inestable',
  };

  var DENIED_REASONS = {
    qr_revoked: 'QR revocado',
    device_mismatch: 'Dispositivo incorrecto',
    room_cooldown: 'Espera antes de reintentar',
    key_revoked: 'Llave revocada',
    already_inside: 'Ya está dentro',
    key_room_denied: 'Llave de otra habitación',
    key_expired: 'Llave caducada',
    qr_invalid_signature: 'QR no válido',
    qr_already_used: 'QR ya usado',
    stay_wrong_state: 'Estancia no válida',
    unknown_ficha: 'Ficha desconocida',
  };

  var KIND_NAMES = {
    LOCK: 'Cerradura',
    PROXIMITY: 'Sensor de puerta',
    PRESENCE: 'Radar de presencia',
    SWITCH: 'Luz',
    SCANNER: 'Lector',
    RPI: 'Controlador',
    CAMERA: 'Cámara',
  };

  function ts(value) {
    if (value === null || value === undefined || value === '') return null;
    var s = String(value);
    var ms = Date.parse(s.replace(' ', 'T') + (s.endsWith('Z') ? '' : 'Z'));
    return isFinite(ms) ? ms : null;
  }

  function num(value) {
    var n = Number(value);
    return isFinite(n) ? n : null;
  }

  function arr(value) {
    return Array.isArray(value) ? value : [];
  }

  /**
   * F188: veredicto de ocupación calculado por el servidor
   * (`RoomOccupancyTruth`). Cuando falta, el cliente conserva el
   * comportamiento histórico para no romper vistas antiguas.
   */
  function occupancyTruth(view) {
    var t = view && view.occupancy_truth;
    return t && typeof t === 'object' && t.verdict ? t : null;
  }

  function truthVerdict(view) {
    var t = occupancyTruth(view);
    return t ? String(t.verdict) : null;
  }

  function truthBlocksOccupancy(view) {
    var verdict = truthVerdict(view);
    return verdict !== null && verdict !== 'OCCUPIED_CONFIRMED' && verdict !== 'VACANT_CONFIRMED';
  }

  /** Estado del badge equivalente al del dashboard. */
  function stateNameFor(view) {
    var live = view.live || {};
    var occ = (view.occupancy || {}).state;
    var key = (view.key_episode || {}).phase;
    var stay = view.stay || null;
    var reserved = view.reservation && view.reservation.active;

    if (view.unassigned === true) return 'SIN_ASIGNAR';
    var verdict = truthVerdict(view);
    if (verdict === 'NO_DEVICES' || view.device_state === 'NO_DEVICES') return 'SIN_CONFIGURAR';
    if (view.status === 'OUT_OF_SERVICE') return 'FUERA_SERVICIO';
    if (view.status === 'CLEANING') return 'LIMPIEZA';

    // Acceso concedido reciente (QR/llave) o acceso pendiente.
    if (key === 'pending' || occ === 'ACCESS_PENDING') return 'QR_OK';

    // F188: con evidencia contradictoria o caducada no se afirma ocupación.
    if (truthBlocksOccupancy(view)) return 'OCUPACION_SIN_CONFIRMAR';
    if (verdict === 'OCCUPIED_CONFIRMED') return 'OCUPADA';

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
    // F188: sin evidencia suficiente no se resuelve la ocupación por el estado
    // bruto del motor; se usa la posición declarada del estado visual.
    var verdict = truthVerdict(view);
    if (verdict === null || verdict === 'OCCUPIED_CONFIRMED' || verdict === 'VACANT_CONFIRMED') {
      if (c && occ) {
        var pos = c.resolveStandardMonigote(occ, doorOpen);
        if (pos) return pos;
      }
    }
    var table = states();
    var def = table && table.STATES ? table.STATES[stateName] : null;
    return def ? def.moni : 'OUTSIDE';
  }

  /**
   * F178: figura del monigote femenino.
   *   INSIDE    → dentro de la habitación con la puerta cerrada,
   *   THRESHOLD → ligeramente dentro del umbral con «?» (puerta abierta),
   *   AT_DOOR   → delante de la puerta tras leer QR o ficha,
   *   NONE      → no se dibuja.
   *
   * Con la puerta abierta nunca se afirma si la persona entra o sale: queda
   * en el umbral con un interrogante. Si la puerta se cierra y no hay
   * presencia acreditada, la figura desaparece.
   */
  function figureFor(view, now, stateName, doorOpen) {
    var occ = (view.occupancy || {}).state;
    var live = view.live || {};
    if (view.unassigned === true || view.device_state === 'NO_DEVICES') return 'NONE';
    if (view.status === 'OUT_OF_SERVICE') return 'NONE';

    var presencePresent = live.presence_state === 'PRESENT';
    var key = view.key_episode || {};
    var keyAt = ts(key.occurred_at);
    var pendingKey = key.phase === 'pending'
      && (keyAt === null || now - keyAt < KEY_PENDING_MAX_MS);
    var access = view.last_access || {};
    var accessAt = ts(access.occurred_at);
    var accessOk = access.result === 'OK' && access.kind !== 'DENIED';
    var recentAccess = accessOk && accessAt !== null && now - accessAt < ACCESS_FLASH_MS;

    // F188: el servidor decide si la evidencia basta. Sin evidencia no se
    // pinta a nadie dentro «seguro»; como mucho, umbral con «?».
    var verdict = truthVerdict(view);
    if (verdict !== null) {
      if (verdict === 'OCCUPIED_CONFIRMED') return doorOpen ? 'THRESHOLD' : 'INSIDE';
      if (verdict === 'VACANT_CONFIRMED') {
        if (pendingKey || occ === 'ACCESS_PENDING' || recentAccess) {
          return doorOpen ? 'THRESHOLD' : 'AT_DOOR';
        }
        if (!doorOpen || live.door_stale === true) return 'NONE';
        return 'THRESHOLD';
      }
      var freshDoor = doorOpen && live.door_stale !== true;
      var active = presencePresent || pendingKey || recentAccess || stateName === 'QR_OK';
      return active && freshDoor ? 'THRESHOLD' : 'NONE';
    }

    var occupied = occ === 'OCCUPIED' || (view.stay && view.stay.guest_inside === true);
    var inTransition = occ === 'DOOR_OPEN' || occ === 'ENTRY_VERIFY'
      || occ === 'EXIT_VERIFY' || occ === 'OCCUPANCY_UNCERTAIN'
      || occ === 'ACCESS_PENDING';

    // 1) Puerta abierta durante un acceso o una salida: umbral con «?».
    var activity = presencePresent || occupied || inTransition
      || pendingKey || recentAccess || stateName === 'QR_OK';
    if (doorOpen && activity) return 'THRESHOLD';

    // 2) Puerta cerrada con presencia interior acreditada: dentro.
    if (occupied) return 'INSIDE';
    if (presencePresent && (occ === 'DOOR_OPEN' || occ === 'ENTRY_VERIFY'
      || occ === 'EXIT_VERIFY' || occ === 'OCCUPANCY_UNCERTAIN')) {
      return 'INSIDE';
    }

    // 3) Acceso concedido sin puerta abierta: en el lector.
    if (pendingKey || occ === 'ACCESS_PENDING' || recentAccess) return 'AT_DOOR';
    return 'NONE';
  }

  /** Compatibilidad: cara del monigote. F178 ya no dibuja emojis. */
  function faceFor(stateName, pos) {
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
      // F178: la ocupación se cuenta con la figura dentro y las aristas rojas.
      case 'OCCUPIED':
      case 'OCCUPANCY_UNCERTAIN':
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
   * F195: momento de presencia que se representa con las aristas rojas.
   *
   * Solo dos momentos clave parpadean:
   *   - `VERIFYING_ENTRY` tras abrir la puerta, mientras se busca la presencia;
   *   - `VERIFYING_EXIT`  al cerrar, mientras se comprueba si queda alguien.
   *
   * `LATCHED` es la ocupación ya resuelta: no parpadea; el destello corto lo
   * dispara la transición en `room-lantern.js`. Un estado caducado
   * (`UNVERIFIABLE`), una incertidumbre antigua o un sensor atascado no
   * encienden nada: sin datos frescos no hay nada que averiguar.
   *
   * @returns {{kind:string, until:(number|null)}}
   */
  function presenceMomentFor(view, now) {
    now = now || Date.now();
    var live = (view || {}).live || {};
    var occ = ((view || {}).occupancy || {}).state || null;
    var unassigned = view && (view.unassigned === true
      || view.slotType === 'UNASSIGNED');
    if (unassigned || (view && view.device_state === 'NO_DEVICES')) {
      return { kind: 'NONE', until: null };
    }
    // Sin ninguna evidencia fresca no se avisa: es un problema de datos, no un
    // momento de comprobación.
    if (live.door_stale === true && live.presence_stale === true) {
      return { kind: 'NONE', until: null };
    }

    var deadline = ts(((view || {}).occupancy || {}).deadline_at || (view || {}).exit_deadline);

    if (occ === 'EXIT_VERIFY') {
      var closedAt = ts(live.last_close_at);
      var exitUntil = deadline !== null
        ? deadline
        : (closedAt !== null ? closedAt + DEFAULT_EXIT_VERIFY_SECONDS * 1000 : null);
      return { kind: 'VERIFYING_EXIT', until: capVerifyUntil(exitUntil, now) };
    }

    if (occ === 'DOOR_OPEN' || occ === 'ENTRY_VERIFY') {
      var openedAt = ts(live.last_open_at);
      var entryUntil = deadline !== null
        ? deadline
        : (openedAt !== null ? openedAt + ENTRY_VERIFY_CAP_MS : null);
      return { kind: 'VERIFYING_ENTRY', until: capVerifyUntil(entryUntil, now) };
    }

    // Ocupación ya resuelta: sin parpadeo permanente.
    if (occ === 'OCCUPIED' || truthVerdict(view) === 'OCCUPIED_CONFIRMED') {
      return { kind: 'LATCHED', until: null };
    }
    return { kind: 'NONE', until: null };
  }

  /** Techo de la ventana de parpadeo (nunca indefinida). */
  function capVerifyUntil(until, now) {
    if (until === null || until === undefined || !isFinite(until)) {
      return now + ENTRY_VERIFY_CAP_MS;
    }
    return Math.min(until, now + VERIFY_HARD_CAP_MS);
  }

  /** Compatibilidad: solo el tipo de presencia. */
  function presenceFor(view, now) {
    return presenceMomentFor(view, now).kind;
  }

  /** Tiempo restante de la estancia (fin real = validez del QR). */
  function stayFor(view, now) {
    var stay = view.stay || null;
    if (!stay) return null;
    var endsAt = ts(stay.ends_at);
    var remainingMs = endsAt !== null ? endsAt - now : null;
    return {
      endsAt: stay.ends_at || null,
      remainingMs: remainingMs,
      overstay: (stay.status === 'OVERSTAY') || (remainingMs !== null && remainingMs <= 0),
      kind: stay.kind || 'STAY',
      rentalQr: stay.kind === 'RENTAL_QR',
      // Etiqueta con el tiempo restante solo si la entrada fue por QR.
      showLabel: Boolean(remainingMs !== null && (stay.kind === 'RENTAL_QR' || stay.entry_credential === 'RESERVATION_QR')),
    };
  }

  function deniedFor(view, now) {
    var denied = view.last_denied || null;
    if (!denied || !denied.occurred_at) return null;
    var at = ts(denied.occurred_at);
    var reason = denied.reason ? String(denied.reason) : null;
    return {
      at: denied.occurred_at,
      ts: at,
      reason: reason,
      text: reason ? (DENIED_REASONS[reason] || 'Acceso denegado') : 'Acceso denegado',
      credential: denied.credential || 'QR',
      fresh: at !== null && now - at < ACCESS_FLASH_MS,
    };
  }

  function healthFor(view) {
    var devices = arr(view.devices);
    var down = [];
    var battery = [];
    devices.forEach(function (d) {
      if (!d) return;
      if (d.online === false) {
        down.push({
          kind: d.kind,
          name: KIND_NAMES[String(d.kind || '').toUpperCase()] || String(d.kind || 'Dispositivo'),
          label: d.label || null,
          lastSeenAt: d.last_seen_at || null,
          reason: d.reason || null,
        });
      }
      if (d.battery_pct !== null && d.battery_pct !== undefined && d.battery_pct <= 20) {
        battery.push({
          kind: d.kind,
          name: KIND_NAMES[String(d.kind || '').toUpperCase()] || String(d.kind || 'Dispositivo'),
          label: d.label || null,
          pct: d.battery_pct,
          critical: d.battery_pct < 10,
        });
      }
    });
    return {
      down: down,
      batteryLow: battery,
      hasDown: down.length > 0,
      hasBatteryLow: battery.length > 0,
    };
  }

  function anomaliesFor(view) {
    return arr(view.anomalies).map(function (a) {
      var type = String((a && a.type) || '');
      return {
        type: type,
        name: ANOMALY_NAMES[type] || type || 'Anomalía',
        severity: (a && a.severity) || 'MEDIUM',
        detectedAt: (a && a.detected_at) || null,
      };
    });
  }

  /**
   * @param {object} view MapRoomView
   * @param {number} now epoch ms
   * @param {object} [options] { unassigned, showNoDevices }
   * @returns {object} estado visual de la sala
   */
  function derive(view, now, options) {
    var opts = options || {};
    now = now || Date.now();
    view = view || {};
    var live = view.live || {};
    var light = view.light || {};
    // `unassigned` es una condición del cliente (hueco sin asignación), no un
    // campo del servidor: solo se activa cuando quien deriva lo pide.
    var unassigned = opts.unassigned === true;
    var noDevices = !unassigned && view.device_state === 'NO_DEVICES';
    var stateName = stateNameFor(view);

    var lastOpen = ts(live.last_open_at);
    var sensorOpen = live.door_state === 'OPEN';
    var pulse = lastOpen !== null && now - lastOpen < DOOR_VISUAL_MIN_OPEN_MS;
    var doorOpen = sensorOpen || pulse;

    var pos = unassigned ? 'OUTSIDE' : monigotePosition(view, stateName, doorOpen);
    var figure = figureFor(view, now, stateName, doorOpen);
    var lastAccessAt = ts((view.last_access || {}).occurred_at);
    var pendingFresh = (view.key_episode || {}).phase === 'pending'
      && (ts((view.key_episode || {}).occurred_at) === null
        || now - ts((view.key_episode || {}).occurred_at) < KEY_PENDING_MAX_MS);
    var accessOk = (view.last_access || {}).result === 'OK'
      && (view.last_access || {}).kind !== 'DENIED';
    var latch = !unassigned && !noDevices && (pendingFresh
      || (accessOk && lastAccessAt !== null && now - lastAccessAt < LATCH_MS));

    var installed = light.installed === true && !noDevices && !unassigned;
    var lightOn = installed && light.state === 'ON';
    var lightUnconfirmed = installed && (light.pending_confirmation === true || light.state === null);
    var lightStale = installed && !light.confirmed && !light.pending_confirmation;

    var reserved = view.reservation && view.reservation.active;
    var stay = stayFor(view, now);
    // Un hueco sin habitación no tiene dispositivos que vigilar: no se pinta
    // la nube de sensores caídos (antes salía con un «?» sin sentido).
    var health = unassigned
      ? { down: [], batteryLow: [], hasDown: false, hasBatteryLow: false }
      : healthFor(view);
    var denied = deniedFor(view, now);
    var anomalies = anomaliesFor(view);
    var presenceMoment = presenceMomentFor(view, now);
    var presenceKind = (unassigned || noDevices) ? 'NONE' : presenceMoment.kind;

    return {
      code: view.code,
      roomId: view.room_id,
      floor: view.floor,
      slot: view.slot_key,
      slotType: unassigned ? 'UNASSIGNED' : (noDevices ? 'NO_DEVICES' : 'OPERATIVE'),
      stateName: stateName,
      unassigned: unassigned,
      noDevices: noDevices,
      door: {
        state: live.door_state || null,
        open: doorOpen && !noDevices && !unassigned,
        sensorOpen: sensorOpen && !noDevices && !unassigned,
        angle: doorOpen && !noDevices && !unassigned ? 95 : 0,
        latch: latch,
        stale: live.door_stale === true,
        openedAt: live.last_open_at || null,
      },
      light: {
        installed: installed,
        on: lightOn && !noDevices && !unassigned,
        state: light.state || null,
        unconfirmed: lightUnconfirmed && !noDevices && !unassigned,
        stale: lightStale,
        unreachable: light.unreachable === true,
      },
      ring: (noDevices || unassigned) ? { kind: 'none', progress: null } : ringFor(view, now),
      figure: {
        kind: figure,
        // Posición nueva del monigote femenino (la usa la escena). `monigote.pos`
        // conserva la semántica del croquis para el resto de consumidores.
        pos: figure === 'INSIDE' ? 'INSIDE'
          : (figure === 'THRESHOLD' ? 'THRESHOLD' : (figure === 'AT_DOOR' ? 'AT_QR' : 'OUTSIDE')),
        question: figure === 'THRESHOLD',
        opacity: unassigned ? 0 : (noDevices ? 0 : (stateName === 'FUERA_SERVICIO' ? 0.3 : 1)),
        visible: figure !== 'NONE' && !unassigned && !noDevices,
      },
      monigote: {
        pos: unassigned || noDevices ? 'OUTSIDE' : pos,
        face: faceFor(stateName, pos),
        opacity: unassigned || noDevices ? 0.25 : (stateName === 'FUERA_SERVICIO' ? 0.3 : 1),
        visible: unassigned
          ? false
          : (!noDevices || Boolean(opts.showNoDevices)),
      },
      presence: {
        kind: presenceKind,
        edges: presenceKind !== 'NONE',
        // F195: fin de la ventana de parpadeo (solo estados VERIFYING_*).
        until: presenceKind === 'NONE' ? null : presenceMoment.until,
        state: (view.occupancy || {}).state || null,
      },
      occupancyTruth: occupancyTruth(view),
      stay: stay,
      qrToken: (view.qr || {}).status === 'SCANNABLE',
      qrStatus: (view.qr || {}).status || 'NONE',
      denied: denied,
      health: health,
      anomalies: anomalies,
      badges: {
        door: live.door_stale ? 'SIN DATOS' : (live.door_state === 'OPEN' ? 'ABIERTA' : (live.door_state === 'CLOSED' ? 'CERRADA' : '—')),
        presence: live.presence_stale ? 'SIN DATOS' : (live.presence_state || '—'),
        // F197: solo se rotula ON/OFF sin «?» con estado verificado. Si no,
        // se muestra el último reporte físico marcado como no confirmado.
        light: !installed
          ? '—'
          : (light.confirmed === true && light.state !== null
            ? (lightOn ? 'ON' : 'OFF')
            : ((light.reported_state === 'ON' || light.reported_state === 'OFF')
              ? (light.reported_state + '?')
              : ((light.state === 'ON' || light.state === 'OFF') ? (light.state + '?') : '—'))),
      },
      flags: {
        // Una sala sin dispositivos no está «sin datos»: no tiene sensores.
        stale: !noDevices && !unassigned && live.door_stale === true && live.presence_stale === true,
        anomaly: (view.anomalies_open || 0) > 0,
        anomalies: view.anomalies_open || 0,
        reserved: Boolean(reserved),
        guestInside: Boolean(view.stay && view.stay.guest_inside),
        presence: presenceKind !== 'NONE',
        overstay: Boolean(stay && stay.overstay),
        qrPending: (view.qr || {}).status === 'SCANNABLE',
        healthDown: health.hasDown,
        batteryLow: health.hasBatteryLow,
      },
      countdown: countdownFor(view, now),
    };
  }

  return {
    derive: derive,
    stateNameFor: stateNameFor,
    monigotePosition: monigotePosition,
    figureFor: figureFor,
    faceFor: faceFor,
    ringFor: ringFor,
    countdownFor: countdownFor,
    presenceFor: presenceFor,
    presenceMomentFor: presenceMomentFor,
    stayFor: stayFor,
    healthFor: healthFor,
    DENIED_REASONS: DENIED_REASONS,
    ANOMALY_NAMES: ANOMALY_NAMES,
    DOOR_PULSE_MS: DOOR_PULSE_MS,
    DOOR_VISUAL_MIN_OPEN_MS: DOOR_VISUAL_MIN_OPEN_MS,
    LATCH_MS: LATCH_MS,
    KEY_PENDING_MAX_MS: KEY_PENDING_MAX_MS,
    DEFAULT_EXIT_VERIFY_SECONDS: DEFAULT_EXIT_VERIFY_SECONDS,
  };
});

/**
 * radar-scope.js — F125/RF-350.
 *
 * Lógica PURA y dibujo del "Radar Studio". No lee el DOM, no hace red y no
 * depende del reloj: recibe el bloque `scope` del servidor y devuelve una vista
 * cenital honesta.
 *
 * El radar Zigbee solo informa DISTANCIA (DP 9), no ángulo. Por eso:
 *  - el círculo grande es el alcance configurado, no una detección real;
 *  - los ecos se dibujan como anillos de densidad radial, sin inventar dirección;
 *  - el último eco se marca sobre un eje de referencia, etiquetado como distancia.
 *
 * UMD: global `RadarScope` en el navegador, `module.exports` en Node.
 */
(function (root, factory) {
  'use strict';
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.RadarScope = factory();
  }
})(typeof globalThis !== 'undefined' ? globalThis : (typeof window !== 'undefined' ? window : this), function () {
  'use strict';

  var SIZE = 400;
  var CENTER = 200;
  var RADIUS = 168;
  var MAX_AXIS_M = 12;

  function num(v, fallback) {
    var n = Number(v);
    return isFinite(n) ? n : fallback;
  }

  function clamp(v, min, max) {
    return Math.max(min, Math.min(max, v));
  }

  /** Rampa de sensibilidad: azul (baja) → verde → ámbar → rojo (máxima). */
  function sensitivityColor(value) {
    var s = clamp(num(value, 7), 0, 9);
    if (s <= 2) return '#448aff';
    if (s <= 4) return '#18ffff';
    if (s <= 6) return '#00e676';
    if (s <= 8) return '#ffd740';
    return '#ff5252';
  }

  function sensitivityLabel(value) {
    var s = clamp(num(value, 7), 0, 9);
    if (s <= 2) return 'Baja';
    if (s <= 4) return 'Suave';
    if (s <= 6) return 'Normal';
    if (s <= 8) return 'Alta';
    return 'Máxima';
  }

  function formatM(v) {
    if (v === null || v === undefined || v === '') return '—';
    var n = Number(v);
    return isFinite(n) ? n.toFixed(2) + ' m' : '—';
  }

  function scaleFor(scope) {
    var axes = (scope && scope.axes) || {};
    return clamp(num(axes.max_m, 2), 1.5, MAX_AXIS_M);
  }

  function pxPerM(scope) {
    return RADIUS / scaleFor(scope);
  }

  function presenceVisual(scope) {
    var raw = (scope && scope.raw) || {};
    var stats = (scope && scope.stats) || {};
    var state = String(raw.state || 'UNKNOWN').toUpperCase();
    if (raw.stale) {
      return { state: 'STALE', label: 'SIN DATOS', tone: 'bad', motion: false };
    }
    if (state === 'PRESENT') {
      return { state: 'PRESENT', label: 'PRESENTE', tone: 'ok', motion: true };
    }
    if (stats.motion_recent) {
      return { state: 'MOTION', label: 'MOVIMIENTO sin presencia', tone: 'warn', motion: true };
    }
    if (state === 'ABSENT') {
      return { state: 'ABSENT', label: 'AUSENTE', tone: 'dim', motion: false };
    }
    return { state: 'UNKNOWN', label: 'SIN DATOS', tone: 'warn', motion: false };
  }

  /**
   * F125.1.6/F125.1.7: distancia positiva que puede considerarse ACTUAL.
   *
   * La edad es obligatoria: `target_distance` viaja en cada república de
   * Zigbee2MQTT, así que una distancia sin hora propia no demuestra nada. Si el
   * servidor envía `distance_evidence`, sólo se acepta cuando `fresh === true`.
   */
  function evidenceOf(scope) {
    var ev = scope && scope.distance_evidence;
    return ev && typeof ev === 'object' ? ev : null;
  }

  function freshDistance(scope) {
    if (!scope) return null;
    var maxAge = Number(scope.stale_seconds);
    if (!isFinite(maxAge) || maxAge <= 0) maxAge = 30;
    function accept(value, age) {
      var d = Number(value);
      if (!isFinite(d) || d <= 0) return null;
      var a = Number(age);
      if (!isFinite(a) || a < 0 || a > maxAge) return null;
      return { value: d, ageSeconds: a };
    }
    var evidence = evidenceOf(scope);
    if (evidence) {
      if (evidence.fresh !== true) return null;
      return accept(evidence.distance_m, evidence.age_seconds);
    }
    var direct = accept(scope.last_distance, scope.last_distance_age_s);
    if (direct) return direct;
    var stats = scope.stats || {};
    var fromStats = accept(stats.last_distance, stats.last_distance_age_s);
    if (fromStats) return fromStats;
    var series = scope.series || [];
    for (var i = series.length - 1; i >= 0; i--) {
      var point = series[i] || {};
      var fromSeries = accept(point.distance_m, point.age_s);
      if (fromSeries) return fromSeries;
    }
    return null;
  }

  /**
   * F130: evaluación de alcance de la última decisión operativa. El eco bruto
   * puede quedar fuera del máximo, pero la presencia solo se acredita dentro.
   */
  /** F142.2: zona del último eco según la evaluación única del radar. */
  function zoneOf(scope) {
    if (!scope) return null;
    var a = scope.assessment || {};
    if (a.zone) return String(a.zone).toLowerCase();
    var radar = scope.radar || {};
    // F142.4: el servidor publica la zona en `radar.zone`; antes no se leía y
    // el banner nunca sabía que el eco estaba fuera de la zona calibrada.
    if (radar.zone) return String(radar.zone).toLowerCase();
    if (radar.assessment && radar.assessment.zone) return String(radar.assessment.zone).toLowerCase();
    return null;
  }

  /**
   * F142.4: veredicto ÚNICO de zona para el banner. Orden de autoridad:
   *   1. Mediana del servidor (misma regla que motor y resolutor de plazos).
   *   2. Distancia actual frente al alcance calibrado ESTRICTO (sin tolerancia).
   *   3. Zona publicada por el servidor (`border` también es fuera de zona).
   * Devuelve 'outside', 'inside' o null (sin evidencia de distancia).
   */
  function zoneVerdict(scope, lastDistance, maxRange) {
    // Invariante visual: la misma distancia que se imprime en el banner manda
    // sobre cualquier resumen histórico. Nunca se puede mostrar «TE DETECTA»
    // junto a una distancia superior al alcance calibrado.
    if (lastDistance != null && maxRange != null) {
      return Math.round(lastDistance * 100) > Math.round(maxRange * 100) ? 'outside' : 'inside';
    }
    var buffer = (scope && scope.buffer) || {};
    var cons = buffer.consistency || null;
    if (cons && cons.authority === 'absent' && cons.median_distance_m != null) {
      if (cons.median_outside === true) return 'outside';
      var md = Number(cons.median_distance_m);
      if (isFinite(md) && maxRange != null && Math.round(md * 100) <= Math.round(maxRange * 100)) return 'inside';
    }
    var zone = zoneOf(scope);
    if (zone === 'outside' || zone === 'border') return 'outside';
    if (zone === 'inside') return 'inside';
    return null;
  }

  /** F142.2: alcance máximo configurado, tal como lo ve el servidor. */
  function rangeMaxOf(scope) {
    if (!scope) return null;
    var settings = scope.settings || {};
    if (settings.maximum_range != null) {
      var s = Number(settings.maximum_range);
      return isFinite(s) ? s : null;
    }
    var buffer = scope.buffer || {};
    if (buffer.maximum_range_m != null) {
      var b = Number(buffer.maximum_range_m);
      return isFinite(b) ? b : null;
    }
    return null;
  }

  function rangeEvaluation(scope) {
    if (!scope) return null;
    if (scope.range_evaluation && typeof scope.range_evaluation === 'object') return scope.range_evaluation;
    if (scope.range_gate && typeof scope.range_gate === 'object') return scope.range_gate;
    var decision = scope.presence_decision || {};
    return decision.range_gate && typeof decision.range_gate === 'object' ? decision.range_gate : null;
  }

  /**
   * F132: normaliza el resultado operativo final. Acepta payloads nuevos
   * (`outcome`) y antiguos (`apply` + `discard_reason`).
   */
  function outcomeOf(decision) {
    if (!decision) return null;
    var outcome = String(decision.outcome || '').toLowerCase();
    if (outcome) return outcome;
    if (decision.apply === true) return 'applied';
    var reason = String(decision.discard_reason || '');
    if (reason === 'candidate_absent') return 'pending_absent';
    if (reason === 'entry_pending') return 'pending_present';
    if (reason === '' || reason === 'noop' || reason === 'refresh'
        || reason === 'duplicate' || reason === 'stale') return 'noop';
    return 'blocked';
  }

  /** Explicación humana del motivo operativo; el código queda en diagnóstico. */
  function reasonText(reason) {
    switch (String(reason || '')) {
      case 'no_context':
        return 'La política de esta habitación no permite aplicar la presencia.';
      case 'uncorroborated':
        return 'Falta corroboración física (puerta o cámara).';
      case 'candidate':
        return 'Esperando evidencia suficiente para confirmar la presencia.';
      case 'entry_pending':
        return 'La detección se está confirmando antes de aplicarla.';
      case 'candidate_absent':
        return 'La ausencia se está confirmando; no se ha cerrado la presencia.';
      case 'range_unverified':
      case 'no_dp9':
        return 'Aún no hay una distancia válida para este episodio.';
      case 'zero_dp9':
        return 'La distancia llegó a cero; se espera una lectura válida.';
      case 'dp1_without_dp9_door_corroborated':
        return 'La puerta abierta corrobora la presencia; el radar no envía distancia.';
      case 'dp1_without_distance':
        return 'Presencia por DP1; el radar no envía una distancia utilizable.';
      case 'config_mismatch':
        return 'La distancia no corresponde a la configuración actual del radar.';
      case 'evidence_outside_episode':
        return 'La distancia disponible es anterior a este episodio.';
      case 'cached_evidence':
        return 'La distancia es una lectura ya utilizada; se espera una nueva.';
      case 'range_exceeded':
      case 'distance_above_maximum_range':
        return 'El eco supera el alcance operativo configurado; no cuenta como presencia interior.';
      default:
        return 'La decisión operativa no se aplicó.';
    }
  }

  function pendingHint(decision) {
    var pending = decision && decision.pending;
    if (!pending || !pending.due_at) return '';
    var due = Date.parse(String(pending.due_at).replace(' ', 'T') + 'Z');
    if (!isFinite(due)) return '';
    var seconds = Math.max(0, Math.ceil((due - Date.now()) / 1000));
    return seconds > 0 ? ' Listo en ~' + seconds + ' s.' : '';
  }

  /**
   * F134: el pipeline Zigbee puede estar parado aunque el sensor siga
   * conectado. En ese caso no se puede concluir "sensor desconectado".
   */
  function pipelineDown(scope) {
    var pipeline = scope && scope.pipeline;
    if (!pipeline || pipeline.enabled !== true) return false;
    if (pipeline.healthy === false) return true;
    var state = String(pipeline.state || '').toLowerCase();
    return state === 'stopped' || state === 'disconnected'
      || state === 'stale' || state === 'unknown';
  }

  function decisionAgeSeconds(scope, decision) {
    if (!decision) return null;
    if (decision.age_seconds != null) {
      var direct = Number(decision.age_seconds);
      if (isFinite(direct) && direct >= 0) return direct;
    }
    var raw = decision.decided_at || decision.event_at;
    if (!raw) return null;
    var normalized = String(raw).trim().replace(' ', 'T');
    if (!/[zZ]$|[+-]\d\d:?\d\d$/.test(normalized)) normalized += 'Z';
    var ts = Date.parse(normalized);
    if (!isFinite(ts)) return null;
    var now = scope && scope.server_ts ? Date.parse(scope.server_ts) : Date.now();
    if (!isFinite(now)) now = Date.now();
    return Math.max(0, (now - ts) / 1000);
  }

  /**
   * F135: el banner principal representa SOLO la detección del sensor.
   * La política operativa (aplicada/bloqueada/alcance) vive en
   * operationalModel() y no debe hacer parpadear el color de este banner.
   */
  function detectionModel(scope) {
    var visual = presenceVisual(scope);
    var raw = (scope && scope.raw) || {};
    var stats = (scope && scope.stats) || {};
    var age = raw.age_seconds != null
      ? Number(raw.age_seconds)
      : (stats.last_age_s != null ? Number(stats.last_age_s) : null);
    var distance = freshDistance(scope);
    var lastDistance = distance ? distance.value : null;
    var distanceAge = distance ? distance.ageSeconds : null;
    var distanceText = lastDistance != null
      ? 'distancia ' + lastDistance.toFixed(2) + ' m'
        + (distanceAge != null && distanceAge >= 5 ? ' · hace ' + Math.round(distanceAge) + ' s' : '')
      : 'distancia no disponible';

    // F142.2: el banner es la señal del SENSOR. Si el eco está fuera de la zona
    // configurada se dice explícitamente; la decisión operativa va en el badge.
    var maxRange = rangeMaxOf(scope);
    var zone = zoneVerdict(scope, lastDistance, maxRange);
    if (zone === 'outside' && lastDistance != null) {
      distanceText = 'FUERA DE LA ZONA · ' + lastDistance.toFixed(2) + ' m'
        + (maxRange != null ? ' (zona ' + maxRange.toFixed(2) + ' m)' : '')
        + (distanceAge != null && distanceAge >= 5 ? ' · hace ' + Math.round(distanceAge) + ' s' : '');
    } else if (zone === 'border' && lastDistance != null) {
      distanceText = 'en el límite · ' + lastDistance.toFixed(2) + ' m'
        + (maxRange != null ? ' (zona ' + maxRange.toFixed(2) + ' m)' : '');
    }

    if (visual.state === 'STALE' || raw.stale === true) {
      if (pipelineDown(scope)) {
        return {
          state: 'PIPELINE_DOWN', tone: 'warn', icon: '⇄',
          title: 'INGESTA ZIGBEE DETENIDA',
          subtitle: 'El sensor puede estar conectado; no llegan reportes al sistema.',
          ageSeconds: age, lastDistance: lastDistance
        };
      }
      return {
        state: 'NO_DATA', tone: 'dim', icon: '…', title: 'RADAR SIN REPORTES',
        subtitle: 'El radar no envía reportes recientes.',
        ageSeconds: age, lastDistance: lastDistance
      };
    }
    if (visual.state === 'PRESENT') {
      // F142.3: si la distancia está fuera de la zona configurada no se pinta
      // como detección válida. El sensor detecta algo, pero no dentro del área.
      var outside = zone === 'outside';
      return {
        state: 'PRESENT',
        tone: outside ? 'warn' : 'ok',
        icon: outside ? '⊘' : '✓',
        title: outside ? 'DETECTA FUERA DE ZONA' : 'TE DETECTA',
        subtitle: (outside
          ? 'El radar ve un objetivo, pero no cuenta como presencia · '
            + (lastDistance != null ? distanceText : 'mediana fuera de la zona calibrada')
          : 'Presencia detectada · ' + distanceText),
        ageSeconds: age, lastDistance: lastDistance
      };
    }
    if (visual.state === 'MOTION') {
      // F125.1.7: un eco DP9 no confirma presencia. El texto dice la edad real
      // del último eco y nunca presenta una medición vieja como actual.
      var motionSubtitle;
      if (lastDistance != null) {
        motionSubtitle = 'Último eco a ' + lastDistance.toFixed(2) + ' m'
          + (distanceAge != null ? ' hace ' + Math.round(distanceAge) + ' s' : '')
          + '; el radar no confirma presencia.';
      } else {
        motionSubtitle = 'Hay ecos recientes, pero el radar no confirma presencia.';
      }
      return {
        state: 'MOTION', tone: 'warn', icon: '≈', title: 'ECO RECIENTE SIN PRESENCIA',
        subtitle: motionSubtitle,
        ageSeconds: age, lastDistance: lastDistance
      };
    }
    if (visual.state === 'ABSENT') {
      return {
        state: 'ABSENT', tone: 'bad', icon: '✕', title: 'NO TE DETECTA',
        subtitle: 'Sin presencia ni movimiento reciente.',
        ageSeconds: age, lastDistance: lastDistance
      };
    }
    return {
      state: 'NO_DATA', tone: 'dim', icon: '…', title: 'SIN DATOS',
      subtitle: 'Esperando al radar…',
      ageSeconds: age, lastDistance: lastDistance
    };
  }

  /**
   * F135: modelo separado de la aplicación operativa. Explica qué hizo el
   * sistema con la detección sin alterar el banner del sensor.
   */
  function operationalModel(scope) {
    var decision = (scope && scope.presence_decision) || null;
    var gate = rangeEvaluation(scope);
    if (!decision && !gate) {
      return {
        state: 'NONE', tone: 'dim', title: 'SIN DECISIÓN',
        detail: 'El radar aún no ha publicado una decisión operativa.'
      };
    }
    var outcome = outcomeOf(decision);
    var effective = String((decision && decision.effective_presence) || '').toUpperCase();
    var applied = !!(decision && decision.apply === true);
    var reason = (decision && (decision.outcome_reason || decision.discard_reason))
      || (gate && gate.reason) || '';
    var gateStatus = gate && gate.status ? String(gate.status) : '';
    var age = scope && scope.decision_age_seconds != null
      ? Number(scope.decision_age_seconds)
      : decisionAgeSeconds(scope, decision);
    var staleLimit = Number((scope && scope.stale_seconds) || 30);
    if (age != null && isFinite(age) && age > staleLimit) {
      return {
        state: 'STALE', tone: 'dim', title: 'SIN DECISIÓN RECIENTE',
        detail: 'La última decisión operativa es antigua; el radar no reporta.',
        ageSeconds: age
      };
    }

    if (applied || outcome === 'applied'
        || (effective === 'PRESENT' && outcome === 'maintained')) {
      return {
        state: 'APPLIED', tone: 'ok', title: 'APLICADA',
        detail: effective === 'PRESENT'
          ? 'Presencia aplicada a la sesión.'
          : 'Decisión aplicada.',
        ageSeconds: age
      };
    }
    if (outcome === 'blocked' || reason === 'no_context' || reason === 'uncorroborated') {
      return {
        state: 'BLOCKED', tone: 'warn', title: 'BLOQUEADA POR POLÍTICA',
        detail: reasonText(reason),
        ageSeconds: age
      };
    }
    if (gateStatus === 'unverified' || outcome === 'unverified') {
      return {
        state: 'UNVERIFIED', tone: 'warn', title: 'COMPROBANDO ALCANCE',
        detail: reasonText(reason),
        ageSeconds: age
      };
    }
    if (gateStatus === 'out_of_range' || outcome === 'out_of_range') {
      return {
        state: 'OUT_OF_RANGE', tone: 'bad', title: 'FUERA DE ALCANCE',
        detail: reasonText(reason || 'range_exceeded'),
        ageSeconds: age
      };
    }
    if (effective === 'ABSENT' && outcome === 'maintained') {
      return {
        state: 'ABSENT', tone: 'dim', title: 'AUSENCIA MANTENIDA',
        detail: 'La sesión sigue en ausencia.',
        ageSeconds: age
      };
    }
    return {
      state: 'PENDING', tone: 'dim', title: 'NO APLICADA',
      detail: reasonText(reason),
      ageSeconds: age
    };
  }

  /**
   * F140: modelo de la tira del buffer de detección.
   *
   * Recibe el bloque `buffer` del servidor y un `nowMs` del cliente (corregido
   * con `server_ts`). Devuelve tramos ya recortados a la ventana con su ancho
   * en %, el % de presencia recalculado y el tono. Es puro: no lee el DOM.
   */
  function bufferModel(buffer, nowMs) {
    return timelineModel(buffer, nowMs, buffer && buffer.segments, num(buffer && buffer.window_s, 5));
  }

  /** F140: la misma tira pero sobre los últimos `history_s` (por defecto 60). */
  function bufferHistoryModel(buffer, nowMs) {
    return timelineModel(buffer, nowMs, buffer && buffer.history_segments, num(buffer && buffer.history_s, 60));
  }

  function timelineModel(buffer, nowMs, rawSegments, windowS) {
    if (!buffer) return null;
    var hasIntervals = Array.isArray(buffer.intervals);
    if (!hasIntervals && (!Array.isArray(rawSegments) || rawSegments.length === 0)) return null;
    var winS = clamp(num(windowS, 5), 1, 600);
    var windowMs = winS * 1000;
    var now = num(nowMs, num(buffer.now && buffer.now.at_ms, Date.now()));
    var from = now - windowMs;
    var lastFrame = buffer.last_frame_ms == null ? null : Number(buffer.last_frame_ms);
    if (!isFinite(lastFrame)) lastFrame = null;
    var staleMs = num(buffer.stale_ms, 30000);
    // Sin tramas no hay evidencia: todo gris. Con tramas, la validez acaba en
    // la frescura, nunca en el reloj del cliente.
    var staleUntil = lastFrame === null ? from : Math.min(now, lastFrame + staleMs);

    var source = hasIntervals ? segmentsFromIntervals(buffer, from, now, staleUntil) : rawSegments;
    var pieces = [];
    source.forEach(function (seg) {
      var s = Math.max(from, num(seg.from_ms, from));
      var rawTo = seg.to_ms == null ? now : num(seg.to_ms, now);
      var e = Math.min(now, rawTo);
      if (!(e > s)) return;
      var state = String(seg.state || 'nodata');
      if (e > staleUntil) {
        var validEnd = Math.max(s, Math.min(e, staleUntil));
        if (validEnd > s) pushPiece(pieces, s, validEnd, state);
        var tailStart = Math.max(s, staleUntil);
        if (e > tailStart) pushPiece(pieces, tailStart, e, 'nodata');
      } else {
        pushPiece(pieces, s, e, state);
      }
    });

    var presentMs = 0;
    var knownMs = 0;
    pieces = pieces.map(function (p) {
      var width = (p.to_ms - p.from_ms) / windowMs * 100;
      if (p.state === 'present') { presentMs += p.to_ms - p.from_ms; knownMs += p.to_ms - p.from_ms; }
      if (p.state === 'absent') knownMs += p.to_ms - p.from_ms;
      return {
        state: p.state,
        from_ms: p.from_ms,
        to_ms: p.to_ms,
        left_pct: clamp((p.from_ms - from) / windowMs * 100, 0, 100),
        width_pct: clamp(width, 0, 100),
        color: p.state === 'present' ? '#00e676' : p.state === 'absent' ? '#ff5252' : '#3a3a4a'
      };
    });

    var hasData = knownMs > 0;
    var pct = hasData ? Math.round(presentMs / windowMs * 100) : 0;
    var thresholds = buffer.thresholds || {};
    var probable = num(thresholds.probable_pct, 35);
    var level = String(buffer.level || 'unknown');
    var tone = !hasData ? 'dim' : pct >= probable ? 'ok' : pct > 0 ? 'warn' : 'bad';

    return {
      window_s: winS,
      from_ms: from,
      to_ms: now,
      segments: pieces,
      hasData: hasData,
      presence_pct: pct,
      thresholds: {
        probable_pct: probable,
        strong_pct: num(thresholds.strong_pct, 90),
        door_cycle_pct: num(thresholds.door_cycle_pct, 5)
      },
      level: level,
      levelLabel: bufferLevelLabel(level),
      tone: tone,
      reasons: (buffer.reasons || []).map(bufferReasonText),
      transitions: num(buffer.transitions, 0),
      episodes: num(buffer.episodes, 0),
      current_episode_s: num(buffer.now && buffer.now.current_episode_s, 0),
      distances: distancesInWindow(buffer.distances, from, now),
      out_of_range: outOfRangeModel(buffer, now),
      consistency: consistencyModel(buffer.consistency, buffer)
    };
  }

  /**
   * F142.1: política DP1/DP9 en lenguaje de operador. No depende solo del
   * color: devuelve etiqueta y explicación. `enforce` cambia la señal
   * operativa; `shadow` solo observa.
   */
  function consistencyModel(consistency, buffer) {
    if (!consistency || typeof consistency !== 'object') return null;
    var status = String(consistency.status || 'disabled');
    var mode = String(consistency.effective_mode || 'off');
    var requested = String(consistency.requested_mode || mode);
    var samples = num(consistency.sample_count, 0);
    var outside = num(consistency.outside_count, 0);
    var fraction = num(consistency.outside_fraction, 0);
    var labels = {
      disabled: 'SIN POLÍTICA',
      consistent: 'COHERENTE',
      contradicted: 'CONTRADICCIÓN SOSTENIDA',
      insufficient: 'EVIDENCIA INSUFICIENTE',
      unavailable: 'SIN DATOS'
    };
    var tones = {
      disabled: 'dim',
      consistent: 'ok',
      contradicted: mode === 'enforce' ? 'bad' : 'warn',
      insufficient: 'warn',
      unavailable: 'dim'
    };
    var enforces = mode === 'enforce' && status === 'contradicted';
    var effective = String(consistency.effective_signal || '').toUpperCase();
    var authoritativeAbsent = enforces && effective === 'ABSENT';
    var authority = String(consistency.authority || 'unknown');
    var text;
    if (authoritativeAbsent) {
      text = 'La distancia manda: al estar fuera de zona, la presencia cuenta como AUSENCIA (sin ocupar ni encender).';
    } else if (enforces) {
      text = 'La señal operativa es DESCONOCIDA: no crea ocupación ni confirma salida.';
    } else if (status === 'contradicted') {
      text = 'La política habría degradado la señal a DESCONOCIDA; todavía no gobierna la ocupación.';
    } else if (status === 'insufficient') {
      text = 'Aún no hay muestras suficientes para contrastar DP1 con la distancia.';
    } else if (status === 'unavailable') {
      text = 'El radar o su configuración no son utilizables para este contraste.';
    } else if (status === 'disabled') {
      text = 'Este radar no tiene política de consistencia activada.';
    } else {
      text = 'La presencia DP1 concuerda con la evidencia de distancia.';
    }

    return {
      status: status,
      label: labels[status] || String(status).toUpperCase(),
      tone: authoritativeAbsent ? 'bad' : (tones[status] || 'dim'),
      mode: mode,
      requested_mode: requested,
      observing: mode === 'shadow' && status === 'contradicted',
      enforces: enforces,
      authoritative_absent: authoritativeAbsent,
      authority: authority,
      authority_label: authority === 'absent' ? 'la distancia manda' : 'la distancia no decide',
      median_distance_m: consistency.median_distance_m == null
        ? null : Number(consistency.median_distance_m),
      median_outside: consistency.median_outside === true,
      sample_count: samples,
      inside_count: num(consistency.inside_count, 0),
      outside_count: outside,
      border_count: num(consistency.border_count, 0),
      outside_pct: Math.round(fraction * 100),
      window_s: num(consistency.window_s, num(buffer && buffer.window_s, 5)),
      span_s: num(consistency.span_s, 0),
      maximum_range_m: consistency.maximum_range_m == null ? null : Number(consistency.maximum_range_m),
      would_signal: consistency.would_signal || null,
      effective_signal: consistency.effective_signal || null,
      reasons: (consistency.reasons || []).map(consistencyReasonText),
      text: text
    };
  }

  function consistencyReasonText(code) {
    var map = {
      policy_disabled: 'política desactivada',
      mode_off: 'modo apagado',
      radar_not_reliable: 'radar sin datos fiables',
      dp1_not_present: 'DP1 sin presencia',
      config_key_unusable: 'configuración no utilizable',
      insufficient_samples: 'muestras insuficientes',
      few_samples: 'pocas muestras',
      short_span: 'ventana temporal corta',
      recent_inside_evidence: 'lectura interior reciente',
      outside_fraction_below_threshold: 'mayoría aún no exterior',
      sustained_outside: 'mayoría de lecturas fuera de alcance',
      dp1_present: 'DP1 presente',
      shadow_only: 'solo observación',
      enforced: 'aplicada a la ocupación',
      median_outside: 'mediana de ecos fuera de zona',
      median_guard: 'mediana de ecos dentro de la zona',
      authority_absent: 'este radar deja mandar a la distancia'
    };
    return map[String(code)] || String(code || '');
  }

  /**
   * F140: construye los tramos de una ventana a partir de los intervalos
   * crudos del servidor. Mismas reglas que `RadarEvidenceBuffer`: la frescura
   * manda y lo anterior a la primera evidencia es «sin datos».
   */
  function segmentsFromIntervals(buffer, from, to, staleUntil) {
    var intervals = (buffer.intervals || []).map(function (i) {
      return { from: num(i.from_ms, from), to: i.to_ms == null ? null : num(i.to_ms, to) };
    });
    var firstEvidence = buffer.first_evidence_ms == null
      ? (buffer.last_frame_ms == null ? null : num(buffer.last_frame_ms, from))
      : num(buffer.first_evidence_ms, from);
    var points = [from, to];
    intervals.forEach(function (i) {
      var s = Math.max(from, i.from);
      var e = Math.min(to, i.to == null ? to : i.to);
      if (e > s) { points.push(s); points.push(e); }
    });
    if (firstEvidence != null && firstEvidence > from && firstEvidence < to) points.push(firstEvidence);
    if (staleUntil > from && staleUntil < to) points.push(Math.min(to, staleUntil));
    points = points.filter(function (v, i, arr) { return arr.indexOf(v) === i; }).sort(function (a, b) { return a - b; });

    var out = [];
    for (var i = 0; i + 1 < points.length; i++) {
      var start = points[i];
      var end = points[i + 1];
      if (!(end > start)) continue;
      var mid = (start + end) / 2;
      var state = 'absent';
      if (firstEvidence == null || mid < firstEvidence || mid > staleUntil) {
        state = 'nodata';
      } else {
        var present = intervals.some(function (iv) {
          return mid >= iv.from && mid < (iv.to == null ? Infinity : iv.to);
        });
        state = present ? 'present' : 'absent';
      }
      pushPiece(out, start, end, state);
    }
    out.forEach(function (p, idx) {
      if (idx === out.length - 1 && p.to_ms === to) p.to_ms = null;
    });
    return out;
  }

  function pushPiece(pieces, fromMs, toMs, state) {
    if (!(toMs > fromMs)) return;
    var last = pieces[pieces.length - 1];
    if (last && last.state === state && last.to_ms === fromMs) {
      last.to_ms = toMs;
      return;
    }
    pieces.push({ state: state, from_ms: fromMs, to_ms: toMs });
  }

  function distancesInWindow(distances, fromMs, toMs) {
    var span = Math.max(1, toMs - fromMs);
    return (distances || []).map(function (d) {
      var at = num(d.at_ms, 0);
      return {
        at_ms: at,
        distance_m: num(d.distance_m, 0),
        zone: String(d.zone || 'unknown'),
        left_pct: clamp((at - fromMs) / span * 100, 0, 100),
        tone: d.zone === 'inside' ? 'ok' : d.zone === 'border' ? 'warn' : 'out'
      };
    }).filter(function (d) { return d.distance_m > 0; });
  }

  function bufferLevelLabel(level) {
    var l = String(level || '').toLowerCase();
    if (l === 'confirmed') return 'CONFIRMADO';
    if (l === 'probable') return 'PROBABLE';
    if (l === 'weak') return 'ESPORÁDICO';
    if (l === 'none') return 'SIN PRESENCIA';
    return 'SIN DATOS';
  }

  /** F140: motivos del assessor en castellano (el servidor manda códigos). */
  function bufferReasonText(code) {
    var map = {
      sustained: 'presencia sostenida en la ventana',
      probable_activity: 'actividad buena parte de la ventana',
      sporadic: 'presencia esporádica',
      ongoing_presence: 'presencia en curso ahora mismo',
      distance_inside: 'distancia dentro del alcance',
      distance_outside: 'distancia fuera del alcance (no cuenta como ausencia)',
      distance_unknown: 'sin distancia válida',
      distance_contradiction: 'contradicción sostenida DP1/DP9 (señal desconocida)',
      no_frames: 'sin tramas del radar'
    };
    return map[String(code)] || String(code || '');
  }

  /**
   * F140: último eco fuera del alcance configurado. Es diagnóstico: no crea
   * presencia ni ausencia. Devuelve null si no hay eco reciente.
   */
  function outOfRangeModel(buffer, nowMs) {
    var oor = buffer && buffer.out_of_range;
    if (!oor || oor.distance_m == null) return null;
    var now = num(nowMs, num(buffer.now && buffer.now.at_ms, Date.now()));
    var at = num(oor.at_ms, now);
    var age = Math.max(0, Math.round((now - at) / 1000));
    var maxRange = buffer.maximum_range_m == null ? null : Number(buffer.maximum_range_m);
    var beyond = num(oor.beyond_m, 0);
    var zone = String(oor.zone || 'outside');
    var head = zone === 'border' ? 'Eco en el borde del alcance a ' : 'Eco fuera de alcance a ';
    return {
      distance_m: num(oor.distance_m, 0),
      beyond_m: beyond,
      zone: zone,
      age_s: age,
      maximum_range_m: maxRange,
      label: head + formatM(num(oor.distance_m, 0))
        + (maxRange != null ? ' (alcance ' + formatM(maxRange) + ', +' + Math.abs(beyond).toFixed(2) + ' m)' : '')
        + ' · hace ' + age + ' s'
    };
  }

  function histogram(series, binM) {
    var bins = {};
    var max = 0;
    (series || []).forEach(function (p) {
      var d = num(p.distance_m, 0);
      if (d <= 0) return;
      var key = Math.round(d / binM) * binM;
      bins[key] = (bins[key] || 0) + 1;
      if (bins[key] > max) max = bins[key];
    });
    return { bins: bins, max: max };
  }

  function buildSvg(scope) {
    if (!scope) return '';
    var settings = scope.settings || {};
    var maxM = scaleFor(scope);
    var ppm = pxPerM(scope);
    var sens = num(settings.radar_sensitivity, 7);
    var color = sensitivityColor(sens);
    var maxRange = clamp(num(settings.maximum_range, maxM), 0.15, maxM);
    var minRange = clamp(num(settings.minimum_range, 0), 0, maxM);
    var visual = presenceVisual(scope);
    var gate = rangeEvaluation(scope);
    var currentDistance = freshDistance(scope);
    var zone = zoneVerdict(
      scope,
      currentDistance && currentDistance.value != null ? Number(currentDistance.value) : null,
      maxRange
    );
    var outside = (gate && String(gate.status) === 'out_of_range') || zone === 'outside';
    var parts = [];
    var labelEvery = maxM <= 6 ? 1 : 2;

    parts.push('<svg viewBox="0 0 400 400" role="group" aria-label="Vista cenital del radar">');
    parts.push('<rect x="0" y="0" width="400" height="400" rx="18" fill="#07070c"/>');

    // Rejilla radial cada 0,5 m.
    for (var m = 0.5; m <= maxM + 0.001; m += 0.5) {
      var r = m * ppm;
      parts.push('<circle cx="200" cy="200" r="' + r.toFixed(2) + '" fill="none" stroke="#2a2a40" stroke-width="1" stroke-dasharray="3 5"/>');
    }
    // Ejes X/Y con etiquetas en metros.
    parts.push('<line x1="' + (CENTER - RADIUS) + '" y1="200" x2="' + (CENTER + RADIUS) + '" y2="200" stroke="#66668a" stroke-width="1"/>');
    parts.push('<line x1="200" y1="' + (CENTER - RADIUS) + '" x2="200" y2="' + (CENTER + RADIUS) + '" stroke="#66668a" stroke-width="1"/>');
    for (var t = labelEvery; t <= Math.floor(maxM); t += labelEvery) {
      var off = t * ppm;
      parts.push('<text x="' + (CENTER + off).toFixed(1) + '" y="' + (CENTER - 5) + '" fill="#9a9ab0" font-size="10" text-anchor="middle">' + t + 'm</text>');
      parts.push('<text x="' + (CENTER + 6) + '" y="' + (CENTER - off + 3).toFixed(1) + '" fill="#9a9ab0" font-size="10">' + t + 'm</text>');
    }

    // Huella radial de ecos DP 9 (sin ángulo real).
    var hist = histogram(scope.series || [], 0.25);
    Object.keys(hist.bins).forEach(function (key) {
      var d = Number(key);
      if (!isFinite(d) || d <= 0 || d > maxM) return;
      var count = hist.bins[key];
      var opacity = 0.12 + 0.55 * (count / Math.max(1, hist.max));
      var ringColor = d > maxRange ? '#ff9100' : color;
      var dash = d > maxRange ? ' stroke-dasharray="4 4"' : '';
      parts.push('<circle cx="200" cy="200" r="' + (d * ppm).toFixed(2)
        + '" fill="none" stroke="' + ringColor + '" stroke-width="2" stroke-opacity="' + opacity.toFixed(2) + '"' + dash + '/>');
    });

    // Hueco del mínimo: lo que está demasiado cerca no se detecta.
    if (minRange > 0) {
      parts.push('<circle cx="200" cy="200" r="' + (minRange * ppm).toFixed(2) + '" fill="none" stroke="#ff9100" stroke-width="1.5" stroke-dasharray="5 4" opacity="0.85"/>');
    }

    // Alcance configurado (no es el borde real).
    parts.push('<circle cx="200" cy="200" r="' + (maxRange * ppm).toFixed(2) + '" fill="none" stroke="' + color
      + '" stroke-width="3" stroke-dasharray="8 5" opacity="0.95"/>');
    parts.push('<text x="12" y="24" fill="' + color + '" font-size="12" font-weight="700">Alcance ' + formatM(maxRange) + '</text>');
    parts.push('<text x="12" y="40" fill="#9a9ab0" font-size="11">Sensibilidad ' + Math.round(sens) + '/9 · ' + sensitivityLabel(sens) + '</text>');

    // Borde medido por paseo (si existe).
    var boundary = scope.boundary || {};
    if (boundary.found && boundary.distance_m != null) {
      var bd = clamp(num(boundary.distance_m, 0), 0, maxM);
      parts.push('<circle cx="200" cy="200" r="' + (bd * ppm).toFixed(2) + '" fill="none" stroke="#18ffff" stroke-width="1.5" stroke-dasharray="2 4"/>');
      parts.push('<text x="200" y="' + (CENTER - bd * ppm - 6).toFixed(1) + '" fill="#18ffff" font-size="10" text-anchor="middle">borde ' + formatM(bd) + '</text>');
    }

    // Último eco: solo distancia, sobre el eje de referencia +X.
    var series = scope.series || [];
    if (series.length) {
      var last = series[series.length - 1];
      var ld = clamp(num(last.distance_m, 0), 0, maxM);
      var lx = CENTER + ld * ppm;
      var lastOutside = ld > maxRange;
      var lastColor = lastOutside ? '#ff9100' : '#e0e0e8';
      parts.push('<circle cx="' + lx.toFixed(2) + '" cy="200" r="4" fill="' + lastColor + '"/>');
      parts.push('<line x1="200" y1="200" x2="' + lx.toFixed(2) + '" y2="200" stroke="' + lastColor + '" stroke-width="1" stroke-opacity="0.4"/>');
      parts.push('<text x="' + (lx + 6).toFixed(1) + '" y="216" fill="' + lastColor + '" font-size="10">eco ' + formatM(ld) + (lastOutside ? ' · fuera' : '') + '</text>');
    }

    // F140: eco fuera del alcance (diagnóstico, no presencia operativa).
    var oor = scope.out_of_range;
    if (oor && num(oor.distance_m, 0) > 0) {
      var od = num(oor.distance_m, 0);
      var orr = Math.min(RADIUS + 24, od * ppm);
      parts.push('<circle class="scope-out-of-range" cx="200" cy="200" r="' + orr.toFixed(2)
        + '" fill="none" stroke="#b388ff" stroke-width="2" stroke-dasharray="3 6" opacity="0.9"/>');
      parts.push('<text x="' + (CENTER + orr + 4).toFixed(1) + '" y="' + (CENTER + 16)
        + '" fill="#b388ff" font-size="10">eco fuera ' + formatM(od) + '</text>');
    }

    // Presencia: verde solo si DP 1 es PRESENT y el alcance la acredita.
    var gateBlocks = outside
      || (gate && String(gate.status) === 'unverified');
    if (visual.state === 'PRESENT' && gateBlocks) {
      var blockColor = outside ? '#ff9100' : '#8a8aa0';
      parts.push('<circle class="scope-range-blocked" cx="200" cy="200" r="' + Math.min(RADIUS, maxRange * ppm).toFixed(2)
        + '" fill="none" stroke="' + blockColor + '" stroke-width="3" stroke-dasharray="6 5" opacity="0.9"/>');
    } else if (visual.state === 'PRESENT') {
      parts.push('<circle class="scope-presence" cx="200" cy="200" r="' + (Math.min(RADIUS, maxRange * ppm + 10)).toFixed(2) + '" fill="rgba(0,230,118,0.16)"/>');
      parts.push('<circle cx="200" cy="200" r="' + Math.min(RADIUS, maxRange * ppm).toFixed(2) + '" fill="none" stroke="#00e676" stroke-width="3" opacity="0.9"/>');
    } else if (visual.state === 'MOTION') {
      parts.push('<circle class="scope-motion" cx="200" cy="200" r="' + (Math.min(RADIUS, maxRange * ppm) - 4).toFixed(2) + '" fill="none" stroke="#ff9100" stroke-width="3" opacity="0.9"/>');
    } else if (visual.state === 'ABSENT') {
      var absentR = Math.min(RADIUS, maxRange * ppm + 6);
      parts.push('<circle cx="200" cy="200" r="' + absentR.toFixed(2) + '" fill="none" stroke="#ff5252" stroke-width="2" stroke-opacity="0.35" stroke-dasharray="4 7"/>');
      parts.push('<circle cx="200" cy="200" r="18" fill="none" stroke="#ff5252" stroke-width="2" stroke-opacity="0.30"/>');
    } else if (visual.state === 'STALE' || visual.state === 'UNKNOWN') {
      var staleR = Math.min(RADIUS, maxRange * ppm + 6);
      parts.push('<circle cx="200" cy="200" r="' + staleR.toFixed(2) + '" fill="none" stroke="#8a8aa0" stroke-width="2" stroke-opacity="0.30" stroke-dasharray="4 7"/>');
      parts.push('<circle cx="200" cy="200" r="18" fill="none" stroke="#8a8aa0" stroke-width="2" stroke-opacity="0.25"/>');
    }

    // Sensor.
    parts.push('<circle cx="200" cy="200" r="13" fill="#0a0a0f" stroke="' + color + '" stroke-width="3"/>');
    parts.push('<circle cx="200" cy="200" r="4" fill="' + color + '"/>');
    parts.push('<text x="200" y="' + (CENTER + 30) + '" fill="#9a9ab0" font-size="10" text-anchor="middle">RADAR</text>');

    // Leyenda inferior.
    parts.push('<text x="12" y="378" fill="#9a9ab0" font-size="10">Anillos = densidad de ecos (distancia). El radar no informa ángulo.</text>');
    parts.push('<text x="12" y="392" fill="#9a9ab0" font-size="10">Círculo grande = alcance configurado. Borde = pérdida real de presencia.</text>');
    if (outside) {
      parts.push('<text x="12" y="364" fill="#ff9100" font-size="10">Ecos ámbar = fuera del alcance: evidencia, no presencia operativa.</text>');
    }

    parts.push('</svg>');
    return parts.join('');
  }

  return {
    SIZE: SIZE,
    CENTER: CENTER,
    RADIUS: RADIUS,
    MAX_AXIS_M: MAX_AXIS_M,
    clamp: clamp,
    num: num,
    sensitivityColor: sensitivityColor,
    sensitivityLabel: sensitivityLabel,
    formatM: formatM,
    scaleFor: scaleFor,
    pxPerM: pxPerM,
    presenceVisual: presenceVisual,
    rangeEvaluation: rangeEvaluation,
    detectionModel: detectionModel,
    zoneVerdict: zoneVerdict,
    operationalModel: operationalModel,
    outcomeOf: outcomeOf,
    reasonText: reasonText,
    bufferModel: bufferModel,
    consistencyModel: consistencyModel,
    consistencyReasonText: consistencyReasonText,
    bufferHistoryModel: bufferHistoryModel,
    bufferLevelLabel: bufferLevelLabel,
    bufferReasonText: bufferReasonText,
    outOfRangeModel: outOfRangeModel,
    histogram: histogram,
    buildSvg: buildSvg
  };
});

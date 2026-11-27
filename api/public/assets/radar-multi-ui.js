/**
 * RadarMultiUI — F181.1.
 *
 * Lógica pura (sin DOM) del Radar Studio con dos radares:
 *   - fusión del roster por `device_id` sin degradar datos del live;
 *   - selección explícita y recuperación de una selección inválida;
 *   - textos de señal, salud y decisión fusionada;
 *   - detección de respuestas tardías o de otro radar;
 *   - etiquetas de acción con la identidad del objetivo.
 *
 * Se carga como UMD para poder probarse con Node (`tests/Unit/radar-multi-ui.test.js`).
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.RadarMultiUI = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var SIGNAL_PRESENT = 'PRESENT';
  var SIGNAL_ABSENT = 'ABSENT';
  var SIGNAL_UNKNOWN = 'UNKNOWN';

  function num(value, fallback) {
    var n = Number(value);
    return isFinite(n) ? n : fallback;
  }

  function signalOf(radar) {
    var s = String((radar && radar.signal) || '').toUpperCase();
    return s === SIGNAL_PRESENT || s === SIGNAL_ABSENT ? s : SIGNAL_UNKNOWN;
  }

  function healthOf(radar) {
    var h = String((radar && radar.health) || '').toLowerCase();
    return h === '' ? 'unavailable' : h;
  }

  /** Etiqueta operativa del radar con fallback estable. */
  function deviceLabel(radar) {
    if (!radar) return 'Radar';
    var label = String(radar.label || '').trim();
    if (label !== '') return label;
    var n = num(radar.radar_number, 0);
    if (n > 0) return 'Radar ' + n;
    return 'Radar ' + num(radar.device_id, 0);
  }

  /** Etiqueta corta que nunca depende solo del número. */
  function deviceShortLabel(radar) {
    var label = deviceLabel(radar);
    var id = num(radar && radar.device_id, 0);
    return id > 0 ? label + ' · dispositivo ' + id : label;
  }

  function sortRadars(list) {
    return (Array.isArray(list) ? list.slice() : []).sort(function (a, b) {
      var na = num(a && a.radar_number, 999);
      var nb = num(b && b.radar_number, 999);
      if (na !== nb) return na - nb;
      return num(a && a.device_id, 0) - num(b && b.device_id, 0);
    });
  }

  /**
   * Fusiona el roster recibido con el ya conocido sin perder campos más ricos.
   * `live` trae más datos que `scope`; una respuesta posterior de `scope` no
   * debe degradar una tarjeta ya completa.
   */
  function mergeRoster(previous, incoming) {
    var out = {};
    var base = previous && typeof previous === 'object' ? previous : {};
    Object.keys(base).forEach(function (k) { out[k] = base[k]; });
    (Array.isArray(incoming) ? incoming : []).forEach(function (radar) {
      if (!radar) return;
      var id = num(radar.device_id, 0);
      if (id <= 0) return;
      var prev = out[id] || {};
      var merged = {};
      Object.keys(prev).forEach(function (k) { merged[k] = prev[k]; });
      Object.keys(radar).forEach(function (k) {
        var value = radar[k];
        if (value === null || value === undefined) return;
        if (typeof value === 'string' && value === '' && merged[k] !== undefined) return;
        merged[k] = value;
      });
      merged.device_id = id;
      out[id] = merged;
    });
    return out;
  }

  function rosterList(map) {
    var out = [];
    Object.keys(map || {}).forEach(function (k) { out.push(map[k]); });
    return sortRadars(out);
  }

  /**
   * Selección vigente: conserva la actual si sigue existiendo; si no, usa la de
   * la URL y, en último término, el primer radar.
   */
  function chooseSelected(list, current, fromUrl) {
    var radars = sortRadars(list);
    if (radars.length === 0) return 0;
    var ids = radars.map(function (r) { return num(r.device_id, 0); });
    var cur = num(current, 0);
    if (cur > 0 && ids.indexOf(cur) !== -1) return cur;
    var url = num(fromUrl, 0);
    if (url > 0 && ids.indexOf(url) !== -1) return url;
    return ids[0];
  }

  function signalLabel(signal) {
    switch (String(signal || '').toUpperCase()) {
      case SIGNAL_PRESENT: return { text: 'PRESENTE', tone: 'ok' };
      case SIGNAL_ABSENT: return { text: 'AUSENTE', tone: 'bad' };
      case SIGNAL_UNKNOWN: return { text: 'SIN DATOS', tone: 'dim' };
      default: return { text: 'SIN DATOS', tone: 'dim' };
    }
  }

  function healthLabel(health) {
    switch (String(health || '').toLowerCase()) {
      case 'ok': return { text: 'Salud correcta', tone: 'ok' };
      case 'stale': return { text: 'Sin datos recientes', tone: 'warn' };
      case 'unavailable': return { text: 'No disponible', tone: 'bad' };
      default: return { text: String(health || 'Sin datos'), tone: 'dim' };
    }
  }

  function ageLabel(ageSeconds) {
    if (ageSeconds === null || ageSeconds === undefined || ageSeconds === '') return 'sin reportes';
    var age = num(ageSeconds, null);
    if (age === null || age < 0) return 'sin reportes';
    if (age < 2) return 'hace 1 s';
    if (age < 60) return 'hace ' + Math.round(age) + ' s';
    return 'hace ' + Math.round(age / 60) + ' min';
  }

  /** Modelo de una tarjeta de radar. */
  function cardModel(radar, selectedId) {
    var signal = signalLabel(signalOf(radar));
    var health = healthLabel(healthOf(radar));
    var id = num(radar && radar.device_id, 0);
    return {
      device_id: id,
      title: deviceLabel(radar),
      subtitle: deviceShortLabel(radar),
      signal: signal.text,
      signal_tone: signal.tone,
      health: health.text,
      health_tone: health.tone,
      age: ageLabel(radar && radar.age_s),
      calibrated: !!(radar && radar.calibrated),
      calibration: radar && radar.calibrated ? 'Calibrado' : 'Sin calibrar',
      model: String((radar && radar.model) || ''),
      selected: id > 0 && id === num(selectedId, 0),
      selectedText: id > 0 && id === num(selectedId, 0) ? 'SELECCIONADO PARA CALIBRACIÓN' : 'Toca para seleccionar'
    };
  }

  /**
   * Texto de la decisión fusionada de la habitación. Nunca se presenta como
   * «lo que ve este radar».
   */
  function fusionModel(fusion, radars) {
    var byId = {};
    sortRadars(radars).forEach(function (r) { byId[num(r.device_id, 0)] = r; });
    var signal = String((fusion && fusion.signal) || SIGNAL_UNKNOWN).toUpperCase();
    var deciding = num(fusion && fusion.deciding_device_id, 0);
    var decidingRadar = deciding > 0 ? byId[deciding] : null;
    var unhealthy = sortRadars(radars).filter(function (r) {
      return healthOf(r) !== 'ok';
    });
    if (signal === SIGNAL_PRESENT) {
      var who = decidingRadar ? deviceLabel(decidingRadar) : 'un radar';
      var sub = unhealthy.length
        ? 'Presencia confirmada por ' + who + '; revisar ' + unhealthy.map(deviceLabel).join(' y ') + '.'
        : 'Un radar presente basta para considerar ocupada la sala.';
      return { title: 'SALA OCUPADA', sub: who + ' está detectando. ' + sub, tone: 'ok' };
    }
    if (signal === SIGNAL_ABSENT) {
      return {
        title: 'SALA VACÍA',
        sub: 'Los dos radares confirman ausencia de forma fiable.',
        tone: 'bad'
      };
    }
    return {
      title: 'VACÍO PROTEGIDO',
      sub: 'Algún radar no tiene datos fiables: la sala no se vacía con esta evidencia.',
      tone: 'warn'
    };
  }

  /** Etiqueta de una acción mutante con la identidad del radar. */
  function actionLabel(base, radar) {
    return String(base) + ' · ' + deviceLabel(radar);
  }

  /**
   * Comprueba que una respuesta corresponde al objetivo capturado antes de la
   * petición. Evita aplicar la respuesta de un radar a la vista de otro.
   */
  function matchesTarget(answer, target) {
    if (!answer || !target) return false;
    var aRoom = num(answer.room_id, 0);
    var tRoom = num(target.room_id, 0);
    if (tRoom > 0 && aRoom > 0 && aRoom !== tRoom) return false;
    var aDev = num(answer.selected_device_id, 0);
    if (aDev <= 0 && answer.target_device) aDev = num(answer.target_device.id, 0);
    var tDev = num(target.device_id, 0);
    if (tDev > 0) return aDev === tDev;
    return true;
  }

  /** Descriptor del bloqueo por calibración del otro radar. */
  function busyModel(error) {
    if (!error || error.error !== 'radar_room_calibration_active') return null;
    var id = num(error.active_device_id, 0);
    var label = String(error.active_device_label || '').trim() || (id > 0 ? 'Radar ' + id : 'otro radar');
    return {
      device_id: id,
      title: label + ' tiene una calibración activa',
      sub: 'Termínala o cancélala antes de calibrar este radar.',
      operation: String(error.operation || '')
    };
  }

  return {
    SIGNAL_PRESENT: SIGNAL_PRESENT,
    SIGNAL_ABSENT: SIGNAL_ABSENT,
    SIGNAL_UNKNOWN: SIGNAL_UNKNOWN,
    signalOf: signalOf,
    healthOf: healthOf,
    deviceLabel: deviceLabel,
    deviceShortLabel: deviceShortLabel,
    sortRadars: sortRadars,
    mergeRoster: mergeRoster,
    rosterList: rosterList,
    chooseSelected: chooseSelected,
    signalLabel: signalLabel,
    healthLabel: healthLabel,
    ageLabel: ageLabel,
    cardModel: cardModel,
    fusionModel: fusionModel,
    actionLabel: actionLabel,
    matchesTarget: matchesTarget,
    busyModel: busyModel
  };
});

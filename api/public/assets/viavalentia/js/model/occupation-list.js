/**
 * occupation-list.js — filtros y etiquetas del listado de ocupaciones (F149.11).
 *
 * Motivo: `GET /api/v1/rooms/{id}/occupations` sin `from`/`to` devuelve solo
 * las ocupaciones abiertas y las abiertas **hoy** (`RoomOccupationService`
 * línea ~499). El plano pedía el listado sin fechas, así que el emergente salía
 * vacío casi siempre. Este módulo construye los parámetros del periodo y
 * traduce las filas para que la pantalla no dependa de códigos crudos.
 *
 * Puro: sin DOM, sin red y sin `fetch`. UMD: `window.VVOccupationList` en el
 * navegador, `module.exports` en Node.
 */
(function (root, factory) {
  var mod = factory();
  if (typeof module === 'object' && module.exports) {
    module.exports = mod;
  } else {
    root.VVOccupationList = mod;
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  /** Por defecto 30 días: cubre el historial habitual de una habitación. */
  var DEFAULT_RANGE = '30d';

  /** Periodos ofrecidos en el emergente. `days: null` = sin fechas. */
  var RANGES = [
    { id: 'today', label: 'Hoy', days: 0 },
    { id: '7d', label: '7 días', days: 6 },
    { id: '30d', label: '30 días', days: 29 },
    { id: 'all', label: 'Todas', days: null }
  ];

  /** Mismo catálogo que `/panel` para que un estado no se lea distinto. */
  var STATUS_FALLBACK = {
    ENTRY_PENDING: 'Pendiente de entrada',
    OCCUPIED: 'Ocupada',
    VACANCY_VERIFY: 'Verificando vacío',
    UNCERTAIN: 'Incierta',
    COMPLETED: 'Completada',
    ENTRY_NOT_CONFIRMED: 'Acceso sin ocupación confirmada',
    MANUALLY_CLOSED: 'Cerrada manualmente'
  };

  /** Grupo visual del estado (clase CSS `vv-occ--s-<kind>`). */
  var STATUS_KIND = {
    ENTRY_PENDING: 'pending',
    OCCUPIED: 'occupied',
    VACANCY_VERIFY: 'pending',
    UNCERTAIN: 'attention',
    COMPLETED: 'closed',
    ENTRY_NOT_CONFIRMED: 'attention',
    MANUALLY_CLOSED: 'attention'
  };

  var ORIGIN_LABELS = {
    CREDENTIAL: 'Credencial',
    SENSORS: 'Sensores',
    MANUAL: 'Manual'
  };

  /** Cronología: mismos textos que el panel CRM (`panel-v2.js`). */
  var EVENT_LABELS = {
    CREDENTIAL_ACCEPTED: 'Credencial aceptada',
    ENTRY_CONFIRMED: 'Entrada confirmada',
    // F199: el evento de puerta dice su estado físico real.
    DOOR_OPENED: 'Puerta abierta',
    DOOR_CLOSED: 'Puerta cerrada',
    DOOR_MOVEMENT: 'Movimiento de puerta',
    PRESENCE_CONFIRMED: 'Presencia confirmada',
    VACANCY_VERIFY_STARTED: 'Verificación de vacío iniciada',
    VACANCY_VERIFY_CANCELLED: 'Verificación cancelada',
    VACANCY_CONFIRMED: 'Habitación completamente vacía',
    ENTRY_TIMEOUT: 'Ventana de entrada vencida',
    MANUAL_CLOSE: 'Cierre manual',
    // Eventos de cámara anteriores al agrupado (`legacy_events`).
    ENTRY: 'Entrada',
    EXIT: 'Salida',
    MOVEMENT: 'Movimiento'
  };

  var STATUS_FILTERS = [
    { id: '', label: 'Todos los estados' },
    { id: 'ENTRY_PENDING', label: STATUS_FALLBACK.ENTRY_PENDING },
    { id: 'OCCUPIED', label: STATUS_FALLBACK.OCCUPIED },
    { id: 'VACANCY_VERIFY', label: STATUS_FALLBACK.VACANCY_VERIFY },
    { id: 'UNCERTAIN', label: STATUS_FALLBACK.UNCERTAIN },
    { id: 'COMPLETED', label: STATUS_FALLBACK.COMPLETED },
    { id: 'ENTRY_NOT_CONFIRMED', label: STATUS_FALLBACK.ENTRY_NOT_CONFIRMED },
    { id: 'MANUALLY_CLOSED', label: STATUS_FALLBACK.MANUALLY_CLOSED }
  ];

  var ORIGIN_FILTERS = [
    { id: '', label: 'Todos los orígenes' },
    { id: 'CREDENTIAL', label: ORIGIN_LABELS.CREDENTIAL },
    { id: 'SENSORS', label: ORIGIN_LABELS.SENSORS },
    { id: 'MANUAL', label: ORIGIN_LABELS.MANUAL }
  ];

  function str(value) {
    return value === null || value === undefined ? '' : String(value);
  }

  function pad2(n) {
    return (n < 10 ? '0' : '') + n;
  }

  /** `YYYY-MM-DD` en hora local, igual que el panel. */
  function localDate(date) {
    var d = date instanceof Date ? date : new Date(date || Date.now());
    if (isNaN(d.getTime())) return '';
    return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
  }

  /** Desplaza días manteniendo la hora local (evita saltos de DST al cambiar de día). */
  function shiftDays(date, days) {
    var d = new Date(date.getTime());
    d.setDate(d.getDate() + days);
    return d;
  }

  /** Id de periodo válido; cualquier otra cosa cae en el valor por defecto. */
  function normalizeRange(range) {
    var id = str(range);
    for (var i = 0; i < RANGES.length; i++) {
      if (RANGES[i].id === id) return id;
    }
    return DEFAULT_RANGE;
  }

  /**
   * Fechas del rango. `all` no envía fechas; el resto envía **siempre** `from`
   * y `to`, porque sin ellas el servidor aplica «abiertas + hoy».
   *
   * @param {string} range
   * @param {Date|number} [now]
   * @return {{from?:string,to?:string}}
   */
  function rangeParams(range, now) {
    var id = normalizeRange(range);
    if (id === 'all') return {};
    var today = now === undefined || now === null ? new Date() : new Date(now);
    if (isNaN(today.getTime())) today = new Date();
    var days = 0;
    for (var i = 0; i < RANGES.length; i++) {
      if (RANGES[i].id === id) days = RANGES[i].days;
    }
    return {
      from: localDate(shiftDays(today, -days)),
      to: localDate(today)
    };
  }

  function labelOfRange(range, fallback) {
    var id = normalizeRange(range);
    for (var i = 0; i < RANGES.length; i++) {
      if (RANGES[i].id === id) return RANGES[i].label;
    }
    return fallback || id;
  }

  function truthy(value) {
    if (value === true) return true;
    if (value === false || value === null || value === undefined) return false;
    return ['1', 'true', 'yes', 'on', 'si', 'sí'].indexOf(str(value).toLowerCase()) >= 0;
  }

  /** Estado de los filtros con valores seguros. */
  function normalizeFilters(filters) {
    var f = filters || {};
    return {
      range: normalizeRange(f.range),
      from: str(f.from),
      to: str(f.to),
      status: str(f.status),
      origin: str(f.origin),
      withVideo: truthy(f.withVideo),
      limit: f.limit ? Number(f.limit) : 20,
      now: f.now
    };
  }

  /**
   * Query string del endpoint, omitiendo vacíos para no dejar `?&limit=`.
   *
   * @param {object} filters
   * @param {?string} [cursor]
   * @return {Object<string,string>}
   */
  function buildQuery(filters, cursor) {
    var f = normalizeFilters(filters);
    var query = { limit: String(f.limit) };
    var dates = {};
    if (f.range === 'custom') {
      if (f.from) dates.from = f.from;
      if (f.to) dates.to = f.to;
    } else {
      dates = rangeParams(f.range, f.now);
    }
    if (dates.from) query.from = dates.from;
    if (dates.to) query.to = dates.to;
    if (f.status) query.status = f.status;
    if (f.origin) query.origin = f.origin;
    if (f.withVideo) query.with_video = '1';
    if (cursor) query.cursor = str(cursor);
    return query;
  }

  function statusLabel(item) {
    var o = item || {};
    if (o.status_label) return str(o.status_label);
    var status = str(o.status);
    return STATUS_FALLBACK[status] || status || '—';
  }

  function statusKind(item) {
    var status = str((item || {}).status);
    return STATUS_KIND[status] || 'closed';
  }

  function originLabel(origin) {
    var key = str(origin);
    return ORIGIN_LABELS[key] || key || '—';
  }

  /**
   * Duración legible. Sin datos devuelve `—`; una ocupación abierta usa la
   * duración que ya calcula el servidor.
   */
  function durationLabel(seconds) {
    if (seconds === null || seconds === undefined || seconds === '') return '—';
    var total = Number(seconds);
    if (!isFinite(total) || total < 0) return '—';
    total = Math.round(total);
    if (total < 60) return total + ' s';
    if (total < 3600) return Math.floor(total / 60) + ' min';
    if (total < 86400) {
      var mins = Math.floor((total % 3600) / 60);
      return Math.floor(total / 3600) + ' h ' + pad2(mins) + ' min';
    }
    var hours = Math.floor((total % 86400) / 3600);
    return Math.floor(total / 86400) + ' d ' + hours + ' h';
  }

  /** `dd/mm/yyyy hh:mm` en hora local; `—` si no hay fecha válida. */
  function formatDateTime(value) {
    if (!value) return '—';
    var raw = str(value);
    var normalized = raw.indexOf('T') >= 0 ? raw : raw.replace(' ', 'T');
    if (!/(z|[+-]\d{2}:?\d{2})$/i.test(normalized)) normalized += 'Z';
    var d = new Date(normalized);
    if (isNaN(d.getTime())) return raw;
    return pad2(d.getDate()) + '/' + pad2(d.getMonth() + 1) + '/' + d.getFullYear() +
      ' ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes());
  }

  /** «09:05 → abierta» o «09:05 → 10:20». */
  function whenLabel(item) {
    var o = item || {};
    var from = formatDateTime(o.opened_at);
    var to = o.closed_at ? formatDateTime(o.closed_at) : (o.open ? 'abierta' : '—');
    return from + ' → ' + to;
  }

  /**
   * Tipo de un evento. La API entrega **`event_type`** (columna de
   * `room_occupation_events`); `type` se acepta solo por compatibilidad.
   */
  function eventType(event) {
    if (event === null || event === undefined) return '';
    if (typeof event === 'string') return event;
    return str(event.event_type || event.type);
  }

  /**
   * Texto de la cronología. Un tipo no catalogado se humaniza
   * (`ACCESS_DENIED` → «Access denied») en vez de desaparecer.
   */
  function eventLabel(event) {
    var key = eventType(event);
    // F199.1: una fila histórica `DOOR_MOVEMENT` usa el estado físico de su
    // evento de presencia vinculado; sin evidencia no se inventa nada.
    if (key === 'DOOR_MOVEMENT' && event && typeof event === 'object') {
      var state = str(event.door_state).toUpperCase();
      if (state === 'OPEN') return EVENT_LABELS.DOOR_OPENED;
      if (state === 'CLOSED') return EVENT_LABELS.DOOR_CLOSED;
    }
    if (EVENT_LABELS[key]) return EVENT_LABELS[key];
    if (!key) return '—';
    var text = key.replace(/_/g, ' ').toLowerCase().trim();
    return text.charAt(0).toUpperCase() + text.slice(1);
  }

  /** Sentido del evento cuando lo trae (`ENTRY` → «entrada»). */
  function directionLabel(direction) {
    return ({ ENTRY: 'entrada', EXIT: 'salida' })[str(direction)] || '';
  }

  function countLabel(n) {
    var total = Number(n) || 0;
    return total === 1 ? '1 ocupación' : total + ' ocupaciones';
  }

  /**
   * Texto del estado vacío. Distingue «no hay nada con estos filtros» de «la
   * sala no tiene historial», que era el fallo original.
   */
  function emptyMessage(filters) {
    var f = normalizeFilters(filters);
    if (f.status || f.origin || f.withVideo) {
      return 'Sin ocupaciones que coincidan con estos filtros.';
    }
    if (f.range === 'all') {
      return 'Esta habitación no tiene ocupaciones registradas.';
    }
    return 'Sin ocupaciones en ' + labelOfRange(f.range).toLowerCase() + '.';
  }

  /** `true` si hay un filtro que se puede ampliar para buscar más. */
  function canWiden(filters) {
    var f = normalizeFilters(filters);
    return f.range !== 'all' || !!f.status || !!f.origin || f.withVideo;
  }

  /** Resumen de una fila: estado, rango temporal, origen, duración y vídeo. */
  function rowView(item) {
    var o = item || {};
    var video = o.video || {};
    var participants = Array.isArray(o.participants) ? o.participants.length : 0;
    var count = Number(participants);
    return {
      id: o.id,
      status: str(o.status),
      statusLabel: statusLabel(o),
      statusKind: statusKind(o),
      originLabel: originLabel(o.origin),
      when: whenLabel(o),
      duration: durationLabel(o.duration_seconds),
      open: !!o.open,
      participants: isFinite(count) ? count : 0,
      hasVideo: video.state === 'SAVED' || Number(video.saved) > 0,
      videoState: str(video.state || ''),
      attention: Array.isArray(o.attention) ? o.attention.slice() : []
    };
  }

  return {
    DEFAULT_RANGE: DEFAULT_RANGE,
    RANGES: RANGES,
    STATUS_FILTERS: STATUS_FILTERS,
    ORIGIN_FILTERS: ORIGIN_FILTERS,
    STATUS_FALLBACK: STATUS_FALLBACK,
    EVENT_LABELS: EVENT_LABELS,
    localDate: localDate,
    normalizeRange: normalizeRange,
    rangeParams: rangeParams,
    labelOfRange: labelOfRange,
    normalizeFilters: normalizeFilters,
    buildQuery: buildQuery,
    statusLabel: statusLabel,
    statusKind: statusKind,
    originLabel: originLabel,
    durationLabel: durationLabel,
    formatDateTime: formatDateTime,
    whenLabel: whenLabel,
    eventType: eventType,
    eventLabel: eventLabel,
    directionLabel: directionLabel,
    countLabel: countLabel,
    emptyMessage: emptyMessage,
    canWiden: canWiden,
    rowView: rowView
  };
});

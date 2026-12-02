/**
 * occupation-events.js — agrupación de eventos repetidos en la cronología de
 * una ocupación (F200).
 *
 * Motivo: una ocupación real acumula decenas de «Presencia confirmada»
 * consecutivas, una por cada reporte del radar. En el detalle ocupaban una fila
 * cada una y escondían el resto de la cronología. Aquí se agrupan solo las
 * series **consecutivas** e idénticas en tipo, sentido, confianza y estado
 * físico de puerta; la fila agrupada muestra la primera y la última hora y
 * cuántas veces se repitió.
 *
 * Reglas:
 * - Solo se agrupa lo consecutivo: un evento distinto corta la serie.
 * - Nunca se agrupa un evento con vídeo (`clips` no vacío, aunque el clip esté
 *   en preparación): cada uno conserva su reproductor.
 * - Un evento sin tipo no se agrupa nunca.
 * - El orden de entrada se conserva; no se reordena nada.
 *
 * Puro: sin DOM, sin red y sin `fetch`. UMD: `window.VVOccupationEvents` en el
 * navegador, `module.exports` en Node. Lo comparten el panel CRM y el plano de
 * Vía Valentia.
 */
(function (root, factory) {
  var mod = factory();
  if (typeof module === 'object' && module.exports) {
    module.exports = mod;
  } else {
    root.VVOccupationEvents = mod;
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  function str(value) {
    return value === null || value === undefined ? '' : String(value);
  }

  /** Tipo de evento; la API entrega `event_type` (`type` solo por compatibilidad). */
  function eventType(event) {
    if (event === null || event === undefined) return '';
    if (typeof event === 'string') return event;
    return str(event.event_type || event.type);
  }

  /** Valor normalizado de una dimensión opcional del evento. */
  function dimension(value) {
    return str(value).trim().toUpperCase();
  }

  /**
   * `true` si el evento lleva vídeo: cualquier `clips` no vacío, aunque el
   * clip aún esté en preparación. Esos eventos nunca se agrupan.
   */
  function hasVideo(event) {
    return !!(event && Array.isArray(event.clips) && event.clips.length > 0);
  }

  /**
   * Clave de agrupación. Cadena vacía = no agrupable (sin tipo o con vídeo).
   *
   * @param {object|string} event
   * @return {string}
   */
  function keyOf(event) {
    var type = eventType(event);
    if (!type) return '';
    if (hasVideo(event)) return '';
    var direction = dimension(event && event.direction);
    var confidence = dimension(event && event.confidence);
    // F199.1: dos filas de puerta con estado físico distinto (abierta/cerrada)
    // no son la misma serie, aunque compartan tipo, sentido y confianza.
    var doorState = dimension(event && event.door_state);
    return type + '|' + direction + '|' + confidence + '|' + doorState;
  }

  function rowFor(events) {
    var first = events[0];
    var last = events[events.length - 1];
    return {
      event: first,
      events: events,
      count: events.length,
      firstAt: first ? first.occurred_at : null,
      lastAt: last ? last.occurred_at : null,
      grouped: events.length > 1
    };
  }

  /**
   * Agrupa una lista de eventos en filas de presentación.
   *
   * @param {Array<object>} events
   * @return {Array<{event:object, events:Array<object>, count:number,
   *   firstAt:(string|null), lastAt:(string|null), grouped:boolean}>}
   */
  function group(events) {
    var list = Array.isArray(events) ? events : [];
    var rows = [];
    var current = [];
    var currentKey = '';

    function flush() {
      if (current.length > 0) rows.push(rowFor(current));
      current = [];
      currentKey = '';
    }

    for (var i = 0; i < list.length; i++) {
      var event = list[i];
      var key = keyOf(event);
      if (key && key === currentKey) {
        current.push(event);
        continue;
      }
      flush();
      current = [event];
      currentKey = key;
    }
    flush();
    return rows;
  }

  return {
    eventType: eventType,
    hasVideo: hasVideo,
    keyOf: keyOf,
    group: group
  };
});

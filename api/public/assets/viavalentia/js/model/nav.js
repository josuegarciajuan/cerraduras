/**
 * nav.js — navegación del plano (F149 / RF-580, RF-586).
 *
 * Piezas puras y comprobables:
 *   - orden de recorrido por teclado alrededor del pasillo,
 *   - contadores de alertas por planta (botonera del ascensor),
 *   - filtros (ocupadas, alertas, sin datos, sin dispositivos, sin asignar),
 *   - enlaces profundos `?room=` y `?floor=`,
 *   - cambio de planta anterior/siguiente.
 *
 * UMD: `window.VVNav` / `module.exports`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVNav = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  // Recorrido del perímetro desde el ascensor: muro E (201→220), muro A hacia
  // el servicio (202→209), muro S (210→211) y muro B de vuelta al ascensor
  // (212→219), es decir en `t` descendente.
  var WALL_ORDER = ['E', 'A', 'S', 'B'];
  var WALL_DIRECTION = { E: 1, A: 1, S: 1, B: -1 };
  var FLOORS = [2, 3, 4];

  /**
   * Orden de las salas para Tab/flechas: perímetro desde el ascensor.
   * @param {Array<{code:string, wall:string, t:number}>} rooms
   */
  function keyboardOrder(rooms) {
    return rooms.slice().sort(function (a, b) {
      var wa = WALL_ORDER.indexOf(a.wall);
      var wb = WALL_ORDER.indexOf(b.wall);
      if (wa !== wb) return wa - wb;
      var dir = WALL_DIRECTION[a.wall] || 1;
      return ((a.t || 0) - (b.t || 0)) * dir;
    }).map(function (r) { return r.code; });
  }

  /**
   * F149.5: orden numérico del listado de «Explorar habitaciones».
   * Prueba numérica antes que alfabética (`202` < `210`) y tolera códigos
   * con sufijo (`201-A`), que se comparan por la parte numérica inicial.
   * @param {Array<string>} codes
   */
  function sortByNumber(codes) {
    return (codes || []).slice().sort(function (a, b) {
      var ma = String(a).match(/^\d+/);
      var mb = String(b).match(/^\d+/);
      var va = ma ? Number(ma[0]) : Infinity;
      var vb = mb ? Number(mb[0]) : Infinity;
      if (va !== vb) return va - vb;
      return String(a).localeCompare(String(b), 'en', { numeric: true });
    });
  }

  /** Siguiente/anterior en el orden del perímetro (cíclico). */
  function step(order, code, delta) {
    if (!order.length) return null;
    var i = order.indexOf(code);
    if (i === -1) return order[0];
    var next = (i + (delta || 1) + order.length) % order.length;
    return order[next];
  }

  /**
   * Contadores de la botonera del ascensor.
   * @param {Array<object>} visuals salida de VVRoomVisual.derive (todas las plantas)
   */
  function floorAlertCounts(visuals) {
    var counts = {};
    FLOORS.forEach(function (f) { counts[f] = 0; });
    (visuals || []).forEach(function (v) {
      var f = Number(v.floor);
      if (counts[f] === undefined) return;
      if (v.noDevices) return; // sin sensores no hay «alerta por falta de datos»
      if (v.flags && (v.flags.anomaly || v.flags.stale)) counts[f]++;
    });
    return counts;
  }

  /** Estado de un filtro para una sala. */
  function matchesFilter(visual, filter) {
    if (!filter) return true;
    switch (filter) {
      case 'occupied':
        return Boolean(visual.flags && visual.flags.guestInside);
      case 'alerts':
        return Boolean(visual.flags && (visual.flags.anomaly || visual.flags.stale));
      case 'nodata':
        return Boolean(visual.flags && visual.flags.stale);
      case 'nodevices':
        return visual.noDevices === true;
      case 'unassigned':
        return visual.unassigned === true;
      default:
        return true;
    }
  }

  /**
   * Aplica un filtro: devuelve el conjunto de códigos que se atenúan.
   * No se oculta nada, para no perder la orientación.
   */
  function dimmedFor(visuals, filter) {
    if (!filter) return [];
    return (visuals || [])
      .filter(function (v) { return !matchesFilter(v, filter); })
      .map(function (v) { return v.code; });
  }

  /**
   * Contadores por filtro (F149.1 / RF-589): cuántas salas cumplen cada filtro.
   * Se calcula sobre las vistas de **todas** las plantas, no solo la activa.
   */
  function filterCounts(visuals) {
    var list = visuals || [];
    var out = {};
    filters().forEach(function (f) {
      out[f.id] = f.id === '' ? list.length : list.filter(function (v) {
        return matchesFilter(v, f.id);
      }).length;
    });
    return out;
  }

  /** Enlace profundo: ?room=305&floor=3 (la planta se deduce del código). */  function parseDeepLink(search) {
    var params = new URLSearchParams(search || '');
    var room = params.get('room');
    var floor = params.get('floor');
    var parsedFloor = floor !== null && floor !== '' ? Number(floor) : null;
    if (!parsedFloor && room && /^[2-4]\d{2}$/.test(room)) {
      parsedFloor = Number(String(room).substring(0, 1));
    }
    return {
      room: room && /^[A-Za-z0-9-]{1,32}$/.test(room) ? room : null,
      floor: FLOORS.indexOf(parsedFloor) !== -1 ? parsedFloor : null,
    };
  }

  function nextFloor(current, delta) {
    var i = FLOORS.indexOf(Number(current));
    if (i === -1) return FLOORS[0];
    var next = (i + (delta || 1) + FLOORS.length) % FLOORS.length;
    return FLOORS[next];
  }

  /** Filtros disponibles para la interfaz. */
  function filters() {
    return [
      { id: '', label: 'Todas' },
      { id: 'occupied', label: 'Ocupadas' },
      { id: 'alerts', label: 'Alertas' },
      { id: 'nodata', label: 'Sin datos' },
      { id: 'nodevices', label: 'Sin dispositivos' },
      { id: 'unassigned', label: 'Sin asignar' },
    ];
  }

  return {
    FLOORS: FLOORS,
    WALL_ORDER: WALL_ORDER,
    keyboardOrder: keyboardOrder,
    sortByNumber: sortByNumber,
    step: step,
    floorAlertCounts: floorAlertCounts,
    matchesFilter: matchesFilter,
    dimmedFor: dimmedFor,
    filterCounts: filterCounts,
    parseDeepLink: parseDeepLink,
    nextFloor: nextFloor,
    filters: filters,
  };
});

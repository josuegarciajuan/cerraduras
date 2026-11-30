/**
 * F184 — presentación del listado de packs.
 *
 * Lógica pura (sin DOM, sin red) que comparten la vista `/panel → Packs` y sus
 * tests. Traduce el `component_status` que calcula el servidor a:
 *
 *   - el estado legible (glifo + texto + edad);
 *   - el motivo en español;
 *   - el resumen de salud de la cabecera del pack.
 *
 * Reglas que NO se reinterpretan aquí:
 *   - «En espera» (idle) solo llega para componentes edge-triggered (puerta y
 *     luz) y nunca se convierte en caída;
 *   - el modo banco no cuenta en el resumen;
 *   - la severidad del pack es la peor de sus componentes contables.
 */
(function (root, factory) {
  'use strict';
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.PackView = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var STATES = {
    ok: { cls: 'ok', label: 'En línea' },
    idle: { cls: 'idle', label: 'En espera' },
    warning: { cls: 'warn', label: 'Degradado' },
    error: { cls: 'err', label: 'Sin conexión' },
    missing: { cls: 'miss', label: 'Sin datos' }
  };

  var REASONS = {
    no_signal: 'nunca ha emitido',
    no_pack: 'sin pack',
    missing_mapping: 'sin mapeo',
    quarantine: 'en cuarentena',
    retired: 'retirado (Tuya)',
    stale: 'señal antigua',
    idle_no_changes: 'sin cambios recientes',
    inherited_from_esp: 'heredado del ESP',
    esp_ok: 'heredado del ESP',
    no_state_confirmation: 'sin confirmación de estado',
    installation_pack_mismatch: 'pack grabado distinto',
    availability_offline: 'availability offline',
    telemetry_stale: 'telemetría antigua',
    telemetry_unavailable: 'sin telemetría',
    pipeline_unavailable: 'pipeline Zigbee caído',
    unknown_transport: 'transporte sin identificar',
    not_installed: 'no instalado',
    no_distance: 'sin distancia',
    bench: 'en modo banco'
  };

  var STATE_COLOR = {
    ok: 'var(--st-ok)',
    idle: 'var(--st-idle)',
    warning: 'var(--st-warn)',
    error: 'var(--st-err)',
    missing: 'var(--st-miss)'
  };

  function esc(value) {
    return String(value === null || value === undefined ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function humanAge(seconds) {
    if (seconds === null || seconds === undefined || isNaN(seconds)) return '';
    var s = Math.max(0, Math.round(Number(seconds)));
    if (s < 60) return s + ' s';
    if (s < 3600) return Math.round(s / 60) + ' min';
    if (s < 86400) return Math.round(s / 3600) + ' h';
    return Math.round(s / 86400) + ' d';
  }

  /** @returns {{cls:string,label:string}} */
  function stateMeta(cs) {
    if (!cs) return STATES.missing;
    if (cs.bench) return { cls: 'miss', label: 'En banco' };
    var state = cs.state || 'missing';
    var liveness = cs.liveness || 'unknown';
    if (state === 'ok' && liveness === 'idle') return STATES.idle;
    if (state === 'ok') return STATES.ok;
    if (state === 'warning') return STATES.warning;
    if (state === 'error') return STATES.error;
    if (state === 'missing') {
      return { cls: 'miss', label: cs.reason === 'retired' ? 'Retirado' : 'Sin datos' };
    }
    return STATES.missing;
  }

  function reasonText(cs) {
    if (!cs) return 'Sin estado calculado';
    return REASONS[cs.reason] || cs.reason || '';
  }

  /** Texto de la edad, diferenciando «sin eventos» de «hace». */
  function ageText(cs) {
    if (!cs) return '';
    var age = cs.age_seconds;
    if (age !== null && age !== undefined && !isNaN(age)) {
      return cs.liveness === 'idle'
        ? 'sin eventos hace ' + humanAge(age)
        : 'hace ' + humanAge(age);
    }
    if (cs.inherited) return 'heredado del ESP';
    return '';
  }

  /** HTML del chip de estado (forma + texto + color). */
  function statusHtml(cs, opts) {
    opts = opts || {};
    var meta = stateMeta(cs);
    var when = ageText(cs);
    var reason = reasonText(cs);
    var title = meta.label + (when ? ' · ' + when : '') + (reason ? ' · ' + reason : '');
    var body = esc(meta.label) + (when ? ' <small>' + esc(when) + '</small>' : '');
    if (opts.chevron) body += '<span class="pdev-chev" aria-hidden="true">▾</span>';
    return '<span class="st st--' + meta.cls + '" title="' + esc(title) + '">' +
      '<i aria-hidden="true"></i>' + body + '</span>';
  }

  function statusColor(state, liveness) {
    if (state === 'ok') return liveness === 'idle' ? STATE_COLOR.idle : STATE_COLOR.ok;
    return STATE_COLOR[state] || STATE_COLOR.missing;
  }

  /**
   * Resumen del pack: cuenta todos los dispositivos salvo los de banco.
   * Prefiere el resumen del servidor cuando existe; si no, deriva de las filas.
   */
  function healthModel(pack) {
    var devices = (pack && pack.devices) || [];
    var countable = devices.filter(function (d) {
      return !(d.component_status && d.component_status.bench);
    });
    var server = pack && pack.health_summary ? pack.health_summary : null;

    var total = server && typeof server.total === 'number' ? server.total : countable.length;
    var bench = server && typeof server.bench === 'number' ? server.bench : (devices.length - countable.length);
    var warnings = server && typeof server.warning === 'number' ? server.warning : 0;
    var errors = server && typeof server.error === 'number' ? server.error : 0;
    var online = server && typeof server.ok === 'number' ? server.ok : 0;

    if (!server) {
      countable.forEach(function (d) {
        var s = (d.component_status && d.component_status.state) || 'missing';
        if (s === 'ok') online++;
        else if (s === 'warning') warnings++;
        else if (s === 'error') errors++;
      });
    }

    var segments = countable.map(function (d) {
      var cs = d.component_status || null;
      var state = (cs && cs.state) || 'missing';
      var liveness = cs && cs.liveness;
      var name = d.label || d.kind || '';
      return {
        color: statusColor(state, liveness),
        title: name + ': ' + stateMeta(cs).label
      };
    });

    var alerts = [];
    if (errors > 0) alerts.push({ kind: 'error', text: errors + ' caído' + (errors === 1 ? '' : 's') });
    if (warnings > 0) alerts.push({ kind: 'warning', text: warnings + ' en aviso' });
    if (bench > 0) alerts.push({ kind: 'bench', text: bench + ' en banco' });

    var worst = 'ok';
    if (errors > 0) worst = 'error';
    else if (warnings > 0) worst = 'warning';

    return {
      total: total,
      online: online,
      warnings: warnings,
      errors: errors,
      bench: bench,
      segments: segments,
      alerts: alerts,
      worst: worst,
      label: online + '/' + total + ' en línea'
    };
  }

  function healthHtml(pack) {
    var m = healthModel(pack);
    var segs = m.segments.map(function (s) {
      return '<b style="background:' + s.color + '" title="' + esc(s.title) + '"></b>';
    }).join('');
    var alerts = m.alerts.map(function (a) {
      var cls = a.kind === 'error' ? 'alert alert--err' : (a.kind === 'warning' ? 'alert' : 'alert alert--bench');
      return '<span class="' + cls + '">' + esc(a.text) + '</span>';
    }).join('');
    return '<span class="seg" aria-hidden="true">' + segs + '</span>' +
      '<span class="hl">' + esc(m.label) + '</span>' + alerts;
  }

  return {
    esc: esc,
    humanAge: humanAge,
    stateMeta: stateMeta,
    reasonText: reasonText,
    ageText: ageText,
    statusHtml: statusHtml,
    statusColor: statusColor,
    healthModel: healthModel,
    healthHtml: healthHtml
  };
});

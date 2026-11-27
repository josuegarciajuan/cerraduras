/**
 * radar-studio.js — F125/RF-350…RF-355.
 *
 * UI del Radar Studio: vista viva, sliders con preview local, aplicación con
 * confirmación por push y asistentes de calibración (paseo, sensibilidad,
 * reposo exterior y reentrada).
 *
 * La UI presenta; el servidor decide. No hay llamadas a Tuya ni pollers.
 */
(function () {
  'use strict';

  var API = '/dashboard-api/sensores/v2/radar';
  var POLL_MS = 1500;
  var LIVE_FALLBACK_MS = 1000;
  var SOAK_MS = 5000;

  var S = {
    caps: null,
    scope: null,
    preview: null,
    recommendation: null,
    active: null,
    wizard: null,
    steps: [],
    wizardStatus: 'running',
    live: null,
    liveSource: null,
    liveFallbackTimer: null,
    liveBusy: false,
    scopeBusy: false,
    wizardBusy: false,
    scopeSeq: 0,
    wizardSeq: 0,
    liveSeq: 0,
    busy: false,
    busyTimer: null,
    busyStarted: 0,
    busyMessage: '',
    timer: null,
    wizardTimer: null,
    ageTimer: null,
    bufferTimer: null,
    soakTimer: null,
    lastSoak: 0,
    roomRetries: 0,
    motionTimer: null,
    tab: 'verify',
    // F181.1 — estado por radar
    roster: {},          // device_id -> resumen fusionado de /live y /scope
    selected: 0,         // radar objetivo de la calibración
    fusion: null,        // decisión fusionada de la habitación
    dirty: 0,            // radar con cambios locales sin aplicar
    lastOkAt: 0,         // última lectura válida (para marcar datos en pausa)
    staleShown: false,
    writeTarget: null,   // {room_id, device_id, label} capturado al escribir
    busyError: null
  };

  function $(id) { return document.getElementById(id); }
  function roomId() {
    var sel = $('roomSel');
    if (!sel) return 0;
    if (!sel.value && sel.options.length) sel.value = sel.options[0].value;
    return parseInt(sel.value, 10) || 0;
  }
  // F181.1: radar objetivo seleccionado en la consola dual. El `<select>`
  // queda como fallback progresivo y se mantiene sincronizado.
  function deviceId() {
    var id = Number(S.selected) || 0;
    if (id > 0) return id;
    var sel = $('radarSel');
    return sel ? (parseInt(sel.value, 10) || 0) : 0;
  }
  function multi() { return Object.keys(S.roster).length > 1; }
  function multiUi() { return window.RadarMultiUI || null; }
  function urlDeviceId() {
    try {
      var p = new URLSearchParams(window.location.search);
      return parseInt(p.get('device_id'), 10) || 0;
    } catch (e) { return 0; }
  }
  function currentRadar() {
    var id = deviceId();
    return id > 0 ? (S.roster[id] || null) : null;
  }
  function radarName(radar) {
    var ui = multiUi();
    if (ui) return ui.deviceLabel(radar || {});
    return (radar && radar.label) || 'Radar';
  }
  function deviceQuery() {
    var id = deviceId();
    return id > 0 ? '&device_id=' + id : '';
  }
  function withDevice(body) {
    var out = Object.assign({}, body || {});
    var id = deviceId();
    if (id > 0) out.device_id = id;
    return out;
  }
  function operator() { return (($('operator') && $('operator').value) || '').trim(); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function num(v, fallback) { var n = Number(v); return isFinite(n) ? n : fallback; }

  async function api(path, opts) {
    opts = opts || {};
    var ctrl = new AbortController();
    var to = setTimeout(function () { ctrl.abort(); }, 60000);
    try {
      var res = await fetch(path, Object.assign({}, opts, { signal: ctrl.signal }));
      var data = await res.json().catch(function () { return {}; });
      if (!res.ok) {
        var err = new Error(data.message || data.error || ('HTTP ' + res.status));
        err.data = data;
        err.status = res.status;
        throw err;
      }
      return data;
    } finally {
      clearTimeout(to);
    }
  }

  /** F181.1: presenta el bloqueo por calibración del otro radar. */
  function handleBusyError(e) {
    var ui = multiUi();
    var data = (e && e.data) || null;
    var model = ui && ui.busyModel ? ui.busyModel(data) : null;
    if (!model) return false;
    S.busyError = model;
    toast(model.title + '. ' + model.sub);
    var st = $('applyStatus');
    if (st) st.textContent = model.title + '. ' + model.sub;
    return true;
  }

  function toast(msg) {
    var el = $('toast');
    if (!el) return;
    el.textContent = msg;
    el.classList.remove('hidden');
    clearTimeout(el._t);
    el._t = setTimeout(function () { el.classList.add('hidden'); }, 3800);
  }

  // ── pestañas ─────────────────────────────────────────────────────────
  function setTab(name) {
    S.tab = name === 'radar' ? 'radar' : 'verify';
    Array.prototype.forEach.call(document.querySelectorAll('[data-tab]'), function (b) {
      b.classList.toggle('active', b.getAttribute('data-tab') === S.tab);
      b.setAttribute('aria-selected', b.getAttribute('data-tab') === S.tab ? 'true' : 'false');
    });
    var verify = $('view-verify');
    var radar = $('view-radar');
    if (verify) verify.classList.toggle('hidden', S.tab !== 'verify');
    if (radar) radar.classList.toggle('hidden', S.tab !== 'radar');
    document.body.setAttribute('data-tab', S.tab);
    if (S.tab === 'radar') {
      startPolling();
    } else {
      stopPolling();
    }
  }

  // ── carga y render ───────────────────────────────────────────────────
  function liveFromScope(payload) {
    if (!payload) return null;
    if (payload.scope) {
      var sc = payload.scope;
      // F125.1.7: la evidencia DP9 manda. Sin `fresh` no hay distancia actual.
      var evidence = sc.distance_evidence || payload.distance_evidence || null;
      var evidenceDistance = evidence && evidence.fresh === true && evidence.distance_m != null
        ? evidence.distance_m : null;
      var evidenceAge = evidence && evidence.fresh === true && evidence.age_seconds != null
        ? evidence.age_seconds : null;
      return {
        device: payload.device || {},
        settings: sc.settings || {},
        raw: sc.raw || {},
        stats: sc.stats || {},
        series: sc.series || [],
        presence_mode: sc.presence_mode || null,
        door_state: sc.door_state || null,
        stale_seconds: sc.stale_seconds || 30,
        presence_decision: sc.presence_decision || payload.presence_decision || null,
        range_evaluation: sc.range_evaluation || payload.range_evaluation || null,
        distance_evidence: evidence,
        last_distance: evidence
          ? evidenceDistance
          : (sc.last_distance != null ? sc.last_distance : (payload.last_distance != null ? payload.last_distance : null)),
        last_distance_age_s: evidence
          ? evidenceAge
          : (sc.last_distance_age_s != null ? sc.last_distance_age_s : (payload.last_distance_age_s != null ? payload.last_distance_age_s : null)),
        server_ts: sc.server_ts || payload.server_ts || null,
        pipeline: payload.pipeline || sc.pipeline || null,
        buffer: payload.buffer || sc.buffer || null
      };
    }
    return payload;
  }

  // F181.1: roster por radar. Fusiona /live y /scope sin degradar datos y
  // mantiene la selección explícita. El `<select>` sigue siendo el fallback.
  function applyRadarRoster(payload) {
    if (!payload) return;
    var ui = multiUi();
    var list = Array.isArray(payload.radars) ? payload.radars : [];
    if (ui) {
      S.roster = ui.mergeRoster(S.roster, list);
    } else {
      list.forEach(function (r) {
        if (r && r.device_id) S.roster[Number(r.device_id)] = Object.assign({}, S.roster[Number(r.device_id)] || {}, r);
      });
    }
    if (payload.fusion) S.fusion = payload.fusion;
    var radars = ui ? ui.rosterList(S.roster) : rosterListLocal();
    S.selected = ui
      ? ui.chooseSelected(radars, S.selected, urlDeviceId())
      : (S.selected || (radars[0] && Number(radars[0].device_id)) || 0);

    var wrap = $('radarWrap');
    var sel = $('radarSel');
    if (sel) {
      if (radars.length < 2) {
        sel.innerHTML = '';
      } else {
        var options = '';
        radars.forEach(function (r) {
          var id = Number(r.device_id);
          options += '<option value="' + id + '">' + esc(radarName(r))
            + (r.calibrated ? ' · calibrado' : '') + '</option>';
        });
        if (sel.innerHTML !== options) sel.innerHTML = options;
        sel.value = String(S.selected);
      }
    }
    if (wrap) wrap.classList.toggle('visible', radars.length >= 2);
    syncUrlDevice();
    renderDual();
  }

  function rosterListLocal() {
    var out = [];
    Object.keys(S.roster).forEach(function (k) { out.push(S.roster[k]); });
    out.sort(function (a, b) {
      return (Number(a.radar_number) || 999) - (Number(b.radar_number) || 999)
        || Number(a.device_id) - Number(b.device_id);
    });
    return out;
  }

  function syncUrlDevice() {
    if (!S.selected) return;
    try {
      var url = new URL(window.location.href);
      if (url.searchParams.get('device_id') !== String(S.selected)) {
        url.searchParams.set('device_id', String(S.selected));
        window.history.replaceState({}, '', url.toString());
      }
    } catch (e) { /* entornos sin URL */ }
  }

  /** F181.1: consola dual, fusión, comparación e identidad del objetivo. */
  function renderDual() {
    var ui = multiUi();
    var radars = ui ? ui.rosterList(S.roster) : rosterListLocal();
    var box = $('radarDual');
    var cards = $('radarCards');
    var hasMulti = radars.length >= 2;
    if (box) box.classList.toggle('hidden', !hasMulti);
    if (cards) {
      if (!hasMulti) {
        cards.innerHTML = '';
      } else {
        var html = '';
        radars.forEach(function (r) {
          var m = ui ? ui.cardModel(r, S.selected) : { device_id: r.device_id, title: radarName(r), subtitle: '', signal: '', signal_tone: '', health: '', health_tone: '', age: '', calibration: '', selected: false, selectedText: '' };
          var disabled = (S.busy && Number(m.device_id) !== Number(S.selected)) ? ' disabled' : '';
          html += '<button type="button" class="rcard" role="radio" aria-checked="' + (m.selected ? 'true' : 'false') + '"'
            + ' data-radar="' + esc(m.device_id) + '"' + disabled + ' aria-label="' + esc(m.title + ' · ' + m.signal + ' · ' + m.health) + '">'
            + '<div class="rcard-top"><span class="rcard-name">' + esc(m.title) + '</span>'
            + '<span class="rcard-id">' + esc(m.subtitle) + '</span></div>'
            + '<div class="rcard-row">'
            + '<span class="pill ' + esc(m.signal_tone) + '">' + esc(m.signal) + '</span>'
            + '<span class="pill ' + esc(m.health_tone) + '">' + esc(m.health) + '</span>'
            + '<span>' + esc(m.age) + '</span>'
            + '<span class="pill ' + (m.calibrated ? 'ok' : 'dim') + '">' + esc(m.calibration) + '</span>'
            + (m.model ? '<span class="dim">' + esc(m.model) + '</span>' : '')
            + '</div>'
            + '<div class="rcard-sel">' + esc(m.selectedText) + '</div>'
            + '</button>';
        });
        if (cards.innerHTML !== html) cards.innerHTML = html;
      }
    }
    var fusionEl = $('fusionBar');
    if (fusionEl) {
      if (!hasMulti) {
        fusionEl.className = 'fusion-bar';
        fusionEl.innerHTML = '';
      } else {
        var f = ui ? ui.fusionModel(S.fusion, radars) : { title: '', sub: '', tone: '' };
        var fhtml = '<strong>' + esc(f.title) + '</strong><span>' + esc(f.sub) + '</span>';
        if (fusionEl.innerHTML !== fhtml) fusionEl.innerHTML = fhtml;
        fusionEl.className = 'fusion-bar ' + (f.tone || '');
      }
    }
    renderCompare(radars);
    renderTarget();
  }

  function renderCompare(radars) {
    var host = $('radarCompare');
    var body = $('compareBody');
    if (!host || !body) return;
    var hasMulti = radars.length >= 2;
    host.hidden = !hasMulti;
    if (!hasMulti) { body.innerHTML = ''; return; }
    var rows = [
      ['Señal', function (r) { return (multiUi() ? multiUi().signalLabel(multiUi().signalOf(r)).text : String(r.signal || '')); }],
      ['Salud', function (r) { return (multiUi() ? multiUi().healthLabel(multiUi().healthOf(r)).text : String(r.health || '')); }],
      ['Último reporte', function (r) { return (multiUi() ? multiUi().ageLabel(r.age_s) : String(r.age_s != null ? r.age_s + ' s' : '—')); }],
      ['Calibración', function (r) { return r.calibrated ? 'Guardada' : 'Pendiente'; }],
      ['Modelo', function (r) { return r.model || '—'; }],
      ['Alcance', function (r) { return r.maximum_range != null ? Number(r.maximum_range).toFixed(2) + ' m' : '—'; }],
      ['Sensibilidad', function (r) { return r.radar_sensitivity != null ? String(r.radar_sensitivity) : '—'; }]
    ];
    var html = '<table><thead><tr><th>Métrica</th>';
    radars.forEach(function (r) { html += '<th>' + esc(radarName(r)) + '</th>'; });
    html += '</tr></thead><tbody>';
    rows.forEach(function (row) {
      html += '<tr><th scope="row">' + esc(row[0]) + '</th>';
      radars.forEach(function (r) { html += '<td>' + esc(row[1](r)) + '</td>'; });
      html += '</tr>';
    });
    html += '</tbody></table>';
    if (body.innerHTML !== html) body.innerHTML = html;
  }

  /** Identidad persistente del radar que se está calibrando. */
  function renderTarget() {
    var radar = currentRadar();
    var radarLabel = radar ? radarName(radar) : '';
    var show = !!radar && multi();
    ['targetBanner', 'targetBannerSide'].forEach(function (id, index) {
      var box = $(id);
      if (!box) return;
      box.classList.toggle('hidden', !show);
      if (!show) return;
      var title = $(index === 0 ? 'targetTitle' : 'targetTitleSide');
      var sub = $(index === 0 ? 'targetSub' : 'targetSubSide');
      if (title) title.textContent = 'CALIBRANDO ' + radarLabel;
      if (sub) {
        var parts = [];
        if (radar.device_id) parts.push('dispositivo ' + radar.device_id);
        if (radar.model) parts.push(radar.model);
        if (S.dirty === Number(radar.device_id)) parts.push('cambios sin aplicar');
        sub.textContent = parts.join(' · ');
      }
    });
    renderWriteLabels();
  }

  function selectRadar(id) {
    var target = Number(id) || 0;
    if (target <= 0 || target === Number(S.selected)) return;
    if (S.busy) {
      toast('Termina la operación en curso antes de cambiar de radar');
      return;
    }
    if (S.dirty > 0 && S.dirty !== target) {
      var name = radarName(S.roster[S.dirty] || {});
      if (!window.confirm('Tienes cambios sin aplicar en ' + name + '. ¿Descartarlos y cambiar de radar?')) {
        return;
      }
      S.dirty = 0;
    }
    S.selected = target;
    var sel = $('radarSel');
    if (sel) sel.value = String(target);
    syncUrlDevice();
    S.scope = null;
    S.live = null;
    S.wizard = null;
    S.steps = [];
    S.preview = null;
    S.recommendation = null;
    S.active = null;
    S.busyError = null;
    var directOut = $('calibrationDirect');
    if (directOut) directOut.textContent = '';
    if (S.motionTimer) { clearInterval(S.motionTimer); S.motionTimer = null; }
    renderDual();
    if (S.tab === 'radar') { stopPolling(); startPolling(); }
  }

  async function fetchLive() {
    if (!roomId() || S.liveBusy || S.tab !== 'radar') return;
    S.liveBusy = true;
    var seq = ++S.liveSeq;
    var target = { room_id: roomId(), device_id: deviceId() };
    try {
      var data = await api(API + '/live?room_id=' + target.room_id + deviceQuery(), { cache: 'no-store' });
      if (seq !== S.liveSeq) return;
      if (!answerFitsTarget(data, target)) return;
      S.live = data;
      S.lastOkAt = Date.now();
      applyRadarRoster(data);
      renderLive();
      renderPaused(false);
    } catch (e) {
      // Se conserva el último estado, pero marcado como antiguo.
      renderPaused(true, e && e.message);
    } finally {
      S.liveBusy = false;
    }
  }

  /**
   * F181.1: descarta respuestas que ya no corresponden al radar seleccionado.
   * Evita pintar la respuesta de un radar dentro del workspace de otro.
   */
  function answerFitsTarget(data, target) {
    if (!data) return false;
    var ui = multiUi();
    if (ui && ui.matchesTarget) return ui.matchesTarget(data, target);
    if (target.device_id > 0 && data.selected_device_id != null) {
      return Number(data.selected_device_id) === Number(target.device_id);
    }
    return true;
  }

  function renderPaused(stale, message) {
    var el = $('dataPaused');
    if (!el) return;
    var ageMs = S.lastOkAt ? (Date.now() - S.lastOkAt) : 0;
    var show = stale || (S.lastOkAt > 0 && ageMs > 6000);
    el.classList.toggle('hidden', !show);
    if (!show) { S.staleShown = false; return; }
    S.staleShown = true;
    var seconds = S.lastOkAt ? Math.round(ageMs / 1000) : null;
    el.textContent = seconds === null
      ? 'Sin datos del radar todavía. Reintentando conexión…'
      : 'Datos en pausa · última actualización hace ' + seconds + ' s. Reintentando conexión…'
        + (message ? ' (' + message + ')' : '');
  }

  async function fetchScope() {
    if (!roomId()) {
      if (S.roomRetries < 10) {
        S.roomRetries++;
        setTimeout(fetchScope, 300);
      }
      return;
    }
    if (S.scopeBusy) return;
    S.roomRetries = 0;
    S.scopeBusy = true;
    var seq = ++S.scopeSeq;
    var target = { room_id: roomId(), device_id: deviceId() };
    try {
      var data = await api(API + '/scope?room_id=' + target.room_id + '&window=60' + deviceQuery(), { cache: 'no-store' });
      if (seq !== S.scopeSeq) return;
      if (!answerFitsTarget(data, target)) return;
      S.scope = data;
      S.lastOkAt = S.lastOkAt || Date.now();
      applyRadarRoster(data);
      if (!S.live) {
        S.live = liveFromScope(data);
        renderLive();
      }
      renderScope();
    } catch (e) {
      if (seq === S.scopeSeq && !S.scope) renderError(e.message);
    } finally {
      S.scopeBusy = false;
    }
  }

  async function fetchWizard() {
    if (!roomId() || S.wizardBusy || S.tab !== 'radar') return;
    // F181.1: en una sala con dos radares no se puede hablar con «el primero».
    // Hasta que llegue el roster no se sabe si hay dos, así que se espera a la
    // primera lectura válida en lugar de enviar una petición sin identidad.
    if (!S.lastOkAt) {
      setTimeout(fetchWizard, 400);
      return;
    }
    if (multi() && !deviceId()) return;
    S.wizardBusy = true;
    var seq = ++S.wizardSeq;
    try {
      var data = await api(API + '/wizard', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(withDevice({ room_id: Number(roomId()), action: 'evaluate' })),
      });
      if (seq !== S.wizardSeq) return;
      applyWizardData(data);
      if (!S.scope && data.scope) {
        S.scope = data.scope;
        renderScope();
      }
      renderWizard();
    } catch (e) {
      // Se conserva el último wizard.
    } finally {
      S.wizardBusy = false;
    }
  }

  function applyWizardData(data) {
    if (!data || typeof data !== 'object') return;
    if (data.wizard !== undefined) S.wizard = data.wizard;
    if (Array.isArray(data.steps)) S.steps = data.steps;
    if (data.wizard_status) S.wizardStatus = data.wizard_status;
    if (data.scope && !S.scope) S.scope = data.scope;
  }

  function startLiveStream() {
    stopLiveStream();
    if (!roomId() || !window.EventSource) {
      startLiveFallback();
      fetchLive();
      return;
    }
    try {
      S.liveSource = new EventSource(API + '/event-stream?room_id=' + roomId() + deviceQuery());
      S.liveSource.addEventListener('live', function (ev) {
        try {
          var data = JSON.parse(ev.data);
          if (data && data.ok !== false && S.tab === 'radar') {
            S.live = data;
            applyRadarRoster(data);
            renderLive();
          }
        } catch (e) { /* ignore */ }
      });
      S.liveSource.onopen = function () { stopLiveFallback(); };
      S.liveSource.onerror = function () { startLiveFallback(); };
    } catch (e) {
      startLiveFallback();
    }
    fetchLive();
  }

  function startLiveFallback() {
    if (S.liveFallbackTimer) return;
    S.liveFallbackTimer = setInterval(function () {
      if (!document.hidden && S.tab === 'radar') fetchLive();
    }, LIVE_FALLBACK_MS);
  }

  function stopLiveFallback() {
    if (S.liveFallbackTimer) clearInterval(S.liveFallbackTimer);
    S.liveFallbackTimer = null;
  }

  function stopLiveStream() {
    if (S.liveSource) {
      try { S.liveSource.close(); } catch (e) { /* ignore */ }
    }
    S.liveSource = null;
    stopLiveFallback();
  }

  function refreshAll() {
    return Promise.all([fetchLive(), fetchScope(), fetchWizard()]);
  }

  function tickLiveAge() {
    if (!S.live || !S.live.raw) return;
    var base = S.live.raw.age_seconds;
    if (base == null) return;
    var serverTs = S.live.server_ts ? Date.parse(S.live.server_ts) : NaN;
    var elapsed = isFinite(serverTs) ? Math.max(0, (Date.now() - serverTs) / 1000) : 0;
    var age = Math.round(Number(base) + elapsed);
    var threshold = Number(S.live.stale_seconds || 30);
    var stale = S.live.raw.stale === true || age > threshold;
    var ageEl = $('detectAge');
    if (ageEl) ageEl.textContent = 'hace ' + age + ' s';
    if (stale && S.live.raw.stale !== true) {
      var clone = Object.assign({}, S.live, {
        raw: Object.assign({}, S.live.raw, { stale: true }),
        stats: Object.assign({}, S.live.stats, { motion_recent: false }),
        // F125.1.7: sin datos frescos no se muestra una distancia local.
        last_distance: null,
        last_distance_age_s: null,
        distance_evidence: S.live.distance_evidence
          ? Object.assign({}, S.live.distance_evidence, { fresh: false })
          : null
      });
      renderDetection(clone);
    }
  }

  function renderError(message) {
    renderDetection(null);
    var host = $('scopeSvg');
    if (host) host.innerHTML = '<div class="scope-empty">No se pudo leer el radar: ' + esc(message) + '</div>';
    var chips = $('studioChips');
    if (chips) chips.innerHTML = '';
    var diag = $('studioDiagnosis');
    if (diag) diag.innerHTML = '';
  }

  function tickPaused() {
    if (!S.lastOkAt) return;
    var ageMs = Date.now() - S.lastOkAt;
    if (ageMs > 6000 && !S.staleShown) renderPaused(true);
  }

  function currentScope() {
    if (!S.scope) return null;
    var sc = S.scope.scope;
    if (!sc) return null;
    if (!S.preview) return sc;
    var copy = JSON.parse(JSON.stringify(sc));
    copy.settings = Object.assign({}, copy.settings, S.preview);
    var maxM = Math.max(1.5,
      num(copy.settings.maximum_range, 2),
      num(copy.stats && copy.stats.p90, 0) + 0.5);
    copy.axes = { max_m: Math.ceil(maxM * 2) / 2, grid_m: 0.5 };
    return copy;
  }

  function render() {
    renderDual();
    if (S.live) renderLive();
    if (S.scope && S.scope.scope) renderScope();
    if (!S.live && (!S.scope || !S.scope.scope)) { renderError('sin datos'); return; }
    renderWizard();
  }

  function renderLive() {
    var live = S.live || liveFromScope(S.scope);
    if (!live) return;
    renderDetection(live);
    renderBuffer(live);
    renderChips(live);
    renderCalibration();
  }

  /** F140: reloj del servidor en ms (el buffer viaja con marcas absolutas). */
  function serverNowMs() {
    var ts = S.live && S.live.server_ts ? Date.parse(S.live.server_ts) : NaN;
    if (!isFinite(ts)) return Date.now();
    if (S.liveSkewTs !== ts) {
      S.liveSkewTs = ts;
      S.liveSkewMs = Date.now() - ts;
    }
    return Date.now() - num(S.liveSkewMs, 0);
  }

  function stripHtml(model) {
    var html = '';
    model.segments.forEach(function (seg) {
      html += '<span class="buffer-seg" style="left:' + seg.left_pct.toFixed(2) + '%;width:' + seg.width_pct.toFixed(2)
        + '%;background:' + seg.color + '"></span>';
    });
    model.distances.forEach(function (d) {
      if (d.left_pct < 0 || d.left_pct > 100) return;
      html += '<span class="buffer-echo ' + d.tone + '" style="left:' + d.left_pct.toFixed(2)
        + '%" title="eco ' + d.distance_m.toFixed(2) + ' m · ' + d.zone + '"></span>';
    });
    html += '<span class="buffer-now" title="ahora"></span>';
    return html;
  }

  function renderBuffer(live) {
    var box = $('bufferBox');
    if (!box) return;
    var buf = live && live.buffer;
    if (!buf || !window.RadarScope || !window.RadarScope.bufferModel) {
      box.classList.add('hidden');
      return;
    }
    box.classList.remove('hidden');
    var now = serverNowMs();
    var model = window.RadarScope.bufferModel(buf, now);
    var pct = $('bufferPct');
    var level = $('bufferLevel');
    var strip = $('bufferStrip');
    var fill = $('bufferFill');
    var reasons = $('bufferReasons');
    var extra = $('outOfRange');
    var history = $('bufferHistoryStrip');

    if (!model) {
      if (pct) { pct.textContent = '—'; pct.className = 'buffer-pct dim'; }
      if (level) level.textContent = 'SIN DATOS';
      if (strip) strip.innerHTML = '';
      if (fill) { fill.style.width = '0%'; fill.className = 'buffer-gauge-fill dim'; }
      if (reasons) reasons.textContent = 'Buffer no disponible para este radar.';
      if (extra) extra.classList.add('hidden');
      return;
    }

    box.className = 'buffer-box ' + model.tone;
    if (pct) {
      pct.textContent = model.hasData ? model.presence_pct + ' %' : '—';
      pct.className = 'buffer-pct ' + model.tone;
    }
    if (level) {
      level.textContent = model.levelLabel
        + (model.current_episode_s > 0 ? ' · ' + model.current_episode_s.toFixed(1) + ' s en curso' : '');
    }
    if (strip) strip.innerHTML = stripHtml(model);
    if (fill) {
      fill.style.width = (model.hasData ? model.presence_pct : 0) + '%';
      fill.className = 'buffer-gauge-fill ' + model.tone;
    }
    var gauge = $('bufferGauge');
    if (gauge) {
      var marks = [model.thresholds.probable_pct, model.thresholds.strong_pct];
      gauge.querySelectorAll('.buffer-mark').forEach(function (m) { m.remove(); });
      marks.forEach(function (value, i) {
        var mark = document.createElement('span');
        mark.className = 'buffer-mark';
        mark.style.left = clampPct(value) + '%';
        mark.title = (i === 0 ? 'umbral probable ' : 'umbral confirmado ') + value + ' %';
        gauge.appendChild(mark);
      });
    }
    if (reasons) {
      reasons.textContent = model.reasons.length
        ? model.reasons.join(' · ')
        : 'sin motivos registrados';
    }
    var oor = model.out_of_range;
    if (extra) {
      if (oor) {
        extra.textContent = '👁 ' + oor.label + '. No cuenta como presencia ni como ausencia.';
        extra.classList.remove('hidden');
      } else {
        extra.classList.add('hidden');
      }
    }
    // F142.1: política DP1/DP9 (observación en shadow, aplicación en enforce).
    var consistencyEl = $('consistencyBox');
    if (consistencyEl) {
      var cons = model.consistency;
      if (cons && cons.status !== 'disabled') {
        var detail = cons.sample_count > 0
          ? ' · ' + cons.outside_count + '/' + cons.sample_count + ' ecos fuera (' + cons.outside_pct + ' %)'
            + (cons.span_s > 0 ? ' en ' + cons.span_s.toFixed(1) + ' s' : '')
          : '';
        var median = cons.median_distance_m != null
          ? ' · mediana ' + cons.median_distance_m.toFixed(2) + ' m'
          : '';
        var authority = cons.authority === 'absent'
          ? ' · autoridad: ' + cons.authority_label
          : '';
        consistencyEl.textContent = '🧭 ' + cons.label + detail + median + authority + '. ' + cons.text;
        consistencyEl.className = 'out-of-range consistency ' + cons.tone;
        consistencyEl.classList.remove('hidden');
      } else {
        consistencyEl.classList.add('hidden');
      }
    }
    if (history) {
      var histModel = window.RadarScope.bufferHistoryModel(buf, now);
      history.innerHTML = histModel ? stripHtml(histModel) : '';
    }
    var from = $('bufferFrom');
    if (from) from.textContent = '−' + model.window_s + ' s';
    var win = $('bufferWindow');
    if (win) win.textContent = String(model.window_s);
    var hwin = $('bufferHistoryWindow');
    if (hwin) hwin.textContent = String(num(buf.history_s, 60));
  }

  function clampPct(v) {
    var n = num(v, 0);
    return Math.max(0, Math.min(100, n));
  }

  function tickBuffer() {
    if (!S.live || document.hidden) return;
    renderBuffer(S.live);
  }

  function renderScope() {
    if (!S.scope || !S.scope.scope) return;
    var sc = S.scope.scope;
    var host = $('scopeSvg');
    if (host && window.RadarScope) {
      var scopeForSvg = currentScope() || sc;
      // F140: el eco fuera de alcance viaja en el bloque `buffer`, no en `scope`.
      if (S.live && S.live.buffer && S.live.buffer.out_of_range) {
        scopeForSvg = Object.assign({}, scopeForSvg, { out_of_range: S.live.buffer.out_of_range });
      }
      host.innerHTML = window.RadarScope.buildSvg(scopeForSvg);
    }
    renderDiagnosis(sc);
    syncControls(sc);
    applyCaps(sc);
    renderActive(sc);
    renderCalibration();
  }

  function calibrationInfo() {
    if (S.live && S.live.calibration) return S.live.calibration;
    if (S.scope && S.scope.calibration) return S.scope.calibration;
    return null;
  }

  function renderCalibration() {
    var box = $('calibrationBox');
    if (!box) return;
    var cal = calibrationInfo();
    if (!cal || !cal.status) {
      box.classList.add('hidden');
      return;
    }
    box.classList.remove('hidden');
    var state = cal.state || {};
    var effective = state.status || '';
    var status = cal.status;
    var isError = status === 'error' || effective === 'error' || status === 'missing';
    var isInvalidReported = status === 'invalid_reported';
    var isUnstable = !!cal.reported_unstable;
    var isUnknown = status === 'unknown';
    var isConverging = !isError && !isInvalidReported && !isUnstable && !isUnknown
      && (status === 'mismatch' || effective === 'converging');
    var tone = status === 'applied' && !isError && !isConverging ? 'ok' : (isError ? 'bad' : 'warn');
    box.className = 'calibration-box ' + tone;

    var labels = {
      maximum_range: 'alcance',
      minimum_range: 'mínimo',
      radar_sensitivity: 'sensibilidad',
      detection_delay: 'retardo',
      fading_time: 'fading'
    };
    var differences = cal.differences || [];
    var diffText = differences.map(function (d) { return labels[d.key] || d.key; }).join(', ');
    var title = $('calibrationTitle');
    var badge = $('calibrationBadge');
    var sub = $('calibrationSub');
    var btn = $('btnReapplyCalibration');

    if (status === 'missing') {
      if (title) title.textContent = 'Sin calibración guardada';
      if (badge) { badge.textContent = 'SIN CALIBRACIÓN'; badge.className = 'badge warn'; }
      if (sub) sub.textContent = 'La ficha del radar no tiene una calibración válida; no se inventa ningún valor.';
      if (btn) btn.classList.add('hidden');
      return;
    }
    if (btn) btn.classList.remove('hidden');

    if (isInvalidReported) {
      var maxReported = cal.reported && cal.reported.maximum_range != null
        ? Number(cal.reported.maximum_range) : null;
      var reasonText = cal.invalid_reason ? String(cal.invalid_reason) : 'configuración fuera de rango';
      if (title) title.textContent = 'Reporte inválido del radar';
      if (badge) { badge.textContent = 'REPORTE INVÁLIDO'; badge.className = 'badge warn'; }
      if (sub) sub.textContent = 'El radar publica un valor imposible (' + reasonText
        + (maxReported != null ? ' · máximo ' + maxReported.toFixed(2) + ' m' : '')
        + '). No se modifica la calibración guardada: revisa el broker/converter Zigbee2MQTT.';
      return;
    }
    if (isUnstable) {
      var variants = (cal.reported_variants || []).slice(0, 3).map(function (v) {
        return Number(v.maximum_range).toFixed(2) + ' m';
      }).join(' / ');
      if (title) title.textContent = 'Reportes contradictorios del radar';
      if (badge) { badge.textContent = 'REPORTE INESTABLE'; badge.className = 'badge warn'; }
      if (sub) sub.textContent = 'El radar alterna entre configuraciones distintas'
        + (variants ? ' (' + variants + ')' : '')
        + '. No se evalúa una calibración estable: revisa el dispositivo y el converter Zigbee2MQTT.';
      return;
    }
    if (isUnknown) {
      if (title) title.textContent = 'Sin datos recientes del radar';
      if (badge) { badge.textContent = 'SIN DATOS'; badge.className = 'badge warn'; }
      if (sub) sub.textContent = 'No hay un reporte reciente para comparar con la calibración guardada.';
      return;
    }
    if (status === 'applied' && effective !== 'error' && effective !== 'converging') {
      if (title) title.textContent = 'Calibración aplicada';
      if (badge) { badge.textContent = 'OK'; badge.className = 'badge ok'; }
      if (sub) {
        sub.textContent = 'El radar reporta exactamente la configuración guardada en la BD.';
        if (cal.reported_invalid) {
          sub.textContent += ' Algún reporte aislado trajo un valor inválido ('
            + (cal.reported_invalid_reason || 'fuera de rango')
            + '); se usa la última lectura válida y no se cambia la calibración.';
        }
      }
    } else if (isError) {
      if (title) title.textContent = 'No se pudo aplicar la calibración';
      if (badge) { badge.textContent = 'ERROR'; badge.className = 'badge warn'; }
      if (sub) sub.textContent = (state.last_error ? 'Último error: ' + state.last_error + '. ' : '')
        + 'El sistema no deja el radar con una configuración distinta: revisa el perfil y pulsa «Reaplicar».';
    } else {
      if (title) title.textContent = 'Convergiendo a la calibración guardada';
      if (badge) { badge.textContent = 'CONVERGIENDO'; badge.className = 'badge warn'; }
      if (sub) sub.textContent = 'El radar reporta distinto (' + (diffText || 'configuración') + '). '
        + 'Se está re-aplicando automáticamente la calibración de la BD.';
    }
  }

  async function reapplyCalibration() {
    if (!roomId() || S.busy) return;
    setBusy(true, 'Reaplicando calibración guardada…');
    var out = $('calibrationDirect');
    try {
      var data = await api(API + '/reapply', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(withDevice({ room_id: roomId() }))
      });
      if (data.calibration) {
        S.live = Object.assign({}, S.live || {}, { calibration: data.calibration });
      }
      if (out) out.textContent = 'Calibración guardada publicada y confirmada por push.';
      var okStatus = $('applyStatus');
      if (okStatus) okStatus.textContent = 'Calibración guardada reaplicada.';
      toast('Calibración guardada reaplicada');
      await refreshAll();
    } catch (e) {
      if (out) out.textContent = 'No se pudo reaplicar: ' + e.message;
      var errStatus = $('applyStatus');
      if (errStatus) errStatus.textContent = 'No se pudo reaplicar: ' + e.message;
      toast(e.message);
    } finally {
      setBusy(false);
    }
  }

  async function directRead() {
    var out = $('calibrationDirect');
    if (!roomId()) return;
    if (out) out.textContent = 'Consultando el estado directo al radar…';
    try {
      var data = await api(API + '/direct?room_id=' + roomId() + deviceQuery(), { cache: 'no-store' });
      var d = data.direct || {};
      if (!d.ok) {
        if (out) out.textContent = 'Lectura directa: ' + (d.error || 'sin datos');
        return;
      }
      var s = d.settings || {};
      var payload = d.payload || {};
      var directDistance = d.target_distance != null ? Number(d.target_distance) : null;
      var directMax = s.maximum_range != null ? Number(s.maximum_range) : null;
      var directOutside = directDistance != null && directMax != null && isFinite(directDistance) && isFinite(directMax)
        && Math.round(directDistance * 100) > Math.round(directMax * 100);
      var parts = [
        'presencia=' + String(d.presence),
        'distancia=' + (directDistance != null ? directDistance.toFixed(2) + ' m' : '—')
          + (directOutside ? ' (fuera de alcance)' : ''),
        'alcance=' + (directMax != null ? directMax.toFixed(2) + ' m' : '—'),
        'mínimo=' + (s.minimum_range != null ? Number(s.minimum_range).toFixed(2) + ' m' : '—'),
        'LQI=' + (payload.linkquality != null ? payload.linkquality : '—')
      ];
      if (out) out.textContent = 'Lectura directa: ' + parts.join(' · ');
      if (data.calibration) {
        S.live = Object.assign({}, S.live || {}, { calibration: data.calibration });
        renderCalibration();
      }
    } catch (e) {
      if (out) out.textContent = 'Lectura directa falló: ' + e.message;
    }
  }

  function renderDetection(sc) {
    var banner = $('radarDetection');
    if (!banner) return;
    var model = (window.RadarScope && window.RadarScope.detectionModel)
      ? window.RadarScope.detectionModel(sc)
      : { tone: 'dim', icon: '…', title: 'SIN DATOS', subtitle: 'Sin datos del radar.', ageSeconds: null };
    banner.className = 'detect-banner ' + (model.tone || 'dim');
    var icon = $('detectIcon');
    if (icon) icon.textContent = model.icon || '…';
    var title = $('detectTitle');
    if (title) title.textContent = model.title || 'SIN DATOS';
    var sub = $('detectSub');
    if (sub) sub.textContent = model.subtitle || '';
    var age = $('detectAge');
    if (age) age.textContent = model.ageSeconds != null ? 'hace ' + Math.round(model.ageSeconds) + ' s' : '—';
    renderOperational(sc);
  }

  function renderOperational(sc) {
    var host = $('detectPolicy');
    if (!host) return;
    var model = (window.RadarScope && window.RadarScope.operationalModel)
      ? window.RadarScope.operationalModel(sc)
      : { tone: 'dim', state: 'NONE', title: 'SIN DECISIÓN', detail: 'Sin decisión operativa.' };
    host.className = 'detect-policy ' + (model.tone || 'dim');
    var dot = model.tone === 'ok' ? 'ok' : model.tone === 'warn' ? 'warn' : model.tone === 'bad' ? 'bad' : 'dim';
    host.innerHTML = '<span class="dot ' + dot + '"></span>'
      + '<strong>' + esc(model.title || 'SIN DECISIÓN') + '</strong>'
      + '<span class="policy-detail">' + esc(model.detail || '') + '</span>';
  }

  function renderChips(sc) {
    var host = $('studioChips');
    if (!host) return;
    var dev = sc.device || (S.scope && S.scope.device) || {};
    var settings = sc.settings || {};
    var age = sc.raw && sc.raw.age_seconds != null ? sc.raw.age_seconds + ' s' : '—';
    var mode = sc.presence_mode || '—';
    var chest = [
      '<span class="pill ' + (dev.health === 'online' ? 'ok' : dev.health === 'stale' ? 'warn' : 'dim') + '">'
        + esc(dev.label || 'RADAR') + ' · ' + esc(dev.health || '—') + '</span>',
      '<span class="pill dim">último push ' + esc(age) + '</span>',
      '<span class="pill dim">modo ' + esc(mode) + '</span>'
    ];
    if (settings.maximum_range != null) {
      chest.push('<span class="pill dim">alcance ' + Number(settings.maximum_range).toFixed(2) + ' m</span>');
    }
    if (settings.radar_sensitivity != null) {
      var sensCap = S.caps && JSON.parse(S.caps).sens_max != null ? JSON.parse(S.caps).sens_max : 9;
      chest.push('<span class="pill dim">sens ' + Math.round(settings.radar_sensitivity) + '/' + sensCap + '</span>');
    }
    if (sc.profile && sc.profile.label) {
      chest.push('<span class="pill dim" title="Modelo identificado del radar">' + esc(sc.profile.label) + '</span>');
    }
    if (sc.door_state) {
      chest.push('<span class="pill ' + (sc.door_state === 'OPEN' ? 'warn' : 'dim') + '">puerta ' + esc(sc.door_state) + '</span>');
    }
    if (sc.pipeline && sc.pipeline.enabled === true && sc.pipeline.healthy === false) {
      chest.push('<span class="pill warn" title="' + esc(sc.pipeline.reason || '') + '">ingesta Zigbee detenida</span>');
    }
    host.innerHTML = chest.join('');
  }

  function renderDiagnosis(sc) {
    var host = $('studioDiagnosis');
    if (!host) return;
    var items = sc.diagnosis || [];
    if (!items.length) {
      host.innerHTML = '<div class="check"><span class="dot ok"></span> Sin incidencias detectadas.</div>';
      return;
    }
    host.innerHTML = items.map(function (item) {
      var cls = item.severity === 'error' ? 'bad' : item.severity === 'warn' ? 'warn' : 'ok';
      return '<div class="check"><span class="dot ' + cls + '"></span> ' + esc(item.message) + '</div>';
    }).join('');
  }

  /**
   * F142: los límites de los sliders salen del modelo del radar que informa el
   * servidor (`dp_caps`). No se codifican aquí los límites de un modelo.
   */
  function applyCaps(sc) {
    var caps = sc && sc.dp_caps ? sc.dp_caps : null;
    if (!caps) return;
    var sens = $('sensRange');
    var range = $('rangeRange');
    var min = $('minRange');
    var delay = $('delayRange');
    var fading = $('fadingRange');
    if (sens) {
      sens.min = String(caps.sens_min != null ? caps.sens_min : sens.min);
      sens.max = String(caps.sens_max != null ? caps.sens_max : sens.max);
    }
    if (range) {
      if (caps.far_min != null) range.min = String(caps.far_min / 100);
      if (caps.far_max != null) range.max = String(caps.far_max / 100);
      if (caps.far_step_m != null) range.step = String(caps.far_step_m);
    }
    if (min) {
      if (caps.near_min != null) min.min = String(caps.near_min / 100);
      if (caps.far_max != null) min.max = String(caps.far_max / 100);
      if (caps.near_step_m != null) min.step = String(caps.near_step_m);
    }
    if (delay) {
      if (caps.delay_min_s != null) delay.min = String(caps.delay_min_s);
      if (caps.delay_max_s != null) delay.max = String(caps.delay_max_s);
      if (caps.delay_step_s != null) delay.step = String(caps.delay_step_s);
    }
    if (fading) {
      if (caps.fading_min_s != null) fading.min = String(caps.fading_min_s);
      if (caps.fading_max_s != null) fading.max = String(caps.fading_max_s);
      if (caps.fading_step_s != null) fading.step = String(caps.fading_step_s);
    }
    if (S.caps !== JSON.stringify(caps)) {
      S.caps = JSON.stringify(caps);
      updateSliderLabels();
    }
  }

  function syncControls(sc) {
    var settings = sc.settings || {};
    var sens = $('sensRange');
    var range = $('rangeRange');
    var min = $('minRange');
    var delay = $('delayRange');
    var fading = $('fadingRange');
    if (!S.preview) {
      if (sens && settings.radar_sensitivity != null) sens.value = String(Math.round(settings.radar_sensitivity));
      if (range && settings.maximum_range != null) range.value = String(settings.maximum_range);
      if (min && settings.minimum_range != null) min.value = String(settings.minimum_range);
      if (delay && settings.detection_delay != null) delay.value = String(settings.detection_delay);
      if (fading && settings.fading_time != null) fading.value = String(settings.fading_time);
    }
    updateSliderLabels();
    var suggestRange = sc.suggestions && sc.suggestions.maximum_range;
    var rangeHint = $('rangeHint');
    if (rangeHint) {
      if (suggestRange && suggestRange.value != null) {
        rangeHint.textContent = 'Sugerido: ' + Number(suggestRange.value).toFixed(2) + ' m ('
          + (suggestRange.reason === 'walk_boundary' ? 'borde medido' : 'huella observada') + ').';
      } else {
        rangeHint.textContent = 'Mueve el slider: el círculo cambia al instante, pero el radar solo recibe el cambio al pulsar Aplicar.';
      }
    }
    var sensSug = sc.suggestions && sc.suggestions.radar_sensitivity;
    var sensHint = $('sensHint');
    if (sensHint) {
      if (sensSug && sensSug.value != null) {
        var reasons = {
          detects_reliably: 'detecta de forma fiable',
          motion_without_presence: 'hay movimiento pero no confirma presencia',
          no_motion_no_presence: 'no se ha visto movimiento ni presencia',
          presence_without_motion: 'hay presencia pero pocos ecos de movimiento',
          marginal: 'detección justa',
          no_motion: 'sin movimiento en la ventana'
        };
        sensHint.textContent = 'Sugerido: ' + sensSug.value + '/9 · ' + (reasons[sensSug.reason] || sensSug.reason) + '.';
      } else {
        sensHint.textContent = 'La sensibilidad alta detecta más, pero también puede disparar falsos positivos.';
      }
    }
    var applyStatus = $('applyStatus');
    if (applyStatus && S.preview) applyStatus.textContent = 'Cambios sin aplicar. Pulsa «Aplicar al radar».';
  }

  function updateSliderLabels() {
    var sens = $('sensRange');
    var range = $('rangeRange');
    var sensOut = $('sensOut');
    var rangeOut = $('rangeOut');
    if (sens && sensOut) {
      var label = window.RadarScope ? window.RadarScope.sensitivityLabel(sens.value) : '';
      var sensMax = sens.max || '9';
      sensOut.textContent = Math.round(num(sens.value, 7)) + '/' + sensMax + ' · ' + label;
    }
    if (range && rangeOut) rangeOut.textContent = Number(range.value).toFixed(2) + ' m';
    var min = $('minRange');
    var minOut = $('minOut');
    if (min && minOut) minOut.textContent = Number(min.value).toFixed(2) + ' m';
    var delay = $('delayRange');
    var delayOut = $('delayOut');
    if (delay && delayOut) delayOut.textContent = Number(delay.value).toFixed(2) + ' s';
    var fading = $('fadingRange');
    var fadingOut = $('fadingOut');
    if (fading && fadingOut) fadingOut.textContent = Number(fading.value).toFixed(1) + ' s';
  }

  function parsedCaps() {
    try {
      return S.caps ? JSON.parse(S.caps) : null;
    } catch (e) {
      return null;
    }
  }

  /** F125.1.7: el radar sólo admite la rejilla de su modelo (p. ej. 0,10 m). */
  function snapToStep(value, step, base) {
    var v = Number(value);
    var s = Number(step);
    var b = Number(base);
    if (!isFinite(v)) return value;
    if (!isFinite(s) || s <= 0) return v;
    if (!isFinite(b)) b = 0;
    var snapped = b + Math.round((v - b) / s) * s;
    return Math.round(snapped * 1000) / 1000;
  }

  function readControls() {
    var caps = parsedCaps() || {};
    var out = {
      radar_sensitivity: Math.round(num($('sensRange') && $('sensRange').value, 7)),
      maximum_range: snapToStep(
        num($('rangeRange') && $('rangeRange').value, 6),
        caps.far_step_m != null ? caps.far_step_m : 0.1,
        caps.far_min != null ? caps.far_min / 100 : 0
      ),
      minimum_range: snapToStep(
        num($('minRange') && $('minRange').value, 0.6),
        caps.near_step_m != null ? caps.near_step_m : 0.1,
        caps.near_min != null ? caps.near_min / 100 : 0
      ),
      detection_delay: snapToStep(
        num($('delayRange') && $('delayRange').value, 0.1),
        caps.delay_step_s != null ? caps.delay_step_s : 0.1,
        0
      ),
      fading_time: snapToStep(
        num($('fadingRange') && $('fadingRange').value, 15.5),
        caps.fading_step_s != null ? caps.fading_step_s : 5,
        0
      )
    };
    return out;
  }

  function markPending() {
    S.preview = readControls();
    S.dirty = deviceId();
    updateSliderLabels();
    renderTarget();
    render();
  }

  function renderWizard() {
    var host = $('wizardSteps');
    var summary = $('wizardSummary');
    var statusEl = $('wizardStatus');
    if (!host || !window.RadarWizard) return;
    var steps = S.steps || [];
    if (!steps.length) {
      host.innerHTML = '<div class="hint">Ajusta el perfil y pulsa «Aplicar al radar» para iniciar la calibración guiada.</div>';
      if (summary) summary.innerHTML = '';
      return;
    }
    var current = S.wizard ? (S.wizard.current_step || '') : 'profile';
    var html = '';
    steps.forEach(function (step) {
      var visual = window.RadarWizard.visualStatus(step.status);
      var model = window.RadarWizard.actionModel(step);
      var lines = window.RadarWizard.detailLines(step);
      var isCurrent = step.id === current;
      html += '<div class="wstep ' + esc(visual) + '">'
        + '<div class="wstep-num">' + esc(window.RadarWizard.statusIcon(step.status)) + '</div>'
        + '<div class="wstep-body">'
        + '<div class="wstep-title">' + esc(step.title)
        + ' <span class="pill ' + (visual === 'passed' ? 'ok' : visual === 'failed' ? 'bad' : visual === 'awaiting_decision' ? 'warn' : 'dim') + '">'
        + esc(window.RadarWizard.statusLabel(step.status)) + '</span></div>'
        + '<div class="wstep-desc">' + esc(step.description || '') + '</div>';
      if (isCurrent && model.note) {
        html += '<div class="wstep-detail">' + esc(model.note) + '</div>';
      }
      lines.forEach(function (line) {
        html += '<div class="wstep-detail"><span class="line">' + esc(line) + '</span></div>';
      });
      if (isCurrent && model.buttons.length) {
        html += '<div class="wstep-actions">';
        model.buttons.forEach(function (btn) {
          html += '<button class="' + (btn.primary ? 'primary' : 'ghost') + '" data-wizard="' + esc(btn.action) + '"'
            + (btn.value != null ? ' data-value="' + esc(btn.value) + '"' : '') + '>' + esc(btn.label) + '</button>';
        });
        html += '</div>';
      }
      html += '</div></div>';
    });
    host.innerHTML = html;
    if (statusEl) {
      statusEl.textContent = S.wizard && S.wizard.status === 'config_changed'
        ? 'La configuración del radar ha cambiado. Vuelve a aplicar el perfil para reiniciar.'
        : '';
    }
    if (summary) {
      summary.innerHTML = (S.wizard && S.wizard.status === 'done' && S.wizard.summary)
        ? renderWizardSummary(S.wizard.summary) : '';
    }
  }

  function renderWizardSummary(sum) {
    if (!sum) return '';
    var rows = [];
    if (sum.settings) {
      rows.push(['Perfil', 'sens ' + sum.settings.radar_sensitivity + '/9 · alcance '
        + sum.settings.maximum_range + ' m · mín ' + sum.settings.minimum_range
        + ' m · delay ' + sum.settings.detection_delay + ' s']);
    }
    if (sum.walk && sum.walk.loss_distance != null) {
      rows.push(['Paseo', 'pérdida a ' + Number(sum.walk.loss_distance).toFixed(2) + ' m']);
    }
    if (sum.sensitivity) {
      var dec = sum.sensitivity.decision || '—';
      var rec = sum.sensitivity.recommendation && sum.sensitivity.recommendation.value != null
        ? ' · ' + sum.sensitivity.recommendation.value + '/9' : '';
      rows.push(['Sensibilidad', dec + rec]);
    }
    if (sum.finished_at) rows.push(['Fin', sum.finished_at]);
    return '<div class="wizard-summary"><h3>Radar calibrado</h3>'
      + rows.map(function (r) {
        return '<div class="techrow"><span>' + esc(r[0]) + '</span><span>' + esc(r[1]) + '</span></div>';
      }).join('') + '</div>';
  }

  async function postWizard(action, extra) {
    var body = withDevice(Object.assign({ room_id: roomId(), action: action, operator: operator() }, extra || {}));
    return await api(API + '/wizard', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
  }

  async function wizardAction(action, extra, statusEl) {
    if (S.busy) return null;
    setBusy(true, 'Ejecutando…');
    try {
      var data = await postWizard(action, extra);
      applyWizardData(data);
      if (data && data.scope) S.scope = data.scope;
      render();
      refreshAll();
      return data;
    } catch (e) {
      if (e.data && typeof e.data === 'object') applyWizardData(e.data);
      if (statusEl) statusEl.textContent = e.message;
      render();
      return null;
    } finally {
      setBusy(false);
    }
  }

  function renderActive(sc) {
    var state = S.active || (sc && sc.active_operation) || null;
    var auto = !!(state && state.action === 'auto_range');
    var soaking = !!(state && state.action === 'soak');
    var reentry = !!(state && state.action === 'reentry');
    toggle('btnAutoRangeStart', !auto);
    toggle('btnAutoRangeFinish', auto);
    toggle('btnAutoRangeCancel', auto);
    toggle('btnSoakStart', !soaking);
    toggle('btnSoakCancel', soaking);
    toggle('btnReentryMark', !reentry);
    toggle('btnReentryCheck', reentry);
    var ar = $('autoRangeStatus');
    if (ar) {
      if (auto) {
        ar.textContent = state.phase === 'walking'
          ? 'Paseo en curso desde ' + shortTime(state.started_at) + '. Aléjate hasta que deje de detectarte.'
          : 'Operación de alcance en curso.';
      } else if (!ar.textContent) {
        ar.textContent = '';
      }
    }
    var sk = $('soakStatus');
    if (sk) {
      if (soaking) sk.textContent = 'Reposo en curso desde ' + shortTime(state.started_at) + '. Reducciones: ' + (state.reductions || 0) + '/6.';
      else if (!sk.textContent) sk.textContent = '';
    }
    var re = $('reentryStatus');
    if (re) {
      if (reentry) re.textContent = 'Esperando una presencia nueva desde ' + shortTime(state.started_at) + '.';
      else if (!re.textContent) re.textContent = '';
    }
  }

  function toggle(id, show) {
    var el = $(id);
    if (el) el.classList.toggle('hidden', !show);
  }

  function shortTime(iso) {
    if (!iso) return '—';
    var s = String(iso).replace('T', ' ').replace('Z', '');
    return s.slice(11, 19) || s;
  }

  // ── acciones ─────────────────────────────────────────────────────────
  function motionTest() {
    if (S.motionTimer) return;
    var el = $('motionTestStatus');
    var btn = $('btnMotionTest');
    var start = Date.now();
    if (btn) btn.disabled = true;
    if (el) el.textContent = 'Muévete delante del radar. Quedan 10 s…';
    S.motionTimer = setInterval(function () {
      var left = Math.max(0, 10 - Math.floor((Date.now() - start) / 1000));
      if (el && left > 0) el.textContent = 'Muévete delante del radar. Quedan ' + left + ' s…';
      if (left <= 0) {
        clearInterval(S.motionTimer);
        S.motionTimer = null;
        evaluateMotionTest();
      }
    }, 1000);
  }

  async function evaluateMotionTest() {
    await fetchScope();
    var sc = S.scope && S.scope.scope;
    var el = $('motionTestStatus');
    var btn = $('btnMotionTest');
    if (btn) btn.disabled = false;
    if (!sc) return;
    var moves = (sc.series || []).filter(function (p) { return Number(p.age_s) <= 10; }).length;
    var pres = (sc.presence_series || []).filter(function (p) { return Number(p.age_s) <= 10; }).length;
    if (moves > 0 || pres > 0) {
      if (el) el.textContent = 'Detectado: ' + moves + ' ecos de distancia y ' + pres + ' reportes de presencia en 10 s.';
    } else {
      if (el) el.textContent = 'No se ha detectado movimiento ni presencia en 10 s. Revisa alimentación, LQI, sensibilidad y colocación.';
    }
  }

  async function applyProfile() {
    if (!S.scope || S.busy) return;
    var settings = S.preview || readControls();
    var requestedRange = settings.maximum_range;
    setBusy(true, 'Aplicando al radar…');
    try {
      var data = await api(API + '/profile', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(withDevice({ room_id: roomId(), settings: settings }))
      });
      S.scope = data.scope;
      S.preview = null;
      S.active = null;
      S.dirty = 0;
      try {
        var w = await postWizard('profile_applied');
        applyWizardData(w);
        if (w && w.scope) S.scope = w.scope;
      } catch (we) {
        toast('Perfil aplicado, pero no se pudo iniciar la guía: ' + we.message);
      }
      // F125.1.7: el radar confirma el valor de SU rejilla (1,35 → 1,40). Se
      // muestra lo aplicado, no lo solicitado, para no aparentar otra cosa.
      var appliedSettings = (data.scope && data.scope.scope && data.scope.scope.settings) || {};
      var appliedRange = appliedSettings.maximum_range != null ? Number(appliedSettings.maximum_range) : null;
      var st = $('applyStatus');
      if (st) {
        st.textContent = appliedRange != null && requestedRange != null
          && Math.abs(appliedRange - Number(requestedRange)) >= 0.005
            ? 'Aplicado y confirmado por push. Solicitado ' + Number(requestedRange).toFixed(2)
              + ' m → el radar aplica ' + appliedRange.toFixed(2) + ' m (rejilla del modelo).'
            : 'Aplicado y confirmado por push.';
      }
      render();
      refreshAll();
      toast('Perfil aplicado; calibración guiada reiniciada');
    } catch (e) {
      if (e.data && e.data.scope) S.scope = e.data.scope;
      if (!handleBusyError(e)) {
        var st2 = $('applyStatus');
        if (st2) st2.textContent = e.message;
        toast(e.message);
      }
      render();
    } finally {
      setBusy(false);
    }
  }

  async function restoreBaseline() {
    if (S.busy) return;
    var b = (S.scope && S.scope.baseline) || {
      maximum_range: 6.0, minimum_range: 0.6, radar_sensitivity: 7,
      detection_delay: 0.1, fading_time: 15.5
    };
    S.preview = b;
    render();
    await applyProfile();
  }

  async function autotune(action, extra, statusEl, successText) {
    if (S.busy) return null;
    setBusy(true, 'Ejecutando…');
    try {
      var body = withDevice(Object.assign({ room_id: roomId(), action: action, operator: operator() }, extra || {}));
      var data = await api(API + '/autotune', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
      });
      if (data.scope) S.scope = data.scope;
      if (data.state !== undefined) S.active = data.state;
      if (successText && statusEl) statusEl.textContent = successText;
      render();
      return data;
    } catch (e) {
      if (e.data && e.data.scope) S.scope = e.data.scope;
      if (!handleBusyError(e) && statusEl) statusEl.textContent = e.message;
      render();
      return null;
    } finally {
      setBusy(false);
    }
  }

  function setBusy(on, message) {
    S.busy = !!on;
    if (S.busyTimer) {
      clearInterval(S.busyTimer);
      S.busyTimer = null;
    }
    if (on) {
      S.liveSeq++;
      S.scopeSeq++;
      S.wizardSeq++;
      S.busyStarted = Date.now();
      S.busyMessage = message || '';
      var initial = $('applyStatus');
      if (S.busyMessage && initial) initial.textContent = S.busyMessage;
      if (S.busyMessage) {
        S.busyTimer = setInterval(function () {
          if (!S.busy) return;
          var st = $('applyStatus');
          if (!st) return;
          var seconds = Math.round((Date.now() - S.busyStarted) / 1000);
          if (seconds >= 2) st.textContent = S.busyMessage + ' (' + seconds + ' s)';
        }, 1000);
      }
    } else {
      S.busyMessage = '';
    }
    Array.prototype.forEach.call(document.querySelectorAll('#view-radar button'), function (b) {
      // F181.1: durante una escritura tampoco se puede cambiar de radar.
      b.disabled = !!on;
    });
    var roomSel = $('roomSel');
    if (roomSel) roomSel.disabled = !!on;
    var radarSel = $('radarSel');
    if (radarSel) radarSel.disabled = !!on;
    Array.prototype.forEach.call(document.querySelectorAll('#radarCards .rcard'), function (b) {
      b.disabled = !!on;
    });
    if (on) {
      var radar = currentRadar();
      S.writeTarget = {
        room_id: roomId(),
        device_id: deviceId(),
        label: radar ? radarName(radar) : ''
      };
      renderWriteLabels();
    } else {
      S.writeTarget = null;
      renderWriteLabels();
    }
  }

  /** F181.1: los botones nombran el radar objetivo en salas con dos radares. */
  /**
   * F181.1: la sala también viaja en la URL (`?room=<code|id>`), para que un
   * enlace de soporte abra la misma habitación y el mismo radar.
   */
  function applyUrlRoom(attempt) {
    attempt = attempt || 0;
    var sel = $('roomSel');
    if (!sel) return;
    var wanted = '';
    try { wanted = new URLSearchParams(location.search).get('room') || ''; } catch (e) { wanted = ''; }
    if (wanted === '') return;
    if (!sel.options.length) {
      if (attempt < 12) setTimeout(function () { applyUrlRoom(attempt + 1); }, 300);
      return;
    }
    var match = null;
    Array.prototype.forEach.call(sel.options, function (o) {
      if (match) return;
      var text = String(o.textContent || '');
      if (String(o.value) === wanted || text.indexOf(wanted + ' ·') === 0 || text.split(' ·')[0].trim() === wanted) {
        match = o;
      }
    });
    if (!match) {
      if (attempt < 12) setTimeout(function () { applyUrlRoom(attempt + 1); }, 300);
      return;
    }
    if (sel.value === match.value) return;
    sel.value = match.value;
    sel.dispatchEvent(new Event('change'));
  }

  var DEFAULT_LABELS = {
    btnApplyProfile: 'Aplicar al radar',
    btnReapplyCalibration: 'Reaplicar calibración guardada',
    btnBaseline: 'Restaurar ajustes iniciales',
    btnRestore: 'Restaurar ajustes desde la operación',
    btnWizardReset: 'Reiniciar'
  };

  function renderWriteLabels() {
    var radar = currentRadar();
    if (!multi() && !S.writeTarget) {
      // Una sala de un solo radar conserva los textos de siempre.
      Object.keys(DEFAULT_LABELS).forEach(function (id) {
        var el = $(id);
        if (el && el.textContent !== DEFAULT_LABELS[id]) el.textContent = DEFAULT_LABELS[id];
      });
      return;
    }
    if (!radar) return;
    var name = radarName(radar);
    var map = {
      btnApplyProfile: 'Aplicar a ' + name,
      btnReapplyCalibration: 'Reaplicar en ' + name,
      btnBaseline: 'Restaurar ajustes de ' + name,
      btnRestore: 'Restaurar ajustes de ' + name + ' desde la operación',
      btnWizardReset: 'Reiniciar guía de ' + name
    };
    Object.keys(map).forEach(function (id) {
      var el = $(id);
      if (el && el.textContent !== map[id]) el.textContent = map[id];
    });
  }

  async function autoRangeStart() {
    var el = $('autoRangeStatus');
    var data = await autotune('auto_range_start', {}, el);
    if (data) {
      S.active = data.state;
      if (el) el.textContent = data.instruction || 'Paseo iniciado.';
      render();
    }
  }

  async function autoRangeFinish() {
    var el = $('autoRangeStatus');
    var data = await autotune('auto_range_finish', {}, el);
    if (data) {
      S.active = null;
      if (el) {
        el.textContent = 'Borde medido: ' + Number(data.boundary.distance_m).toFixed(2)
          + ' m · alcance aplicado: ' + Number(data.applied_maximum_range).toFixed(2) + ' m.';
      }
      toast('Alcance calibrado por paseo');
      render();
    }
  }

  async function sensitivityAnalyze() {
    var el = $('sensitivityStatus');
    var data = await autotune('sensitivity_recommend', {}, el);
    if (data && data.recommendation) {
      S.recommendation = data.recommendation;
      var r = data.recommendation;
      if (el) {
        el.textContent = 'Sugerencia: ' + (r.value == null ? '—' : r.value + '/9')
          + ' · ' + r.reason + ' · ' + (r.stats ? r.stats.moves + ' ecos/' + r.stats.window_seconds + ' s' : '');
      }
      toggle('btnSensitivityApply', r.value != null);
      render();
    }
  }

  async function sensitivityApply() {
    if (!S.recommendation || S.recommendation.value == null) return;
    var el = $('sensitivityStatus');
    var data = await autotune('sensitivity_apply', { value: S.recommendation.value }, el);
    if (data) {
      if (el) el.textContent = 'Sensibilidad aplicada: ' + S.recommendation.value + '/9.';
      toggle('btnSensitivityApply', false);
      toast('Sensibilidad aplicada y confirmada');
      render();
    }
  }

  async function soakStart() {
    var el = $('soakStatus');
    var data = await autotune('soak_start', {}, el);
    if (data) {
      S.active = data.state;
      S.lastSoak = Date.now();
      if (el) el.textContent = data.instruction || 'Reposo iniciado.';
      render();
    }
  }

  async function soakCheck() {
    var el = $('soakStatus');
    var data = await autotune('soak_check', {}, el);
    if (!data) return;
    if (data.result === 'reducing') {
      S.active = data.state;
      S.lastSoak = Date.now();
      if (el) el.textContent = data.message || 'Alcance reducido. Sigue fuera.';
      render();
      return;
    }
    if (data.result === 'clear') {
      S.active = null;
      if (el) el.textContent = data.message || 'Reposo correcto.';
      toast('Exterior verificado: no detecta fuera');
      render();
      return;
    }
    if (data.result === 'stopped') {
      S.active = data.state || null;
      if (el) el.textContent = data.message || 'No se pudo dejar de detectar fuera.';
      render();
      return;
    }
    if (data.verdict) {
      var v = data.verdict;
      if (el) {
        el.textContent = v.result === 'inconclusive' && v.reason === 'too_early'
          ? 'Esperando ' + (v.remaining_seconds != null ? v.remaining_seconds : '?') + ' s de reposo…'
          : 'Reposo: ' + (v.reason || v.result) + (v.remaining_seconds != null ? ' · ' + v.remaining_seconds + ' s' : '');
      }
    }
    if (data.state) S.active = data.state;
    render();
  }

  async function reentryMark() {
    var el = $('reentryStatus');
    var data = await autotune('reentry_mark', {}, el);
    if (data) {
      S.active = data.state;
      if (el) el.textContent = data.instruction || 'Salida marcada. Entra ahora.';
      render();
    }
  }

  async function reentryCheck() {
    var el = $('reentryStatus');
    var data = await autotune('reentry_check', {}, el);
    if (data) {
      if (data.result === 'entered') {
        S.active = null;
        if (el) el.textContent = data.message || 'Reentrada verificada.';
        toast('Reentrada verificada');
      } else if (data.result === 'timeout') {
        S.active = null;
        if (el) el.textContent = data.message || 'No ha llegado presencia nueva.';
      } else if (el && data.verdict) {
        el.textContent = 'Esperando presencia… ' + (data.verdict.remaining_seconds != null ? data.verdict.remaining_seconds + ' s' : '');
      }
      render();
    }
  }

  async function cancelActive() {
    var data = await autotune('cancel', {}, $('applyStatus'));
    if (data) {
      S.active = null;
      toast('Operación cancelada');
      render();
    }
  }

  async function restoreFromToolbar() {
    var data = await autotune('restore', {}, $('applyStatus'));
    if (data) {
      S.active = null;
      toast('Ajustes iniciales restaurados');
      render();
    }
  }

  // ── polling ──────────────────────────────────────────────────────────
  function startPolling() {
    stopPolling();
    startLiveStream();
    startLiveFallback();
    fetchLive();
    fetchScope();
    fetchWizard();
    S.timer = setInterval(function () {
      if (document.hidden || S.busy || S.tab !== 'radar') return;
      fetchScope();
    }, POLL_MS);
    S.wizardTimer = setInterval(function () {
      if (document.hidden || S.busy || S.tab !== 'radar') return;
      fetchWizard();
    }, POLL_MS);
    S.ageTimer = setInterval(function () {
      if (document.hidden || S.tab !== 'radar') return;
      tickLiveAge();
      tickPaused();
    }, 1000);
    S.bufferTimer = setInterval(function () {
      if (S.tab !== 'radar') return;
      tickBuffer();
    }, 250);
    S.soakTimer = setInterval(function () {
      if (document.hidden || S.busy || S.tab !== 'radar') return;
      var active = S.active || (S.scope && S.scope.scope && S.scope.scope.active_operation);
      if (!S.wizard && active && active.action === 'soak') {
        S.lastSoak = Date.now();
        soakCheck();
      }
    }, SOAK_MS);
  }

  function stopPolling() {
    stopLiveStream();
    ['timer', 'wizardTimer', 'ageTimer', 'bufferTimer', 'soakTimer'].forEach(function (key) {
      if (S[key]) clearInterval(S[key]);
      S[key] = null;
    });
  }

  // ── arranque ─────────────────────────────────────────────────────────
  function boot() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-tab]'), function (b) {
      b.addEventListener('click', function () { setTab(b.getAttribute('data-tab')); });
    });
    var sel = $('roomSel');
    if (sel) {
      sel.addEventListener('change', function () {
        S.scope = null; S.live = null; S.wizard = null; S.steps = [];
        S.preview = null; S.recommendation = null; S.active = null;
        S.roster = {}; S.selected = 0; S.fusion = null; S.dirty = 0;
        S.lastOkAt = 0; S.busyError = null;
        renderDual();
        var directOut = $('calibrationDirect');
        if (directOut) directOut.textContent = '';
        if (S.motionTimer) { clearInterval(S.motionTimer); S.motionTimer = null; }
        if (S.tab === 'radar') { stopPolling(); startPolling(); }
      });
    }
    var radarSel = $('radarSel');
    if (radarSel) {
      radarSel.addEventListener('change', function () {
        // Cambiar de radar recarga solo su vista: el estado del otro vive en un
        // fichero propio y su calibración no se cancela.
        selectRadar(parseInt(radarSel.value, 10) || 0);
      });
    }
    var cards = $('radarCards');
    if (cards) {
      cards.addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-radar]');
        if (!btn || btn.disabled) return;
        selectRadar(parseInt(btn.getAttribute('data-radar'), 10) || 0);
      });
      cards.addEventListener('keydown', function (e) {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft' && e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
        var items = Array.prototype.slice.call(cards.querySelectorAll('button[data-radar]'));
        if (!items.length) return;
        var idx = items.indexOf(document.activeElement);
        if (idx === -1) idx = 0;
        var next = (e.key === 'ArrowRight' || e.key === 'ArrowDown') ? (idx + 1) % items.length : (idx - 1 + items.length) % items.length;
        e.preventDefault();
        items[next].focus();
        selectRadar(parseInt(items[next].getAttribute('data-radar'), 10) || 0);
      });
    }
    ['sensRange', 'rangeRange', 'minRange', 'delayRange', 'fadingRange'].forEach(function (id) {
      var el = $(id);
      if (el) el.addEventListener('input', markPending);
    });
    bind('btnMotionTest', motionTest);
    bind('btnApplyProfile', applyProfile);
    bind('btnReapplyCalibration', reapplyCalibration);
    bind('btnDirectRead', directRead);
    bind('btnBaseline', restoreBaseline);
    bind('btnAutoRangeStart', autoRangeStart);
    bind('btnAutoRangeFinish', autoRangeFinish);
    bind('btnAutoRangeCancel', cancelActive);
    bind('btnSensitivity', sensitivityAnalyze);
    bind('btnSensitivityApply', sensitivityApply);
    bind('btnSoakStart', soakStart);
    bind('btnSoakCancel', cancelActive);
    bind('btnReentryMark', reentryMark);
    bind('btnReentryCheck', reentryCheck);
    bind('btnRestore', restoreFromToolbar);
    bind('btnWizardReset', function () { wizardAction('reset', {}, $('wizardStatus')); });
    var wizardHost = $('wizardSteps');
    if (wizardHost) {
      wizardHost.addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-wizard]');
        if (!btn || btn.disabled) return;
        var action = btn.getAttribute('data-wizard');
        var current = S.wizard ? (S.wizard.current_step || '') : '';
        if (action === 'start') {
          wizardAction('step_start', { step_id: current }, $('wizardStatus'));
        } else if (action === 'walk_pass') {
          wizardAction('step_pass', {}, $('wizardStatus'));
        } else if (action === 'sensitivity_accept') {
          wizardAction('sensitivity_accept', {}, $('wizardStatus'));
        } else if (action === 'sensitivity_keep') {
          wizardAction('sensitivity_keep', {}, $('wizardStatus'));
        } else if (action === 'retry') {
          wizardAction('retry', {}, $('wizardStatus'));
        } else if (action === 'reset') {
          wizardAction('reset', {}, $('wizardStatus'));
        }
      });
    }
    var fromUrl = '';
    try { fromUrl = new URLSearchParams(location.search).get('tab') || ''; } catch (e) { fromUrl = ''; }
    setTab(fromUrl === 'radar' ? 'radar' : 'verify');
    applyUrlRoom(0);
  }

  function bind(id, fn) {
    var el = $(id);
    if (el) el.addEventListener('click', fn);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();

/**
 * sensor-wizard-v2.js — F95: flujo universal de verificación Zigbee.
 *
 * La UI presenta; el servidor valida. Ventana explícita, intentos inmutables,
 * una sola prueba activa y veredicto por dispositivo.
 */
(function () {
  'use strict';

  var V2 = '/dashboard-api/sensores/v2';
  var LS_ROOM = 'sensores2:room';
  var LS_OP = 'sensores2:operator';
  var LS_RUN = 'sensores2:run:';

  var S = {
    rooms: [], catalog: null, preflight: null, run: null,
    stepId: null, attempt: null, busy: false,
    human: { prep_off: null, on: null, off: null, telemetry_on: null, telemetry_off: null },
    lightPhase: 'idle', lightBusy: false, lightCooldownUntil: 0, attemptData: null, pollTimer: null, pollStep: null, pollBusy: false,
    doorKey: null, radarPhaseKey: null, radarState: null, radarStateKey: null,
    lastRadarState: null, autoFinishOp: null,
    lastSwitch: null, lastEvents: [], eventsTimer: null,
    preflightBusy: false, preflightTimer: null
  };

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function roomId() { return parseInt($('roomSel').value, 10) || 0; }
  function operator() { return ($('operator').value || '').trim(); }
  function isFinal(st) { return ['PASS', 'FAIL', 'UNVERIFIED', 'SKIP'].indexOf(st) >= 0; }
  function stepStatus(id) {
    return (S.run && S.run.steps && S.run.steps[id] && S.run.steps[id].status) || 'PENDING';
  }
  function catalogStep(id) {
    var steps = (S.catalog && S.catalog.steps) || [];
    for (var i = 0; i < steps.length; i++) if (steps[i].id === id) return steps[i];
    return null;
  }
  function plan() { return (S.run && S.run.plan) || []; }
  function currentStep() {
    var p = plan();
    for (var i = 0; i < p.length; i++) if (!isFinal(stepStatus(p[i]))) return p[i];
    return null;
  }
  function toast(msg) {
    var el = $('toast');
    el.textContent = msg;
    el.classList.remove('hidden');
    clearTimeout(el._t);
    el._t = setTimeout(function () { el.classList.add('hidden'); }, 3500);
  }
  function banner(msg, kind) {
    var el = $('banner');
    if (!msg) { el.classList.add('hidden'); return; }
    el.textContent = msg;
    el.className = 'banner';
    el.style.borderColor = kind === 'bad' ? 'var(--fail)' : (kind === 'ok' ? 'var(--pass)' : 'var(--warn)');
    el.style.color = kind === 'bad' ? 'var(--fail)' : (kind === 'ok' ? 'var(--pass)' : 'var(--warn)');
  }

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

  // ── carga ────────────────────────────────────────────────────────────
  async function boot() {
    $('operator').value = localStorage.getItem(LS_OP) || '';
    try { S.catalog = await api('assets/sensor-tests-v2.json', { cache: 'no-store' }); }
    catch (e) { S.catalog = { steps: [] }; }
    try { S.rooms = await api(V2 + '/rooms'); }
    catch (e) { S.rooms = []; banner('No se pudieron cargar las salas: ' + e.message, 'bad'); }
    fillRooms();
    await loadPreflight();
    S.run = await loadLocalRun();
    if (S.run) S.stepId = currentStep();
    render();
    bind();
    S.preflightTimer = setInterval(function () { refreshPreflight(); }, 5000);
    S.eventsTimer = setInterval(function () {
      if (document.hidden) return;
      if (S.run && S.run.status !== 'finished') refreshEvents();
    }, 3000);
  }

  function fillRooms() {
    var sel = $('roomSel');
    // F120: `?room=ID` (enlaces desde el panel) manda sobre la última sala.
    var fromUrl = 0;
    try {
      fromUrl = parseInt(new URLSearchParams(location.search).get('room') || '0', 10) || 0;
    } catch (e) { fromUrl = 0; }
    var saved = fromUrl || parseInt(localStorage.getItem(LS_ROOM) || '0', 10);
    if (fromUrl) localStorage.setItem(LS_ROOM, String(fromUrl));
    sel.innerHTML = '';
    S.rooms.forEach(function (r) {
      var o = document.createElement('option');
      o.value = String(r.id);
      o.textContent = r.code + (r.room_type_code ? ' · ' + r.room_type_code : '');
      sel.appendChild(o);
    });
    if (!S.rooms.length) {
      var o2 = document.createElement('option');
      o2.value = '14'; o2.textContent = 'Sala 14';
      sel.appendChild(o2);
    }
    var exists = S.rooms.some(function (r) { return r.id === saved; });
    var fallback = S.rooms.some(function (r) { return r.id === 14; }) ? 14 : (S.rooms[0] ? S.rooms[0].id : 14);
    sel.value = String(exists ? saved : fallback);
  }

  async function refreshPreflight() {
    if (S.preflightBusy || document.hidden) return;
    S.preflightBusy = true;
    try {
      await loadPreflight();
    } finally {
      S.preflightBusy = false;
    }
  }

  async function loadPreflight() {
    banner('');
    try {
      S.preflight = await api(V2 + '/preflight?room_id=' + roomId());
      $('connBadge').textContent = S.preflight.can_start ? 'Dispositivos listos' : 'Falta un dispositivo';
      $('connBadge').className = 'badge ' + (S.preflight.can_start ? 'ok' : 'bad');
      renderRoster(); renderTech(); renderAutomationPause();
    } catch (e) {
      S.preflight = null;
      $('connBadge').textContent = 'Sin conexión';
      $('connBadge').className = 'badge bad';
      banner('No se pudo leer la sala: ' + e.message, 'bad');
    }
  }

  function renderAutomationPause() {
    var st = (S.preflight && S.preflight.automation_pause) || { paused: false };
    var badge = $('automationBadge');
    var btn = $('btnPauseAutomation');
    if (badge) {
      badge.textContent = st.paused ? 'Automatizaciones pausadas' : 'Automatizaciones activas';
      badge.className = 'badge ' + (st.paused ? 'warn' : 'ok');
    }
    if (btn) {
      btn.textContent = st.paused ? 'Reanudar automatizaciones' : 'Pausar automatizaciones';
      btn.className = st.paused ? 'primary' : 'ghost';
    }
  }

  async function toggleAutomationPause() {
    var st = (S.preflight && S.preflight.automation_pause) || { paused: false };
    var action = st.paused ? 'resume' : 'pause';
    var btn = $('btnPauseAutomation');
    if (btn) btn.disabled = true;
    try {
      var data = await api(V2 + '/automation/pause', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          room_id: roomId(),
          run_id: S.run && S.run.status === 'running' ? S.run.run_id : '',
          action: action
        })
      });
      if (!S.preflight) S.preflight = {};
      S.preflight.automation_pause = data.automation_pause;
      renderAutomationPause();
      toast(action === 'pause' ? 'Automatizaciones pausadas' : 'Automatizaciones reanudadas');
    } catch (e) {
      banner('No se pudo cambiar la pausa: ' + e.message, 'bad');
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  async function loadLocalRun() {
    var id = localStorage.getItem(LS_RUN + roomId());
    if (!id) return null;
    try {
      var run = await api(V2 + '/get?id=' + encodeURIComponent(id));
      if (!run || run.room_id !== roomId() || run.status === 'abandoned') return null;
      return run;
    } catch (e) { return null; }
  }

  function saveRunLocal() {
    if (S.run) localStorage.setItem(LS_RUN + roomId(), S.run.run_id);
  }

  // ── render ───────────────────────────────────────────────────────────
  function render() {
    renderRoster(); renderRail();
    var resetBtn = $('btnResetRun');
    if (resetBtn) resetBtn.classList.toggle('hidden', !(S.run && S.run.status === 'running'));
    var host = $('mainCard');
    if (!S.run) { renderPreflight(host); renderTech(); return; }
    if (S.run.status === 'finished' || S.run.status === 'abandoned') { renderVerdict(host); renderTech(); return; }
    if (!S.stepId) S.stepId = currentStep();
    if (!S.stepId) { renderFinishCta(host); renderTech(); return; }
    renderStep(host, S.stepId);
    renderTech();
  }

  function deviceState(dev) {
    if (!dev) return { cls: 'bad', text: 'SIN ACCESO', detail: 'No se reconoce el dispositivo' };
    var h = dev.health || (dev.fresh ? 'online' : 'idle');
    if (h === 'missing') return { cls: 'bad', text: 'SIN ACCESO', detail: dev.health_detail || '' };
    if (h === 'stale') return { cls: 'warn', text: 'SIN DATOS', detail: dev.health_detail || 'sin reportes recientes' };
    if (h === 'idle') return { cls: 'ok', text: 'RECONOCIDO', detail: dev.health_detail || 'sin actividad reciente' };
    return { cls: 'ok', text: 'EN LÍNEA', detail: dev.health_detail || 'reportando' };
  }

  function healthLine(dev) {
    if (!dev) return 'sin acceso';
    var h = dev.health || (dev.fresh ? 'online' : 'idle');
    var a = dev.last_seen_age_seconds != null ? age(dev.last_seen_age_seconds) : 'sin señal';
    if (h === 'idle') return 'sin actividad · ' + a;
    if (h === 'stale') return 'sin reportes · ' + a;
    return a;
  }

  function renderRoster() {
    var d = S.preflight && S.preflight.devices ? S.preflight.devices : {};
    var active = S.stepId || '';
    var items = [
      { key: 'puerta', label: 'PUERTA', dev: d.proximity, model: 'SNZB-04P', step: 'door' },
      { key: 'presencia', label: 'PRESENCIA', dev: d.presence, model: 'ZY-M100-S2', step: 'radar_inside' },
      { key: 'luz', label: 'LUZ', dev: d.switch, model: 'ZBMINIL2', step: 'light' }
    ];
    var host = $('roster');
    host.innerHTML = '';
    items.forEach(function (it) {
      var st = deviceState(it.dev);
      var div = document.createElement('button');
      div.type = 'button';
      div.className = 'dev ' + st.cls + (active === it.step ? ' active' : '');
      div.setAttribute('aria-label', it.label + ': ' + st.text);
      div.innerHTML = '<div class="name">' + it.label + '</div>'
        + '<div class="state">' + st.text + '</div>'
        + '<div class="model">' + esc(it.dev && it.dev.model ? it.dev.model : it.model)
        + ' · ' + esc(healthLine(it.dev)) + '</div>';
      div.onclick = function () { showDeviceDetails(it); };
      host.appendChild(div);
    });
  }

  function showDeviceDetails(it) {
    var d = it.dev;
    if (!d) { toast(it.label + ': sin acceso'); return; }
    var parts = [it.label];
    if (d.model) parts.push(d.model);
    if (d.transport) parts.push(d.transport);
    if (d.battery_pct != null) parts.push('pila ' + d.battery_pct + '%');
    parts.push(healthLine(d));
    if (it.key === 'puerta') parts.push('polaridad ' + (d.door_polarity || 'normal'));
    if (it.key === 'luz') parts.push('estado ' + (d.switch_state || '—'));
    toast(parts.join(' · '));
  }

  function age(sec) {
    if (sec == null) return 'sin señal';
    if (sec < 60) return 'hace ' + sec + ' s';
    if (sec < 3600) return 'hace ' + Math.round(sec / 60) + ' min';
    return 'hace ' + Math.round(sec / 3600) + ' h';
  }

  function renderRail() {
    var host = $('rail');
    var p = plan();
    var labels = { door: 'Puerta', radar_inside: 'Dentro', radar_outside: 'Fuera', light: 'Luz' };
    host.innerHTML = '';
    p.forEach(function (id, i) {
      var st = stepStatus(id);
      var el = document.createElement('span');
      el.className = 'station ' + st + (id === S.stepId ? ' current' : '');
      el.innerHTML = '<b>' + (i + 1) + '</b> ' + (labels[id] || id)
        + (st === 'PASS' ? ' ✓' : st === 'FAIL' ? ' ✕' : '');
      host.appendChild(el);
    });
    if (S.run) {
      var v = document.createElement('span');
      v.className = 'station' + (S.run.status === 'finished' ? ' current' : '');
      v.innerHTML = '<b>' + (p.length + 1) + '</b> Veredicto';
      host.appendChild(v);
    }
  }

  function renderPreflight(host) {
    var p = S.preflight;
    if (!p) {
      host.innerHTML = '<div class="card"><h1>Sin conexión</h1><p class="hint">No se pudo leer la sala.</p>'
        + '<div class="actions"><button class="primary" data-action="retry-preflight">Reintentar</button></div></div>';
      return;
    }
    var issues = (p.issues || []).map(function (i) {
      return { door_missing: 'No hay sensor de puerta',
        presence_missing: 'No hay radar de presencia', presence_stale: 'El radar no envía datos recientes',
        radar_settings_invalid: 'La configuración del radar no es válida; restaura los valores iniciales antes de continuar' }[i] || i;
    });
    var idle = ['proximity', 'presence', 'switch'].some(function (k) {
      var d = p.devices && p.devices[k];
      return d && d.health === 'idle';
    });
    var activeRun = p.active_run;
    var html = '<div class="card">';
    html += '<div class="eyebrow">Antes de empezar</div>';
    html += '<h1>Comprobar los sensores de ' + esc(p.room.code) + '</h1>';
    html += '<p class="hint">' + (p.can_start ? 'Los dispositivos necesarios están disponibles.' : 'Falta un dispositivo necesario.') + '</p>';
    if (issues.length) html += '<div class="expect">' + issues.map(esc).join('<br>') + '</div>';
    if (p.radar_settings_valid === false) {
      html += '<div class="expect" style="border-color:var(--fail);color:var(--fail)">El radar reporta una configuración inválida (alcance '
        + (p.settings && p.settings.maximum_range != null ? p.settings.maximum_range : '?') + ' m, mínimo '
        + (p.settings && p.settings.minimum_range != null ? p.settings.minimum_range : '?') + ' m). '
        + 'Entra en Radar y pulsa Restaurar ajustes iniciales.</div>';
    }
    if (idle) html += '<p class="hint">La puerta y la luz solo envían al cambiar: “sin actividad” no es un fallo. Se actualizarán al abrirlas o conmutarlas.</p>';
    if (p.settings && p.settings.maximum_range != null) {
      html += '<div class="row" style="margin-top:10px"><span class="pill dim">Alcance ' + p.settings.maximum_range + ' m</span>'
        + '<span class="pill dim">Sensibilidad ' + p.settings.radar_sensitivity + '/9</span></div>';
    }
    html += '<div class="actions">';
    if (activeRun) {
      html += '<div class="expect">Hay una verificación en curso' + (activeRun.operator ? ' de ' + esc(activeRun.operator) : '') + '.</div>';
      html += '<button class="primary" data-action="resume" data-run="' + esc(activeRun.run_id) + '">Continuar verificación</button>';
      html += '<button class="danger" data-action="reset-run" data-run="' + esc(activeRun.run_id) + '">Reiniciar toda la prueba desde la puerta</button>';
    } else {
      html += '<button class="' + (p.can_start ? 'primary' : 'ghost') + '" data-action="start-run"' + (p.can_start ? '' : ' disabled') + '>Empezar verificación</button>';
    }
    html += '</div></div>';
    host.innerHTML = html;
  }

  function stepHeader(stepId, titleOverride, actionOverride, expectedOverride) {
    var c = catalogStep(stepId) || { title: stepId, action: '', expected: '' };
    var idx = plan().indexOf(stepId) + 1;
    var expected = expectedOverride !== undefined ? expectedOverride : c.expected;
    return '<div class="eyebrow">Paso ' + idx + ' de ' + plan().length + ' · ' + esc(c.device || '') + '</div>'
      + '<h1>' + esc(titleOverride || c.title) + '</h1>'
      + '<div class="action">' + esc(actionOverride || c.action) + '</div>'
      + (expected ? '<div class="expect"><b>Debe pasar:</b> ' + esc(expected) + '</div>' : '');
  }

  var STATUS_LABEL = { PASS: 'Verificada', FAIL: 'Necesita revisión', SKIP: 'Omitida', UNVERIFIED: 'No verificada' };
  var REASON_LABEL = {
    door_ok: 'Tres ciclos correctos.', door_must_start_closed: 'La puerta no estaba cerrada al empezar.',
    door_too_few_cycles: 'Faltan ciclos por registrar.', door_too_many_transitions: 'Demasiados ciclos en la ventana.',
    door_sequence_mismatch: 'La secuencia apertura/cierre no coincide.', door_not_closed_at_end: 'La puerta no quedó cerrada.',
    no_door_events: 'No se recibió ningún evento de la puerta.',
    presence_detected_inside: 'Presencia continua durante la prueba.', no_presence_detected: 'No se detectó presencia.',
    presence_not_continuous: 'La presencia se perdió durante la prueba.', hold_too_short: 'Aún no hay 30 s de presencia.',
    step_too_short: 'La prueba terminó antes de tiempo.', presence_stale: 'El radar dejó de enviar datos.',
    no_presence_outside: 'No se detectó presencia fuera.', presence_detected_outside: 'Se detectó presencia fuera de la sala.',
    absence_not_confirmed: 'La ausencia aún no está confirmada.', light_ok: 'Encendido y apagado correctos.',
    lamp_not_prepared_off: 'La lámpara no estaba apagada al empezar.', human_not_confirmed: 'La confirmación física no es positiva.',
    telemetry_mismatch: 'La lámpara y la telemetría no coinciden.', no_switch: 'No hay interruptor asociado.',
    inside_not_detected_calibration: 'La medición interior no detectó presencia.',
    outside_detected_calibration: 'La medición exterior seguía detectando presencia.',
    reentry_not_verified: 'Falta comprobar que vuelve a detectar al entrar.',
    outside_and_reentry_ok: 'Exterior sin detección y reentrada correcta.',
    calibration_not_done: 'La calibración del radar no ha terminado.',
    measure_insufficient: 'Falta evidencia en una medición del radar.',
    no_distance_separation: 'No hay separación por distancia entre el punto interior y el exterior: revisa la colocación y repite la medición exterior.',
    boundary_missing: 'Falta la distancia del punto exterior.',
    inside_reference_missing: 'Falta la referencia de distancia interior.',
    candidate_already_tried: 'Ese ajuste ya se probó y no resolvió la detección exterior.',
    outside_distance_missing: 'El radar te detecta en el punto exterior pero no reporta distancia.',
    outside_already_clear: 'El radar ya no te detecta en ese punto; se mantiene el alcance actual.',
    outside_point_no_reports: 'El radar no envió datos en el exterior; no se puede declarar correcto.',
    outside_point_absence_unconfirmed: 'La ausencia exterior no está confirmada con reportes explícitos.',
    inside_not_measured: 'Falta la medición interior.',
    outside_valid_not_measured: 'Falta la medición del punto exterior.',
    outside_pass_not_measured: 'Falta la pasada por el pasillo.',
    measure_config_mismatch: 'La medición pertenece a una configuración anterior.',
    reentry_config_mismatch: 'La reentrada pertenece a una configuración anterior.',
    invalid_device_settings: 'La configuración del radar no es válida.',
    false_effect: 'La prueba produjo una visita, grabación o efecto falso.'
  };
  function reasonLabel(reason) {
    if (!reason) return '';
    if (REASON_LABEL[reason]) return REASON_LABEL[reason];
    if (reason.indexOf('measure_insufficient:') === 0) return REASON_LABEL.measure_insufficient;
    if (reason.indexOf('measure_config_mismatch:') === 0) return REASON_LABEL.measure_config_mismatch;
    if (reason.indexOf('scan_insufficient:') === 0) return 'La medición exterior no reunió evidencia suficiente.';
    if (reason.indexOf('verify_insufficient:') === 0) return 'La verificación exterior no reunió evidencia suficiente.';
    if (reason.indexOf('false_effect:') === 0) return REASON_LABEL.false_effect;
    return reason;
  }
  function resultBox(st, verdict) {
    if (!isFinal(st) || !verdict) return '';
    var v = verdict;
    var label = STATUS_LABEL[st] || st;
    var reason = reasonLabel(v.reason);
    return '<div class="result ' + esc(st) + '" role="status" tabindex="-1"><h3>' + esc(label) + '</h3>'
      + '<div>' + esc(reason) + '</div>'
      + '<details style="margin-top:8px"><summary>Detalle de la prueba</summary><pre style="white-space:pre-wrap;font-size:11px">'
      + esc(JSON.stringify(v.details || {}, null, 2)) + '</pre></details></div>';
  }

  function activeAttemptFor(stepId) {
    var step = S.run && S.run.steps ? S.run.steps[stepId] : null;
    return step && step.active_attempt ? step.active_attempt : null;
  }

  function invertCandidate(last) {
    if (!last || !last.verdict) return false;
    if (last.verdict.reason !== 'door_sequence_mismatch') return false;
    var seq = (last.verdict.details && last.verdict.details.sequence) || [];
    return seq.length > 0 && seq[0] === 'CLOSED';
  }

  function renderStep(host, stepId) {
    var step = S.run.steps[stepId] || {};
    var st = step.status || 'PENDING';
    var last = (step.attempts && step.attempts.length) ? step.attempts[step.attempts.length - 1] : null;
    var titleOverride = null, actionOverride = null, expectedOverride;
    var isRadar = stepId === 'radar_inside' || stepId === 'radar_outside';
    if (isRadar && S.radarState && S.radarState.step_id === stepId) {
      titleOverride = S.radarState.title || null;
      actionOverride = S.radarState.instruction || null;
      expectedOverride = '';
    }
    var html = '<div class="card">' + stepHeader(stepId, titleOverride, actionOverride, expectedOverride);
    html += resultBox(st, last && last.verdict);
    if (isFinal(st)) {
      stopPolling();
      if (stepId === 'door' && invertCandidate(last)) {
        html += '<div class="expect" style="border-color:var(--warn);color:var(--warn)">'
          + 'La secuencia ha empezado con la puerta CERRADA cuando se esperaba una apertura. '
          + 'La polaridad guardada parece invertida.</div>'
          + '<div class="actions"><button class="danger" data-action="invert-polarity">Invertir polaridad y repetir</button></div>';
      }
      html += '<div class="actions"><button class="primary" data-action="advance">Continuar</button>'
        + '<button class="ghost" data-action="restart" data-step="' + stepId + '">Repetir paso</button></div></div>';
      host.innerHTML = html;
      return;
    }
    if (stepId === 'door') html += renderDoor(step);
    else if (stepId === 'radar_inside' || stepId === 'radar_outside') html += renderRadar(stepId, step);
    else if (stepId === 'light') html += renderLight(step);
    html += '</div>';
    host.innerHTML = html;
    if ((stepId === 'door' || stepId === 'radar_inside' || stepId === 'radar_outside') && activeAttemptFor(stepId)) {
      startPolling(stepId);
    }
  }

  function renderDoor(step) {
    var html = '';
    var pol = S.run.door_polarity || null;
    html += '<div class="divider"></div><h2>1. Polaridad</h2>';
    if (!pol) {
      html += '<p class="hint">Cierra la puerta del todo. Si el imán está montado al revés, se corregirá solo en este dispositivo.</p>'
        + '<div class="actions"><button class="primary" data-action="polarity">Comprobar polaridad</button></div>';
      return html;
    }
    var polText = pol.value === 'inverted' ? 'Polaridad invertida' : 'Polaridad normal';
    if (pol.basis === 'forced') polText += ' · fijada manualmente';
    else if (pol.basis === 'missing_raw' || pol.verified === false) polText += ' · SIN VERIFICAR';
    else if (pol.basis === 'assumed_current') polText += ' · mantenida sin evento de cerrada';
    else if (pol.changed) polText += ' · corregida';
    else polText += ' · confirmada';
    var polOk = pol.verified === true || pol.basis === 'forced'
      || (pol.verified === undefined && pol.basis !== 'missing_raw');
    html += '<div class="row"><span class="pill ' + (pol.value === 'inverted' ? 'warn' : (polOk ? 'ok' : 'bad')) + '">'
      + esc(polText) + '</span>'
      + '<span class="timestamp">' + esc(pol.checked_at || '') + '</span></div>';
    if (pol.raw !== undefined && pol.raw !== null) {
      var rawLabel = pol.raw === true || pol.raw === 'true' ? 'true' : 'false';
      html += '<p class="hint">Último reporte del contacto: <b>' + esc(rawLabel) + '</b>'
        + (pol.age_seconds !== null && pol.age_seconds !== undefined ? ' · hace ' + esc(String(pol.age_seconds)) + ' s' : '')
        + ' · se interpreta como puerta cerrada (lo confirmas tú).</p>';
    } else if (!polOk) {
      html += '<p class="hint">No se ha recibido ningún reporte del contacto. Abre y cierra la puerta '
        + 'una vez y vuelve a comprobar la polaridad.</p>';
    }
    var att = activeAttemptFor('door');
    if (!att) {
      if (!polOk) {
        html += '<div class="actions"><button class="primary" data-action="polarity">Comprobar polaridad</button></div>';
        return html;
      }
      html += '<p class="hint">Ahora abre y cierra tres veces: normal, despacio y rápido. La ventana empieza al pulsar el botón.</p>'
        + '<div class="actions"><button class="primary" data-action="start-attempt" data-step="door">Empezar ciclos</button></div>';
      return html;
    }
    var d = (S.attemptData && S.attemptData.door) || { count: 0, target: 3, waiting_for: 'open', complete: false };
    var count = d.count || 0;
    var target = d.target || 3;
    var waiting = d.waiting_for;
    var instruction = waiting === 'close'
      ? 'Apertura recibida. Cierra la puerta.'
      : (count >= target ? 'Tres ciclos registrados. Comprueba que la puerta está cerrada.' : 'Abre la puerta.');
    html += '<div class="divider"></div><h2>2. Ciclos</h2>';
    html += '<div class="readout">' + Math.min(count, target) + ' / ' + target + '</div>';
    html += '<div class="action" style="font-weight:700">' + esc(instruction) + '</div>';
    html += '<div class="checklist">';
    ['Normal', 'Despacio', 'Rápido'].forEach(function (label, i) {
      var done = i < count;
      var current = i === count;
      html += '<div class="check"><span class="dot ' + (done ? 'ok' : (current ? 'warn' : '')) + '"></span> '
        + label + (done ? ' · apertura y cierre recibidos' : (current ? ' · pendiente' : '')) + '</div>';
    });
    html += '</div>';
    html += '<p class="hint">Solo cuentan los eventos de esta prueba. Los anteriores están en «Eventos de la sala» y no se suman.</p>';
    html += '<div class="actions">';
    if (count >= target && waiting !== 'close') {
      html += '<button class="primary" data-action="check" data-step="door">Validar puerta</button>';
    } else if (waiting === 'close') {
      html += '<button class="primary" disabled>Cierra la puerta para validar…</button>';
    } else {
      html += '<button class="primary" disabled>Esperando ' + (target - count) + ' ciclo' + ((target - count) === 1 ? '' : 's') + '…</button>';
    }
    html += '<button class="ghost" data-action="cancel" data-step="door">Cancelar prueba</button></div>';
    return html;
  }

  // F142: el máximo de sensibilidad sale del modelo del radar (servidor).
  function sensMax() {
    var caps = (S.calibration && S.calibration.caps) || {};
    return caps.sens_max != null ? caps.sens_max : 9;
  }

  function radarSettingsLabel() {
    var st = (S.preflight && S.preflight.settings) || {};
    if (st.maximum_range == null) return 'Ajustes —';
    return 'Alcance ' + st.maximum_range + ' m · sens ' + st.radar_sensitivity + '/' + sensMax();
  }

  function qualityLabel(q) {
    return { good: 'fiable', fair: 'orientativa', poor: 'poco fiable' }[q] || 'sin datos';
  }

  function radarActionLabel(op) {
    return {
      start_measure: 'Medir punto',
      finish_measure: 'Cerrar medición',
      start_verify: 'Verificar fuera',
      finish_verify: 'Cerrar verificación',
      advance: 'Continuar',
      adjust: 'Ajustar y volver a medir',
      check_confirmation: 'Comprobar confirmación',
      start_reentry: 'Voy a entrar',
      restore: 'Restaurar ajustes iniciales',
      cancel: 'Cancelar operación',
      validate: 'Validar radar'
    }[op] || op;
  }

  function rawPresence(st) {
    var state = String((st && (st.raw_presence_state || st.presence_state)) || 'UNKNOWN').toUpperCase();
    var stale = !!(st && st.raw_presence_stale);
    var age = st ? (st.raw_presence_age_seconds != null ? st.raw_presence_age_seconds : st.presence_age_seconds) : null;
    var text = state === 'PRESENT' ? 'Radar: PRESENTE'
      : (state === 'ABSENT' ? 'Radar: AUSENTE' : 'Radar: SIN DATOS');
    if (stale) text += ' (sin reportes recientes)';
    else if (age != null && state !== 'UNKNOWN') text += ' · hace ' + age + ' s';
    var cls = stale ? 'warn' : (state === 'PRESENT' ? 'ok' : (state === 'ABSENT' ? 'dim' : 'warn'));
    return { state: state, stale: stale, age: age, text: text, cls: cls };
  }

  function hasMeasurement(m) {
    return !!m && (m.reports != null || m.seeded === true || !!m.evidence_mode || m.sufficient != null);
  }

  function presenceText(m) {
    if (!hasMeasurement(m)) return 'Presencia: —';
    var text = 'Presencia: ' + (m.detected ? 'DETECTADA' : 'sin detección');
    if (m.evidence_mode === 'state_hold') text += ' (estado mantenido)';
    return text;
  }

  function presencePillCls(m) {
    if (!hasMeasurement(m)) return 'dim';
    return m.detected ? 'ok' : 'dim';
  }

  function pointText(st) {
    var p = st && st.point;
    if (!p) return '';
    var reports = Number(p.reports || 0);
    var status = {
      accepted: (p.reason === 'seed_distance_hold' ? 'Referencia capturada' : 'Punto medido'),
      insufficient: 'Faltan lecturas nuevas',
      unstable: 'Lecturas incoherentes',
      config_changed: 'Configuración cambiada',
      no_reports: 'Sin lecturas DP9 positivas',
      not_detected: reports === 0 ? 'Sin lecturas DP9 positivas' : 'Sin detección'
    }[p.status] || p.status || '';
    var readings = (p.readings || []).map(function (r) {
      return Number(r.distance).toFixed(2);
    });
    var out = status;
    if (p.reason === 'seed_distance_hold') {
      out += ': primera subfase (sin DP9 nuevo)';
    } else {
      out += ': ' + (p.fresh_readings || 0) + ' / ' + (p.min_samples || 2) + ' lecturas nuevas';
    }
    if (p.attempt != null) out += ' · intento ' + p.attempt;
    out += ' · ' + reports + (p.window_seconds != null ? ' mensajes en ' + p.window_seconds + ' s' : ' mensajes');
    if (reports > 0 && p.last_report_age_seconds != null) {
      out += ' · último hace ' + p.last_report_age_seconds + ' s';
    }
    if (readings.length) out += ' · ' + readings.join(' · ') + ' m';
    if (p.last_distance != null && !readings.length) {
      out += ' · última distancia ' + Number(p.last_distance).toFixed(2) + ' m';
    }
    if (p.repeated_values) out += ' · ' + p.repeated_values + ' valores repetidos';
    if (p.mean != null) out += ' · media ' + Number(p.mean).toFixed(2) + ' m';
    if (p.spread != null) out += ' · dispersión ' + Number(p.spread).toFixed(2) + ' m (tol. ' + Number(p.tolerance).toFixed(2) + ' m)';
    if (p.excluded && p.excluded.length) {
      out += ' · fuera del conjunto: ' + p.excluded.map(function (r) {
        return Number(r.distance).toFixed(2);
      }).join(' · ') + ' m';
    }
    return out;
  }

  function authorityText(st) {
    return st && st.distance_authority === 'distance_evidence'
      ? 'Autoridad de calibración: distancia DP 9'
      : 'Autoridad de calibración: algoritmo anterior (modo sombra)';
  }

  function distanceEvidenceText(st) {
    var d = st && st.distance_point;
    if (!d) return '';
    var status = {
      accepted: 'aceptado',
      insufficient: 'faltan reportes',
      short_window: 'ventana corta',
      unstable: 'inestable',
      no_distance: 'sin distancia positiva',
      no_reports: 'sin DP9 positivos'
    }[d.status] || d.status || '';
    var label = st && st.distance_authority === 'distance_evidence'
      ? 'Distancia DP 9 (autoridad)'
      : 'Distancia DP 9 (provisional)';
    var span = d.positive_span_seconds != null ? d.positive_span_seconds : d.span_seconds;
    var out = label + ': ' + status
      + ' · ' + (d.reports || 0) + ' reportes'
      + ' · ' + (d.positive_reports || 0) + ' con distancia';
    if (span != null) out += ' · ' + Number(span).toFixed(1) + ' s positivos';
    if (d.median != null) out += ' · mediana ' + Number(d.median).toFixed(2) + ' m';
    else if (d.mean != null) out += ' · media ' + Number(d.mean).toFixed(2) + ' m';
    if (d.spread != null) out += ' · dispersión ' + Number(d.spread).toFixed(2) + ' m';
    if (d.coverage != null) out += ' · cobertura ' + Math.round(Number(d.coverage) * 100) + ' %';
    if (d.frozen) out += ' · ventana cerrada';
    if (d.discarded_device) out += ' · ' + d.discarded_device + ' de otro radar';
    if (d.discarded_config) out += ' · ' + d.discarded_config + ' de otra configuración';
    return out;
  }

  function queryText(st) {
    var q = st && st.distance_query ? st.distance_query : {};
    if (q.at) {
      return 'Consulta directa: no disponible en este firmware (sin respuesta atribuible).';
    }
    return 'Consulta directa: no disponible en este firmware.';
  }

  function communicationText(st) {
    var age = st ? (st.raw_presence_age_seconds != null ? st.raw_presence_age_seconds : st.presence_age_seconds) : null;
    if (st && st.raw_presence_stale) return 'Comunicación: sin mensajes recientes del radar.';
    if (age != null) return 'Comunicación: último mensaje hace ' + age + ' s.';
    return 'Comunicación: sin datos del radar.';
  }

  function distanceText(st, m) {
    var age = st && (st.raw_presence_age_seconds != null ? st.raw_presence_age_seconds : st.presence_age_seconds) != null
      ? (st.raw_presence_age_seconds != null ? st.raw_presence_age_seconds : st.presence_age_seconds) : null;
    var parts = [];
    if (m && (m.evidence_mode === 'state_hold' || m.seed_used || m.seed_distance_used)) {
      parts.push('Sin DP9 nuevo en esta ventana; se usa la referencia de la primera subfase');
    } else {
      parts.push('Sin lecturas DP9 positivas en esta ventana');
    }
    if (age != null) parts.push('último reporte hace ' + age + ' s');
    var target = st && st.current_settings ? st.current_settings.target_distance : null;
    if (target != null && Number(target) > 0 && st.phase === 'INSIDE') {
      parts.push('última distancia conocida ' + Number(target).toFixed(2) + ' m');
    }
    return parts.join(' · ') + '.';
  }

  function renderRadar(stepId, step) {
    if (!activeAttemptFor(stepId)) {
      return '<div class="divider"></div><p class="hint">La calibración se hace en ventanas de medición. Pulsa para empezar.</p>'
        + '<div class="actions"><button class="primary" data-action="start-attempt" data-step="' + stepId + '">Empezar prueba</button></div>';
    }
    var st = S.radarState;
    if (!st || st.step_id !== stepId) {
      return '<div class="divider"></div><p class="hint">Preparando la calibración…</p>';
    }
    var html = '<div class="divider"></div>';
    var live = rawPresence(st);
    var m = (st.last_measurement && st.last_measurement.phase === st.phase) ? st.last_measurement : {};
    var dist = m.distance || {};
    html += '<div class="row"><span class="pill ' + live.cls + '" id="radarLive">' + esc(live.text) + '</span>'
      + '<span class="pill dim" id="radarPhase">' + esc(st.phase || '') + '</span></div>';
    html += '<div class="row"><span class="pill ' + presencePillCls(m) + '" id="radarPresence">' + esc(presenceText(m)) + '</span></div>';
    html += '<div class="hint" id="radarAuthority">' + esc(authorityText(st)) + '</div>';
    var pointDiag = st.point || {};
    if (pointDiag.reports === 0) {
      html += '<div class="hint" style="color:var(--warn)">No ha llegado ningún mensaje del radar en esta ventana. '
        + 'Permanece en el punto; el sistema no puede completar la muestra sin datos.</div>';
    } else {
      html += '<div class="hint">El radar solo envía cuando cambia algo; si no hay reportes nuevos se usa el estado al inicio de la ventana.</div>';
    }
    if (dist.samples > 0) {
      html += '<div class="hint" id="radarDistance">Distancia por eventos: '
        + (dist.median != null ? dist.median.toFixed(2) + ' m' : '—')
        + ' · ' + qualityLabel(dist.quality)
        + ' · ' + (dist.valid || 0) + ' con distancia / ' + (dist.samples || 0) + ' reportes</div>';
    } else {
      html += '<div class="hint" id="radarDistance">' + esc(distanceText(st, m)) + '</div>';
    }
    html += '<div class="hint" id="radarPoint">' + esc(pointText(st)) + '</div>';
    if (st.distance_mode && st.distance_mode !== 'off' && st.distance_point) {
      html += '<div class="hint" id="radarDistanceEvidence">' + esc(distanceEvidenceText(st)) + '</div>';
    }
    html += '<div class="hint" id="radarQuery">' + esc(queryText(st)) + '</div>';
    html += '<div class="hint" id="radarComm">' + esc(communicationText(st)) + '</div>';
    var outsideMeasure = st.outside_measure || null;
    if (outsideMeasure) {
      var insideOnly = st.model === 'distance_inside_only_v1';
      var omDist = (outsideMeasure.distance && outsideMeasure.distance.median != null)
        ? Number(outsideMeasure.distance.median).toFixed(2) + ' m' : 'sin distancia';
      html += '<div class="hint" id="radarOutsideMeasure">Punto exterior: '
        + (insideOnly ? (outsideMeasure.detected ? 'detectado' : 'sin detección')
            : omDist + ' · ' + (outsideMeasure.detected ? 'detectado' : 'sin detección'))
        + (outsideMeasure.reports != null ? ' · ' + outsideMeasure.reports + ' reportes' : '')
        + '</div>';
    }
    var io = st.inside_only || null;
    if (io && io.start_range != null) {
      var tested = io.tested_range != null ? Number(io.tested_range) : null;
      var floor = io.floor != null ? Number(io.floor) : null;
      html += '<div class="hint" id="radarInsideOnly">Alcance inicial ' + Number(io.start_range).toFixed(2) + ' m'
        + (tested != null ? ' · probando ' + tested.toFixed(2) + ' m' : '')
        + (floor != null ? ' · suelo ' + floor.toFixed(2) + ' m' : '')
        + ' · ronda ' + (io.attempts || 0) + '/' + (io.max_attempts || 4)
        + '</div>';
      var pe = io.presence_evidence || null;
      if (pe && pe.reports != null) {
        html += '<div class="hint" id="radarOutsideEvidence">Evidencia exterior: '
          + (pe.status === 'detected' ? 'detectado' : (pe.status === 'clear' ? 'despejado' : 'inconcluso'))
          + ' · ' + (pe.presents || 0) + ' PRESENT / ' + (pe.absents || 0) + ' ABSENT'
          + '</div>';
      }
    }
    var cal = st.calibration || null;
    if (cal && (cal.inside_reference != null || cal.boundary != null || cal.target_range != null)) {
      html += '<div class="hint" id="radarCalibration">'
        + (cal.inside_reference != null ? 'Interior (mediana) ' + Number(cal.inside_reference).toFixed(2) + ' m' : 'Interior —')
        + ' · ' + (st.model === 'distance_inside_only_v1' ? 'exterior verificado por presencia'
            : (cal.outside_point != null ? 'exterior (media) ' + Number(cal.outside_point).toFixed(2) + ' m' : 'exterior —'))
        + ' · ' + (cal.target_range != null ? 'ajuste ' + Number(cal.target_range).toFixed(2) + ' m' : 'ajuste —')
        + (cal.sensitivity != null ? ' · sens ' + cal.sensitivity + '/' + sensMax() : '')
        + (cal.confidence ? ' · ' + cal.confidence : '')
        + '</div>';
    }
    var cd = st.countdown || null;
    if (cd && cd.seconds_remaining > 0) {
      html += '<div style="text-align:center;margin:18px 0">'
        + '<div class="readout" style="font-size:56px" id="radarTimer" aria-live="off">' + cd.seconds_remaining + ' s</div>'
        + '<div class="action" style="font-weight:700">' + (cd.kind === 'confirm' ? 'Esperando confirmación' : (cd.kind === 'stabilize' ? 'Estabilizando' : 'Midiendo')) + '</div>'
        + '<div class="hint">' + esc(st.instruction || '') + '</div></div>';
    }
    if (st.message) {
      html += '<div class="hint" id="radarWarning">' + esc(st.message) + '</div>';
    }
    if (st.settings_valid === false) {
      html += '<div class="expect" style="border-color:var(--fail);color:var(--fail)">El radar reporta una configuración inválida. Restaura los ajustes iniciales.</div>';
    }
    html += '<div class="actions" id="radarActions">';
    (st.next_actions || []).forEach(function (op) {
      var cls = (op === 'advance' || op === 'check_confirmation' || op === 'start_measure'
        || op === 'start_verify'
        || op === 'finish_verify' || op === 'start_reentry' || op === 'validate') ? 'primary' : 'ghost';
      if (op === 'adjust' && (st.settings_valid === false)) return;
      if (op === 'restore') cls = 'danger';
      if (op === 'cancel') cls = 'ghost';
      var label = radarActionLabel(op);
      if (op === 'start_measure' && st.model === 'distance_inside_only_v1') {
        label = st.phase === 'OUTSIDE_MEASURE' ? 'Verificar exterior' : 'Medir interior';
      }
      if (op === 'start_measure' && st.last_measurement && st.last_measurement.sufficient === false) {
        label = 'Reintentar medición';
      }
      if (op === 'validate') {
        html += '<button class="primary" data-action="check" data-step="' + stepId + '">' + label + '</button>';
      } else {
        html += '<button class="' + cls + '" data-action="radar-op" data-op="' + op + '">' + label + '</button>';
      }
    });
    html += '</div>';
    return html;
  }

  function lightStep() {
    return (S.run && S.run.steps && S.run.steps.light) || null;
  }
  function lightPhaseOf() {
    var l = lightStep();
    return (l && l.phase) || 'PREPARE_OFF';
  }
  function lightPill(label, val) {
    return '<span class="pill ' + (val === true ? 'ok' : val === false ? 'bad' : 'dim') + '">' + label + ': '
      + (val === true ? 'sí' : val === false ? 'no' : 'pendiente') + '</span>';
  }

  function renderLight(step) {
    var att = activeAttemptFor('light');
    if (!att) {
      return '<div class="expect">Antes de empezar, deja la lámpara <strong>apagada</strong>.</div>'
        + '<div class="actions"><button class="primary" data-action="start-attempt" data-step="light">Preparar prueba de luz</button></div>';
    }
    var l = lightStep() || {};
    var phase = lightPhaseOf();
    var human = l.human || {};
    var tel = l.telemetry || {};
    var html = '<div class="divider"></div>';
    html += '<div class="row">'
      + lightPill('Apagada al empezar', human.prep_off)
      + lightPill('Encender', human.on)
      + lightPill('Apagar', human.off)
      + '</div>';
    if (phase === 'PREPARE_OFF') {
      html += '<p class="hint">Paso 1 de 4: la lámpara debe estar apagada para que el encendido demuestre un cambio real.</p>'
        + '<div class="actions"><button class="primary" data-action="light" data-op="prepare_off">Apagar lámpara ahora</button>'
        + '<button class="ghost" data-action="light" data-op="confirm_prep_off" data-value="1">Ya está apagada</button>'
        + '<button class="ghost" data-action="cancel" data-step="light">Cancelar prueba</button></div>';
      return html;
    }
    if (phase === 'READY_TO_START') {
      html += '<div class="expect">La lámpara está apagada. <strong>Al pulsar «Empezar prueba» se encenderá automáticamente</strong>.</div>'
        + '<div class="actions"><button class="primary" data-action="light" data-op="start_on">Empezar prueba (encender)</button>'
        + '<button class="ghost" data-action="light" data-op="confirm_prep_off" data-value="0">No está apagada</button>'
        + '<button class="ghost" data-action="cancel" data-step="light">Cancelar prueba</button></div>';
      return html;
    }
    if (phase === 'CONFIRM_ON') {
      if (tel.on === null || tel.on === undefined) html += '<p class="hint">Sin confirmación de telemetría para el encendido; tu observación manda.</p>';
      if (tel.on === false) html += '<p class="hint">La telemetría dice que sigue apagada; se tendrá en cuenta.</p>';
      html += '<div class="action">¿Se encendió la lámpara?</div>'
        + '<div class="actions"><button class="primary" data-action="light" data-op="confirm_on" data-value="1">Sí, está encendida</button>'
        + '<button class="danger" data-action="light" data-op="confirm_on" data-value="0">No, sigue apagada</button></div>';
      return html;
    }
    if (phase === 'READY_TO_TURN_OFF') {
      html += '<div class="expect">Encendido confirmado. Ahora pulsa <strong>Apagar luz</strong>: se enviará una única orden de apagado.</div>'
        + '<div class="actions"><button class="primary" data-action="light" data-op="turn_off">Apagar luz</button>'
        + '<button class="ghost" data-action="light" data-op="retry">Repetir prueba de luz</button>'
        + '<button class="ghost" data-action="cancel" data-step="light">Cancelar prueba</button></div>';
      return html;
    }
    if (phase === 'CONFIRM_OFF') {
      if (tel.off === null || tel.off === undefined) html += '<p class="hint">Sin confirmación de telemetría para el apagado; tu observación manda.</p>';
      if (tel.off === false) html += '<p class="hint">La telemetría dice que sigue encendida; se tendrá en cuenta.</p>';
      html += '<div class="action">¿Se apagó la lámpara?</div>'
        + '<div class="actions"><button class="primary" data-action="light" data-op="confirm_off" data-value="1">Sí, está apagada</button>'
        + '<button class="danger" data-action="light" data-op="confirm_off" data-value="0">No, sigue encendida</button></div>';
      return html;
    }
    if (phase === 'READY_TO_VALIDATE') {
      html += '<div class="expect">Encendido y apagado confirmados. Valida el paso para registrar el resultado.</div>'
        + '<div class="actions"><button class="primary" data-action="check" data-step="light">Validar luz</button>'
        + '<button class="ghost" data-action="light" data-op="retry">Repetir prueba de luz</button>'
        + '<button class="ghost" data-action="cancel" data-step="light">Cancelar prueba</button></div>';
      return html;
    }
    if (phase === 'INDETERMINATE') {
      html += '<div class="expect">Resultado indeterminado: no hay evidencia suficiente de encendido y apagado. Revisa la lámpara y el diagnóstico antes de repetir.</div>'
        + '<div class="actions"><button class="primary" data-action="light" data-op="retry">Repetir prueba de luz</button>'
        + '<button class="ghost" data-action="cancel" data-step="light">Cancelar prueba</button></div>';
      return html;
    }
    html += '<div class="actions"><button class="primary" data-action="check" data-step="light">Validar luz</button>'
      + '<button class="ghost" data-action="cancel" data-step="light">Cancelar prueba</button></div>';
    return html;
  }

  async function lightCall(action, value) {
    var att = activeAttemptFor('light');
    if (!att) { toast('Primero prepara la prueba de luz'); return; }
    if (S.lightBusy) return;
    if ((S.lightCooldownUntil || 0) > Date.now()) return;
    S.lightBusy = true;
    busy(true);
    banner('Enviando orden a la luz…', 'warn');
    try {
      var body = { run_id: S.run.run_id, step_id: 'light', attempt_id: att.attempt_id, action: action };
      if (value !== null && value !== undefined) body.value = !!value;
      var data = await api(V2 + '/light/phase', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
      });
      banner('', null);
      if (data.order) {
        if (!data.order.published) {
          banner('No se pudo enviar la orden a la luz. Revisa el diagnóstico y reintenta.', 'bad');
        } else if (data.fresh === false) {
          toast('Orden enviada sin telemetría nueva. Observa la lámpara y confirma.');
        } else if (data.order.telemetry === null) {
          toast('Orden enviada. Sin telemetría de confirmación: observa la lámpara.');
        }
      }
      await reloadRun();
      render();
      // F112: la pantalla siguiente no debe recibir el segundo clic del usuario.
      S.lightCooldownUntil = Date.now() + 600;
    } catch (e) {
      var failed = e.data && e.data.error === 'light_order_failed';
      banner(failed
        ? 'La operación no se completó. Puedes reintentar: la orden no se repetirá.'
        : ('No se pudo completar: ' + e.message), 'bad');
      await reloadRun().catch(function () {});
      render();
      S.lightCooldownUntil = Date.now() + 600;
    } finally {
      S.lightBusy = false;
      busy(false);
    }
  }

  function renderFinishCta(host) {
    host.innerHTML = '<div class="card"><div class="eyebrow">Fin</div><h1>Pasos finalizados</h1>'
      + '<p class="hint">Genera el veredicto con los resultados disponibles.</p>'
      + '<div class="actions"><button class="primary" data-action="finish">Ver veredicto</button></div></div>';
  }

  function renderVerdict(host) {
    var v = S.run.verdict || {};
    var labels = { door: 'Puerta', presence: 'Presencia', light: 'Luz' };
    var icons = { PASS: '✓', FAIL: '✕', UNVERIFIED: '?', SKIP: '—', NOT_INSTALLED: '—' };
    var cls = { PASS: 'ok', FAIL: 'bad', UNVERIFIED: 'warnc', SKIP: 'warnc', NOT_INSTALLED: 'muted' };
    var stLabel = STATUS_LABEL;
    var title = S.run.status === 'abandoned' ? 'Verificación interrumpida' : ({
      CORRECT: 'Verificación correcta', WITH_RESERVES: 'Correcta con reservas',
      REVIEW: 'Revisar instalación', INCOMPLETE: 'Verificación incompleta', NOT_EVALUABLE: 'No evaluable'
    }[v.verdict || 'INCOMPLETE'] || 'Verificación');
    var html = '<div class="card">';
    html += '<div class="eyebrow">Veredicto</div><h1 class="' + (v.verdict === 'CORRECT' ? 'ok' : v.verdict === 'REVIEW' ? 'bad' : 'warnc') + '">'
      + esc(title) + '</h1>';
    html += '<div class="techgrid">';
    Object.keys(labels).forEach(function (k) {
      var st = (v.devices || {})[k] || 'PENDING';
      html += '<div class="techrow"><span>' + labels[k] + '</span><span class="' + (cls[st] || '') + '">'
        + (icons[st] || '·') + ' ' + esc(stLabel[st] || st) + '</span></div>';
    });
    var soakLabel = { PASS: 'Correcto', FAIL: 'Revisar', PENDING: 'Pendiente' }[v.soak || 'PENDING'] || 'Pendiente';
    html += '<div class="techrow"><span>Reposo</span><span>' + esc(soakLabel) + '</span></div>';
    html += '</div>';
    var settings = (S.run.calibration && S.run.calibration.initial_settings) || {};
    if (settings.maximum_range != null) {
      html += '<p class="hint">Configuración inicial: sensibilidad ' + settings.radar_sensitivity
        + '/' + sensMax() + ' · alcance ' + settings.maximum_range + ' m · fading ' + settings.fading_time + ' s</p>';
    }
    if (v.soak !== 'PASS') {
      html += '<p class="hint">El reposo revisa los últimos 30 minutos con la sala vacía. Puedes comprobarlo ahora o al volver a abrir la sala.</p>';
    }
    html += '<div class="actions">';
    if (v.verdict === 'REVIEW' || v.verdict === 'INCOMPLETE') {
      html += '<button class="primary" data-action="new">Repetir verificación</button>';
    }
    if (v.soak !== 'PASS') html += '<button data-action="soak">Comprobar reposo</button>';
    html += '<button class="' + (v.verdict === 'CORRECT' ? 'primary' : '') + '" data-action="export">Descargar informe</button>';
    html += '<button class="ghost" data-action="new">Nueva verificación</button>';
    html += '</div></div>';
    host.innerHTML = html;
  }

  function renderTech() {
    var body = $('techBody');
    if (!body) return;
    var p = S.preflight || {};
    var d = (p.devices) || {};
    var rows = [];
    rows.push(['Sala', (p.room && p.room.code) || '—']);
    rows.push(['Actor', (p.room && p.room.room_type_code) || '—']);
    rows.push(['Run', (S.run && S.run.run_id) || '—']);
    rows.push(['Versión', 'F104']);
    rows.push(['Técnico', (S.run && S.run.operator) || operator() || '—']);
    ['proximity', 'presence', 'switch'].forEach(function (k) {
      var dev = d[k];
      if (!dev) return;
      rows.push([dev.label || k, (dev.model || '') + ' · ' + (dev.transport || '') + ' · '
        + (dev.battery_pct != null ? 'pila ' + dev.battery_pct + '%' : '—')
        + ' · ' + healthLine(dev)]);
    });
    var settings = p.settings || {};
    if (settings.maximum_range != null) {
      rows.push(['Radar', 'sens ' + settings.radar_sensitivity + '/' + sensMax() + ' · alcance ' + settings.maximum_range
        + ' m · mín ' + settings.minimum_range + ' m · delay ' + settings.detection_delay
        + ' s · fading ' + settings.fading_time + ' s']);
    }
    if (p.settings_age_seconds != null) rows.push(['Config recibida', age(p.settings_age_seconds)]);
    if (p.radar_settings_valid === false) rows.push(['Config radar', 'INVÁLIDA — restaurar']);
    if (S.run && S.run.door_polarity) rows.push(['Polaridad puerta', S.run.door_polarity.value]);
    body.innerHTML = rows.map(function (r) {
      return '<div class="techrow"><span>' + esc(r[0]) + '</span><span>' + esc(r[1]) + '</span></div>';
    }).join('');
  }

  // ── acciones ─────────────────────────────────────────────────────────
  async function startRun() {
    if (!operator()) { toast('Escribe el nombre del técnico'); $('operator').focus(); return; }
    localStorage.setItem(LS_OP, operator());
    busy(true);
    try {
      var data = await api(V2 + '/run/start', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ room_id: roomId(), operator: operator() })
      });
      S.run = data.run;
      S.stepId = currentStep();
      S.attempt = null;
      S.attemptData = null;
      S.lightPhase = 'idle';
      S.human = { prep_off: null, on: null, off: null, telemetry_on: null, telemetry_off: null };
      saveRunLocal();
      render();
    } catch (e) { banner(e.message, 'bad'); }
    finally { busy(false); }
  }

  async function startAttempt(stepId) {
    busy(true);
    stopPolling();
    try {
      var data = await api(V2 + '/attempt/start', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ run_id: S.run.run_id, step_id: stepId })
      });
      S.attempt = data.attempt;
      S.attemptData = null;
      S.human = { prep_off: null, on: null, off: null, telemetry_on: null, telemetry_off: null };
      S.lightPhase = 'idle';
      S.radarKey = null;
      S.doorKey = null;
      S.radarPhaseKey = null;
      S.radarState = null;
      S.radarStateKey = null;
      S.lastRadarState = null;
      // F112: no se envia ninguna orden al crear el intento. La fase
      // persistida (PREPARE_OFF) indica al operador el siguiente paso.
      await reloadRun();
      render();
    } catch (e) {
      banner(e.message, 'bad');
      if (e.data && e.data.active) {
        toast('Hay una prueba en curso en esta sala');
      }
    } finally { busy(false); }
  }

  function lightHumanFromServer() {
    var l = lightStep() || {};
    var h = l.human || {};
    var tel = l.telemetry || {};
    return {
      prep_off: h.prep_off === true ? true : (h.prep_off === false ? false : null),
      on: h.on === true ? true : (h.on === false ? false : null),
      off: h.off === true ? true : (h.off === false ? false : null),
      telemetry_on: tel.on === undefined ? null : tel.on,
      telemetry_off: tel.off === undefined ? null : tel.off
    };
  }

  async function checkAttempt(stepId) {
    var att = activeAttemptFor(stepId);
    if (!att) { toast('Primero empieza la prueba'); return; }
    var lightHuman = stepId === 'light' ? lightHumanFromServer() : null;
    if (stepId === 'light' && (lightHuman.prep_off === null || lightHuman.on === null || lightHuman.off === null)) {
      toast('Completa la preparación, el encendido y el apagado');
      return;
    }
    stopPolling();
    busy(true);
    try {
      var body = {
        run_id: S.run.run_id, step_id: stepId, attempt_id: att.attempt_id,
        check_id: 'c-' + Date.now() + '-' + Math.random().toString(36).slice(2, 6)
      };
      if (stepId === 'light') body.human = lightHuman;
      await api(V2 + '/attempt/check', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
      });
      await reloadRun();
      await loadPreflight();
      S.attemptData = null;
      render();
      var res = document.querySelector('.result');
      if (res) res.focus();
    } catch (e) { banner(e.message, 'bad'); }
    finally { busy(false); }
  }

  async function cancelAttempt(stepId) {
    var att = activeAttemptFor(stepId);
    if (!att) return;
    if (!confirm('¿Cancelar esta prueba? La ventana se cerrará sin veredicto.')) return;
    stopPolling();
    busy(true);
    try {
      await api(V2 + '/attempt/cancel', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ run_id: S.run.run_id, step_id: stepId, attempt_id: att.attempt_id })
      });
      await reloadRun();
      S.attemptData = null;
      S.lightPhase = 'idle';
      render();
    } catch (e) { banner(e.message, 'bad'); }
    finally { busy(false); }
  }

  async function invertPolarity() {
    var current = (S.run && S.run.door_polarity && S.run.door_polarity.value) || 'normal';
    var force = current === 'inverted' ? 'normal' : 'inverted';
    busy(true);
    try {
      var data = await api(V2 + '/door/polarity', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ room_id: roomId(), run_id: S.run.run_id,
          physical: 'CLOSED', force: force })
      });
      toast(data.message || 'Polaridad invertida. Repite los ciclos.');
      await reloadRun();
      await loadPreflight();
      var step = S.run.steps && S.run.steps.door;
      if (step) step.status = 'PENDING';
      S.stepId = 'door';
      S.attempt = null;
      S.attemptData = null;
      render();
    } catch (e) { banner(e.message, 'bad'); }
    finally { busy(false); }
  }

  async function polarity() {
    busy(true);
    try {
      var data = await api(V2 + '/door/polarity', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ room_id: roomId(), run_id: S.run.run_id, physical: 'CLOSED' })
      });
      await reloadRun();
      await loadPreflight();
      toast(data.message || 'Polaridad comprobada');
      render();
    } catch (e) {
      if (e.status === 422) toast(e.message);
      else banner(e.message, 'bad');
    } finally { busy(false); }
  }

  async function tune(phase) {
    var stepId = phase === 'inside' ? 'radar_inside' : 'radar_outside';
    var att = activeAttemptFor(stepId);
    if (!att) { toast('Primero empieza la prueba'); return; }
    busy(true);
    try {
      var data = await api(V2 + '/radar/tune', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ run_id: S.run.run_id, step_id: stepId, attempt_id: att.attempt_id, phase: phase })
      });
      toast(data.message || (data.applied ? 'Ajuste aplicado' : 'Ajuste no confirmado'));
      await refreshEvents();
      await loadPreflight();
      render();
    } catch (e) { banner(e.message, 'bad'); }
    finally { busy(false); }
  }

  async function calibrateCall(action) {
    var att = activeAttemptFor(S.stepId);
    if (!att && action !== 'restore') throw new Error('Primero empieza la prueba');
    return await api(V2 + '/radar/calibrate', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ run_id: S.run.run_id, step_id: S.stepId,
        attempt_id: att ? att.attempt_id : '', action: action })
    });
  }

  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  async function calibrate(action) {
    busy(true);
    try {
      var data = await calibrateCall(action);
      if (data.message) toast(data.message);
      if (data.action === 'reposition' || (data.plan && data.plan.action === 'reposition')) {
        banner('No quedan ajustes automáticos. Revisa la orientación o la ubicación del radar.', 'warn');
      }
      if (data.warning) banner(data.warning, 'warn');
      if (data.action === 'restore' && data.ok) toast('Ajustes iniciales restaurados y confirmados');
      await reloadRun();
      await loadPreflight();
      await pollAttempt();
      render();
    } catch (e) { banner(e.message, 'bad'); }
    finally { busy(false); }
  }

  async function applyAndMeasure() {
    busy(true);
    try {
      var applied = await calibrateCall('apply');
      if (applied.warning) banner(applied.warning, 'warn');
      if (applied.action === 'reposition' || (applied.plan && applied.plan.action === 'reposition')) {
        banner('No quedan ajustes automáticos. Revisa la orientación o la ubicación del radar.', 'warn');
      }
      if (applied.applied === true) {
        await sleep(2500);
        await calibrateCall('measure');
      }
      await reloadRun();
      await loadPreflight();
      await pollAttempt();
      render();
    } catch (e) { banner(e.message, 'bad'); }
    finally { busy(false); }
  }

  async function resetRun(targetRunId) {
    var runId = targetRunId || (S.run && S.run.run_id) || (S.preflight && S.preflight.active_run && S.preflight.active_run.run_id);
    if (!runId) { toast('No hay una verificación activa para reiniciar'); return; }
    if (!confirm('Se guardará la prueba actual como interrumpida y se empezará otra desde Puerta. El radar vuelve a la base 6,0 m y se limpia la calibración anterior. ¿Continuar?')) return;
    busy(true);
    stopPolling();
    try {
      var data = await api(V2 + '/run/reset', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ run_id: runId, operator: operator() })
      });
      S.run = data.run;
      S.stepId = currentStep();
      S.attempt = null;
      S.attemptData = null;
      S.human = { prep_off: null, on: null, off: null, telemetry_on: null, telemetry_off: null };
      S.lightPhase = 'idle';
      S.radarKey = null;
      saveRunLocal();
      await loadPreflight();
      render();
      toast('Prueba reiniciada desde Puerta');
    } catch (e) {
      banner(e.message, 'bad');
    } finally { busy(false); }
  }

  async function finishRun() {
    busy(true);
    try {
      var data = await api(V2 + '/run/finish', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ run_id: S.run.run_id })
      });
      S.run = data.run;
      saveRunLocal();
      render();
      $('mainCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (e) { banner(e.message, 'bad'); }
    finally { busy(false); }
  }

  async function soak() {
    busy(true);
    try {
      var data = await api(V2 + '/run/soak', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ run_id: S.run.run_id })
      });
      S.run.soak = data.soak;
      S.run.verdict = data.verdict;
      render();
      toast('Reposo: ' + data.soak.status);
    } catch (e) {
      if (e.status === 422 && e.data && e.data.remaining_seconds) {
        var m = Math.ceil(e.data.remaining_seconds / 60);
        toast('Faltan ' + m + ' minutos para poder comprobar el reposo');
      } else banner(e.message, 'bad');
    } finally { busy(false); }
  }

  async function reloadRun() {
    S.run = await api(V2 + '/get?id=' + encodeURIComponent(S.run.run_id));
    if (!S.stepId) S.stepId = currentStep();
  }

  function advance() {
    stopPolling();
    S.attempt = null;
    S.attemptData = null;
    S.lightPhase = 'idle';
    S.radarKey = null;
    S.doorKey = null;
    S.radarPhaseKey = null;
    S.radarState = null;
    S.radarStateKey = null;
    S.lastRadarState = null;
    S.stepId = currentStep();
    if (!S.stepId) { finishRun(); return; }
    render();
  }

  async function restart(stepId) {
    if (stepId === 'radar_inside' || stepId === 'radar_outside') {
      // F110: repetir el radar exige volver a la base y limpiar toda la
      // evidencia; no se puede reutilizar el alcance ni el punto anterior.
      await resetRun();
      return;
    }
    if (!confirm('¿Repetir este paso? Se abrirá una ventana nueva.')) return;
    stopPolling();
    S.stepId = stepId;
    S.attempt = null;
    S.attemptData = null;
    S.lightPhase = 'idle';
    S.radarKey = null;
    S.doorKey = null;
    S.radarPhaseKey = null;
    // El check anterior queda en el informe; se permite un intento nuevo.
    var step = S.run.steps[stepId];
    if (step) step.status = 'PENDING';
    render();
  }

  // ── polling de la ventana del intento ────────────────────────────────
  function updateRadarDom() {
    var st = S.radarState || {};
    var cd = st.countdown || null;
    var timer = $('radarTimer');
    if (timer && cd) timer.textContent = cd.seconds_remaining + ' s';
    var live = rawPresence(st);
    var liveEl = $('radarLive');
    if (liveEl) {
      liveEl.textContent = live.text;
      liveEl.className = 'pill ' + live.cls;
    }
    var m = st.last_measurement || {};
    var chip = $('radarPresence');
    if (chip) {
      chip.textContent = presenceText(m);
      chip.className = 'pill ' + presencePillCls(m);
    }
    var phase = $('radarPhase');
    if (phase && st.phase) phase.textContent = st.phase;
    var distance = $('radarDistance');
    var dist = m.distance || {};
    if (distance) {
      if (dist.samples > 0) {
        distance.textContent = 'Distancia por eventos: ' + (dist.median != null ? dist.median.toFixed(2) + ' m' : '—')
          + ' · ' + qualityLabel(dist.quality)
          + ' · ' + (dist.valid || 0) + ' con distancia / ' + (dist.samples || 0) + ' reportes';
      } else {
        distance.textContent = distanceText(st, m);
      }
    }
    var pointEl = $('radarPoint');
    if (pointEl) pointEl.textContent = pointText(st);
    var evidenceEl = $('radarDistanceEvidence');
    if (evidenceEl) evidenceEl.textContent = distanceEvidenceText(st);
    var authorityEl = $('radarAuthority');
    if (authorityEl) authorityEl.textContent = authorityText(st);
    var queryEl = $('radarQuery');
    if (queryEl) queryEl.textContent = queryText(st);
    var commEl = $('radarComm');
    if (commEl) commEl.textContent = communicationText(st);
    var warning = $('radarWarning');
    if (warning && st.message) warning.textContent = st.message;
  }

  function stopPolling() {
    if (S.pollTimer) clearInterval(S.pollTimer);
    S.pollTimer = null;
    S.pollStep = null;
  }

  function startPolling(stepId) {
    if (S.pollTimer && S.pollStep === stepId) return;
    stopPolling();
    S.pollStep = stepId;
    S.pollTimer = setInterval(function () {
      if (!document.hidden) pollAttempt();
    }, 1000);
    pollAttempt();
  }

  function radarIsCurrent() {
    return S.stepId === 'radar_inside' || S.stepId === 'radar_outside';
  }

  async function pollAttempt() {
    if (S.pollBusy) return;
    S.pollBusy = true;
    try {
      if (radarIsCurrent()) {
        var st = await api(V2 + '/radar/state?run_id=' + encodeURIComponent(S.run.run_id)
          + '&step_id=' + encodeURIComponent(S.stepId), { cache: 'no-store' });
        applyRadarState(st);
        return;
      }
      var att = S.attempt;
      if (!att) return;
      var d = await api(V2 + '/attempt/events?run_id=' + encodeURIComponent(S.run.run_id)
        + '&step_id=' + encodeURIComponent(S.stepId)
        + '&attempt_id=' + encodeURIComponent(att.attempt_id), { cache: 'no-store' });
      if (S.attempt && S.attempt.attempt_id === att.attempt_id) {
        S.attemptData = d;
        if (S.stepId === 'door') {
          var door = (d.door) || {};
          var dk = (door.count || 0) + ':' + (door.waiting_for || '');
          if (S.doorKey !== dk) {
            S.doorKey = dk;
            render();
          }
        } else {
          render();
        }
      }
    } catch (e) {
      if (e.status === 409) stopPolling();
    } finally {
      S.pollBusy = false;
    }
  }

  function applyRadarState(st) {
    var previous = S.lastRadarState;
    S.radarState = st;
    S.lastRadarState = st.state || null;
    var key = [st.phase, st.state, (st.next_actions || []).join(','),
      (st.active_operation && st.active_operation.operation_id) || '',
      st.config_version].join('|');
    if (S.radarStateKey !== key) {
      S.radarStateKey = key;
      render();
    } else {
      updateRadarDom();
    }
    var cd = st.countdown || null;
    var opId = st.active_operation && st.active_operation.operation_id;
    if (st.state === 'VERIFY_READY' && opId && S.autoFinishOp !== opId + ':finish_verify') {
      S.autoFinishOp = opId + ':finish_verify';
      radarOp('finish_verify');
      return;
    }
    if (st.state === 'MEASURING' && cd && cd.kind === 'verify' && cd.seconds_remaining <= 0) {
      if (opId && S.autoFinishOp !== opId + ':finish_verify') {
        S.autoFinishOp = opId + ':finish_verify';
        radarOp('finish_verify');
        return;
      }
    }
    if (st.state === 'MEASURING' && cd && cd.kind === 'measure' && cd.seconds_remaining <= 0) {
      if (opId && S.autoFinishOp !== opId + ':finish_measure') {
        S.autoFinishOp = opId + ':finish_measure';
        radarOp('finish_measure');
      }
    }
    if (previous === 'STABILIZING' && st.state === 'IDLE' && st.phase !== 'DONE') {
      if (st.manual_start_required) {
        // Tras un ajuste de pasillo/reentrada hay que volver a colocarse.
        return;
      }
      if (st.raw_presence_stale) {
        banner('El radar lleva un rato sin reportar. Muévete ligeramente y pulsa Empezar medición.', 'warn');
      } else if (st.phase === 'REENTRY' && String(st.raw_presence_state || '').toUpperCase() === 'PRESENT') {
        banner('El radar aún te detecta. Comprueba que estás en el punto exterior ya verificado; si sigues dentro del alcance, aléjate hasta que deje de detectarte.', 'warn');
      } else if (st.phase === 'OUTSIDE_VERIFY' || st.phase === 'OUTSIDE_MEASURE') {
        radarOp(st.phase === 'OUTSIDE_VERIFY' ? 'start_verify' : 'start_measure');
      } else {
        radarOp(st.phase === 'REENTRY' ? 'start_reentry' : 'start_measure');
      }
    }
  }

  async function radarOp(action) {
    busy(true);
    try {
      var att = activeAttemptFor(S.stepId);
      var d = await api(V2 + '/radar/operation', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ run_id: S.run.run_id, step_id: S.stepId,
          attempt_id: att ? att.attempt_id : '', action: action })
      });
      S.radarState = d;
      S.radarStateKey = null;
      S.lastRadarState = null;
      if (action === 'advance' && S.stepId === 'radar_inside'
          && (d.phase === 'OUTSIDE_MEASURE' || d.phase === 'OUTSIDE_SCAN' || d.phase === 'OUTSIDE_FIXED')) {
        await reloadRun();
        S.stepId = 'radar_outside';
        S.radarState = null;
        await startAttempt('radar_outside');
        return;
      }
      applyRadarState(d);
    } catch (e) {
      if (action.indexOf('finish_') === 0) S.autoFinishOp = null;
      if (e.message === 'presence_stale') {
        banner('El radar lleva un rato sin reportar. Muévete ligeramente y vuelve a intentarlo.', 'warn');
      } else if (e.message === 'reentry_not_clear') {
        banner('El radar aún te detecta. Comprueba que estás en el punto exterior ya verificado; si sigues dentro del alcance, aléjate hasta que deje de detectarte.', 'warn');
      } else if (e.message === 'no_distance_separation') {
        banner('No hay separación por distancia entre el punto interior y el exterior. No voy a bajar la sensibilidad a ciegas: revisa la colocación y repite la medición exterior.', 'warn');
      } else {
        banner(e.message, 'bad');
      }
    } finally {
      busy(false);
    }
  }

  // ── eventos / tech ───────────────────────────────────────────────────
  async function refreshEvents() {
    if (!roomId()) return;
    try {
      var data = await api(V2 + '/events?room_id=' + roomId(), { cache: 'no-store' });
      S.lastEvents = data.events || [];
      S.preflight = S.preflight || {};
      S.preflight.live = data.live;
      renderEvents();
      if (S.stepId === 'door') refreshDoorChecks();
      if (S.stepId === 'light') renderTech();
    } catch (e) { /* silencioso */ }
  }

  function renderEvents() {
    var host = $('eventsBody');
    if (!host) return;
    if (!S.lastEvents.length) { host.innerHTML = '<div class="hint">Sin eventos recientes</div>'; return; }
    var rows = S.lastEvents.slice(0, 12).map(function (e) {
      var applied = e.applied === true;
      var st = applied ? 'aplicado' : (e.applied === false ? (e.discard_reason || 'descartado') : 'pendiente');
      return '<tr><td class="timestamp">' + esc((e.occurred_at || '').replace('T', ' ').replace(/\..*/, '').slice(11))
        + '</td><td>' + esc(e.sensor) + '</td><td>' + esc(e.value) + '</td><td>' + esc(st) + '</td></tr>';
    }).join('');
    host.innerHTML = '<table><thead><tr><th>Hora</th><th>Sensor</th><th>Valor</th><th>Estado</th></tr></thead><tbody>'
      + rows + '</tbody></table>';
  }

  function renderLiveRadar() {
    var live = (S.preflight && S.preflight.live) || {};
    var p = $('radarPresence');
    if (p) {
      var st = live.presence_state || 'UNKNOWN';
      p.textContent = 'Presencia: ' + st + (live.presence_stale ? ' (sin datos)' : '');
      p.className = 'pill ' + (st === 'PRESENT' && !live.presence_stale ? 'ok' : (live.presence_stale ? 'warn' : 'dim'));
    }
    var s = $('radarSettings');
    var settings = (S.preflight && S.preflight.settings) || {};
    if (s && settings.maximum_range != null) {
      s.textContent = 'Alcance ' + settings.maximum_range + ' m · sens ' + settings.radar_sensitivity + '/' + sensMax();
    }
    var att = S.stepId ? activeAttemptFor(S.stepId) : null;
    var el = $('radarElapsed');
    if (el && att) {
      var sec = Math.max(0, Math.floor((Date.now() - Date.parse(att.started_at)) / 1000));
      el.textContent = 'Ventana abierta: ' + sec + ' s';
    }
  }

  function refreshDoorChecks() {
    var host = $('doorChecks');
    if (!host) return;
    var evs = S.lastEvents.filter(function (e) { return e.sensor === 'PROXIMITY' && e.applied === true; }).slice(-6);
    if (!evs.length) {
      host.innerHTML = '<div class="check"><span class="dot"></span> Esperando eventos de la puerta…</div>';
      return;
    }
    host.innerHTML = evs.map(function (e) {
      return '<div class="check"><span class="dot ok"></span> ' + esc(e.value) + ' · '
        + esc((e.occurred_at || '').replace('T', ' ').replace(/\..*/, '').slice(11)) + '</div>';
    }).join('');
  }

  // ── runs ─────────────────────────────────────────────────────────────
  async function showRuns() {
    try {
      var list = await api(V2 + '/runs');
      var html = '';
      if (!list.length) html = '<p class="hint">Todavía no hay verificaciones.</p>';
      else {
        html = '<table class="runs"><thead><tr><th>Run</th><th>Sala</th><th>Técnico</th><th>Resultado</th><th></th></tr></thead><tbody>';
        list.forEach(function (r) {
          var vv = (r.verdict && r.verdict.verdict) || '';
          var label = {
            CORRECT: 'Correcta', WITH_RESERVES: 'Con reservas', REVIEW: 'Revisar',
            INCOMPLETE: 'Incompleta', NOT_EVALUABLE: 'No evaluable'
          }[vv] || (r.status === 'abandoned' ? 'Interrumpida' : (r.status === 'finished' ? 'Finalizada' : 'En curso'));
          html += '<tr><td>' + esc(r.run_id) + '</td><td>' + esc(r.room_id) + '</td><td>' + esc(r.operator || '—')
            + '</td><td>' + esc(label) + '</td><td><button data-open="' + esc(r.run_id) + '">Abrir</button></td></tr>';
        });
        html += '</tbody></table>';
      }
      $('runsBody').innerHTML = html;
      $('runsDialog').showModal();
      Array.prototype.forEach.call($('runsBody').querySelectorAll('[data-open]'), function (b) {
        b.onclick = function () { openRun(b.getAttribute('data-open')); };
      });
    } catch (e) { toast('No se pudieron listar las verificaciones'); }
  }

  async function openRun(id) {
    try {
      var run = await api(V2 + '/get?id=' + encodeURIComponent(id));
      S.run = run;
      S.stepId = currentStep();
      S.attempt = null;
      if ($('roomSel').value !== String(run.room_id)) {
        $('roomSel').value = String(run.room_id);
        await loadPreflight();
      }
      saveRunLocal();
      $('runsDialog').close();
      render();
    } catch (e) { toast('No se pudo abrir la verificación'); }
  }

  // ── utilidades ───────────────────────────────────────────────────────
  function busy(on) {
    S.busy = !!on;
    var btns = document.querySelectorAll('#mainCard button');
    Array.prototype.forEach.call(btns, function (b) { b.disabled = on; });
  }

  function bind() {
    $('roomSel').onchange = async function () {
      localStorage.setItem(LS_ROOM, String(roomId()));
      S.run = null; S.stepId = null; S.attempt = null;
      await loadPreflight();
      S.run = await loadLocalRun();
      if (S.run) S.stepId = currentStep();
      render();
    };
    $('operator').onchange = function () { localStorage.setItem(LS_OP, operator()); };
    $('btnRuns').onclick = showRuns;
    $('btnPauseAutomation').onclick = toggleAutomationPause;
    $('btnResetRun').onclick = function () { resetRun(); };
    $('runsClose').onclick = function () { $('runsDialog').close(); };
    $('btnRefreshEvents').onclick = refreshEvents;
    $('mainCard').addEventListener('click', function (e) {
      var b = e.target.closest('[data-action]');
      if (!b || b.disabled) return;
      var a = b.getAttribute('data-action');
      var step = b.getAttribute('data-step');
      if (a === 'retry-preflight') loadPreflight().then(render);
      else if (a === 'start-run') startRun();
      else if (a === 'resume') openRun(b.getAttribute('data-run'));
      else if (a === 'reset-run') resetRun(b.getAttribute('data-run'));
      else if (a === 'polarity') polarity();
      else if (a === 'invert-polarity') invertPolarity();
      else if (a === 'start-attempt') startAttempt(step);
      else if (a === 'check') checkAttempt(step);
      else if (a === 'cancel') cancelAttempt(step);
      else if (a === 'tune') tune(b.getAttribute('data-phase'));
      else if (a === 'radar-op') radarOp(b.getAttribute('data-op'));
      else if (a === 'calibrate') {
        var op = b.getAttribute('data-op');
        if (op === 'apply') applyAndMeasure();
        else if (op === 'apply-only') calibrate('apply');
        else calibrate(op);
      }
      else if (a === 'light') {
        var lightValue = b.getAttribute('data-value');
        lightCall(b.getAttribute('data-op'), lightValue === null ? null : lightValue === '1');
      }
      else if (a === 'advance') advance();
      else if (a === 'restart') restart(step);
      else if (a === 'finish') finishRun();
      else if (a === 'soak') soak();
      else if (a === 'export') window.location = V2 + '/export?id=' + encodeURIComponent(S.run.run_id) + '&format=md';
      else if (a === 'new') {
        if (!confirm('¿Empezar una verificación nueva? La actual queda guardada.')) return;
        localStorage.removeItem(LS_RUN + roomId());
        S.run = null; S.stepId = null; S.attempt = null;
        loadPreflight().then(render);
      }
    });
  }

  document.addEventListener('DOMContentLoaded', boot);
  if (document.readyState !== 'loading') boot();
})();

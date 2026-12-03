/**
 * sheet.js — ficha lateral de la habitación y emergentes del plano
 * (F149 / RF-578, RF-579).
 *
 * HTML puro: no usa Three.js. Recibe los datos ya cargados por `api.js` y los
 * pinta; las acciones las delega en el callback `onAction`.
 */
export function createSheet(root, options) {
  const opts = options || {};
  const onAction = opts.onAction || (() => {});
  const el = document.createElement('aside');
  el.className = 'vv-sheet';
  el.setAttribute('aria-hidden', 'true');
  el.innerHTML = '';
  root.appendChild(el);

  let currentRoom = null;

  function esc(value) {
    return String(value === null || value === undefined ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function badge(text, kind) {
    return `<span class="vv-chip vv-chip--${esc(kind || 'neutral')}">${esc(text)}</span>`;
  }

  function fmtTime(value) {
    if (!value) return '—';
    const d = new Date(String(value).replace(' ', 'T') + (String(value).endsWith('Z') ? '' : 'Z'));
    return isFinite(d.getTime()) ? d.toLocaleString('es-ES', { hour12: false }) : String(value);
  }

  function humanStatus(value) {
    const map = {
      FREE: 'Libre', OCCUPIED: 'Ocupada', RESERVED: 'Reservada', CLEANING: 'Limpieza',
      OUT_OF_SERVICE: 'Fuera de servicio', MAINTENANCE: 'Mantenimiento', BLOCKED: 'Bloqueada',
    };
    return value ? (map[String(value).toUpperCase()] || String(value)) : null;
  }

  /** `hotel-realm-ch9` → `CH 09` (F149.1). */
  function channelLabel(code) {
    const m = /-ch(\d+)$/i.exec(String(code || ''));
    if (!m) return String(code || '—');
    const n = Number(m[1]);
    return 'CH ' + (n < 10 ? '0' + n : n);
  }

  /** F203 — motivo legible de una apertura sin estancia. */
  function unattendedReason(reason) {
    const map = {
      repeat_open: 'nueva apertura con la puerta ya abierta',
      no_close: 'apertura sin cierre registrado',
      no_presence: 'ciclo cerrado sin presencia',
      presence_brief: 'presencia muy breve',
      cycle_without_stay: 'ciclo completo sin estancia',
      closed_with_credential: 'cerrada con credencial, sin estancia'
    };
    return map[String(reason || '')] || 'actividad sin estancia';
  }

  function renderLoading() {
    el.innerHTML = '<div class="vv-sheet__head"><h2>Cargando…</h2></div><div class="vv-sheet__body"><div class="vv-skeleton"></div></div>';
  }

  /** Salida de la vista agregada del plano (`/api/v1/map/state`). */
  function render(room, status, events, view) {
    currentRoom = room;
    const v = view || {};
    const roomInfo = status.room || {};
    const stay = status.reservation || {};
    const occ = status.occupancy || {};
    const live = v.live || {};
    const occState = (v.occupancy || {}) || {};
    const door = status.door || {};
    const light = status.light || v.light || {};
    const lock = status.lock || {};
    const caps = status.capabilities || v.capabilities || {};
    const anomalies = status.anomalies || [];
    const cameras = (v.cameras && v.cameras.length ? v.cameras : (status.cameras || status.hotel_cameras || []));
    const devices = status.devices || [];
    const workers = Array.isArray(occ.workers_inside) ? occ.workers_inside : [];
    const workerCount = Number(occ.workers_inside_count || workers.length || 0);
    const qr = status.qr || v.qr || {};
    const noDevices = v.noDevices === true || v.device_state === 'NO_DEVICES';

    const stateName = v.stateName || humanStatus(roomInfo.status || (room && room.status));
    const code = (room && room.code) || roomInfo.code || '—';
    const position = room && room.position ? String(room.position) : null;
    const typeName = roomInfo.room_type || (room && room.room_type) || '—';
    const floor = v.floor || roomInfo.floor || (room && room.floor) || null;
    const packName = roomInfo.pack_name || (room && room.pack_name) || null;

    const rows = [];
    if (position) rows.push(['Posición en el plano', esc(position)]);
    rows.push(['Estado', badge(stateName || '—', stateName === 'OCUPADA' ? 'ok' : 'neutral')]);
    rows.push(['Tipo', esc(typeName)]);
    rows.push(['Planta', floor ? 'Planta ' + esc(floor) : '—']);
    rows.push(['Dispositivos', noDevices
      ? badge('sin dispositivos', 'danger') + ' <span class="vv-muted">sala aún sin pack</span>'
      : (packName ? esc(packName) : badge('configurada', 'ok'))]);
    rows.push(['Reserva', stay.active
      ? `${badge(stay.status || 'RESERVED', 'ok')} ${esc(fmtTime(stay.reserved_at || stay.started_at))}`
        + (stay.duracion_minutos ? ` <span class="vv-muted">${esc(stay.duracion_minutos)} min</span>` : '')
      : '—']);
    rows.push(['Entrada', stay.entry_confirmed_at ? esc(fmtTime(stay.entry_confirmed_at)) : '—']);
    rows.push(['Salida', stay.exit_detected_at ? esc(fmtTime(stay.exit_detected_at)) : '—']);
    rows.push(['Tiempo', stay.remaining_minutes !== undefined && stay.remaining_minutes !== null
      ? `${esc(stay.elapsed_minutes || 0)} min dentro · ${esc(stay.remaining_minutes)} min restantes`
        + (stay.overstay_minutes ? ` · ${badge(stay.overstay_minutes + ' min de exceso', 'danger')}` : '')
      : (occState.since ? 'Desde ' + esc(fmtTime(occState.since)) : '—')]);
    const occName = occState.state || live.occupancy_state || null;
    rows.push(['Ocupación', occName ? badge(occName, occName === 'OCCUPIED' ? 'ok' : 'neutral') : '—']);
    rows.push(['Personas dentro', [
      occ.guest_inside || (v.stay && v.stay.guest_inside) ? '👤 huésped' : '',
      workerCount ? '🧹 ' + workerCount + ' trabajador' + (workerCount > 1 ? 'es' : '')
        + (workers.length ? ': ' + workers.map((w) => esc(w.worker_name || ('#' + w.worker_id))).join(', ') : '') : '',
    ].filter(Boolean).join(' · ') || '—']);
    rows.push(['Puerta', `${badge(door.state || live.door_state || '—', (door.state || live.door_state) === 'OPEN' ? 'warn' : 'neutral')}`
      + (door.stale || live.door_stale ? ' <span class="vv-muted">sin datos recientes</span>' : '')
      + (door.last_open_at ? `<br><span class="vv-muted">Última apertura ${esc(fmtTime(door.last_open_at))}</span>` : '')]);
    rows.push(['Luz', light.installed
      ? badge(light.state
          || ((light.reported_state ? ('sin confirmar · ' + light.reported_state) : (light.pending_confirmation ? 'pendiente' : 'sin datos'))),
          light.state === 'ON' ? 'warn' : 'neutral')
        + (light.unreachable ? ' <span class="vv-muted">inalcanzable</span>' : '')
      : '—']);
    rows.push(['Presencia', (occ.presence_state || live.presence_state)
      ? badge(occ.presence_state || live.presence_state, 'neutral')
        + (occ.presence_age_seconds !== undefined && occ.presence_age_seconds !== null
          ? ` <span class="vv-muted">hace ${esc(occ.presence_age_seconds)} s</span>` : '')
        + (occ.presence_stale ? ' <span class="vv-muted">señal vieja</span>' : '')
      : '—']);
    rows.push(['Cerradura', lock.installed === false ? '—'
      : (lock.online === true ? badge('online', 'ok') : (lock.online === false ? badge('offline', 'danger') : '—'))
        + (lock.firmware ? ' <span class="vv-muted">' + esc(lock.firmware) + '</span>' : '')]);
    if (qr.status && qr.status !== 'NONE') {
      rows.push(['QR de huésped', badge(qr.status, 'ok')
        + (qr.valid_until ? ` <span class="vv-muted">válido hasta ${esc(fmtTime(qr.valid_until))}</span>` : '')]);
    }
    rows.push(['Anomalías', anomalies.length
      ? badge(String(anomalies.length) + ' abiertas', 'danger')
        + ' <span class="vv-muted">' + esc(anomalies.slice(0, 3).map((a) => a.type).join(', ')) + '</span>'
      : '—']);
    if (status.debt && (status.debt.open_count || status.debt.amount)) {
      rows.push(['Deuda', badge((status.debt.amount || (status.debt.open_count + ' pendientes')), 'danger')
        + (status.debt.overstay_minutes ? ` <span class="vv-muted">${esc(status.debt.overstay_minutes)} min de exceso</span>` : '')]);
    }
    if (v.unattended_activity) {
      const u = v.unattended_activity;
      rows.push(['Sin estancia', badge(u.level === 'review' ? 'a revisar' : 'informativo', u.level === 'review' ? 'warn' : 'neutral')
        + ` <span class="vv-muted">${esc(fmtTime(u.occurred_at))} · ${esc(unattendedReason(u.reason))}</span>`]);
    }
    if (v.last_access) {
      rows.push(['Último acceso', badge(v.last_access.result || '—', v.last_access.result === 'OK' ? 'ok' : 'danger')
        + ` <span class="vv-muted">${esc(v.last_access.kind || '')} · ${esc(fmtTime(v.last_access.occurred_at))}</span>`]);
    }
    if (roomInfo.notes) {
      rows.push(['Notas', esc(roomInfo.notes)]);
    }

    const eventItems = (events && events.items ? events.items : []).slice(0, 10).map((e) => `
      <li><span class="vv-ev__time">${esc(fmtTime(e.occurred_at || e.at))}</span>
          <span class="vv-ev__cat">${esc(e.category || e.source || '')}</span>
          <span class="vv-ev__text">${esc(e.type || e.summary || e.result || '')}</span></li>`).join('');

    const cameraItems = cameras.map((c) => `
      <li>${esc(channelLabel(c.code || c.label || c.id))} <span class="vv-muted">${esc(c.coverage || '')}</span>
        <button class="vv-btn vv-btn--ghost" data-camera="${esc(c.id || c.camera_id)}">▶ Directo</button></li>`).join('');

    const deviceItems = devices.map((d) => `
      <li>${esc(d.kind || d.type)} ${d.label ? '· ' + esc(d.label) : ''} ${d.online_state === 0 ? badge('offline', 'danger') : ''}</li>`).join('');

    el.innerHTML = `
      <header class="vv-sheet__head">
        <div>
          <h2>${esc(code)}</h2>
          <p class="vv-muted">
            ${esc([floor ? 'Planta ' + floor : '', position ? 'posición ' + position : '', typeName !== '—' ? typeName : '', packName || ''].filter(Boolean).join(' · '))}
          </p>
        </div>
        <button class="vv-btn vv-btn--icon" data-close aria-label="Cerrar ficha">✕</button>
      </header>
      <div class="vv-sheet__actions">
        <button class="vv-btn" data-act="unlock" ${(caps.lock === false || caps.unlock === false) ? 'disabled title="Sala sin cerradura"' : ''}>🔓 Abrir</button>
        <button class="vv-btn" data-act="light" ${caps.light === false ? 'disabled title="Sala sin luz"' : ''}>💡 Luz</button>
        <button class="vv-btn" data-act="occupations">👥 Ocupaciones</button>
      </div>
      <div class="vv-sheet__body">
        ${v.demo && v.demo.enabled ? '<p class="vv-demo-banner" role="note"><span aria-hidden="true">◈</span> Vista de demostración · las acciones no salen de esta pantalla</p>' : ''}
        <table class="vv-kv">${rows.map(([k, v]) => `<tr><th>${esc(k)}</th><td>${v}</td></tr>`).join('')}</table>
        ${cameraItems ? `<h3>Cámaras que la cubren</h3><ul class="vv-list">${cameraItems}</ul>` : ''}
        ${deviceItems ? `<h3>Dispositivos</h3><ul class="vv-list">${deviceItems}</ul>` : ''}
        ${eventItems ? `<h3>Últimos eventos</h3><ul class="vv-events">${eventItems}</ul>` : ''}
        <p class="vv-links">
          <a href="/dashboard?room=${esc(room ? room.room_id || room.roomId : '')}" target="_blank" rel="noopener">Croquis</a>
          <a href="/sensores?room=${esc(room ? room.room_id || room.roomId : '')}" target="_blank" rel="noopener">Sensores</a>
        </p>
      </div>`;

    el.querySelector('[data-close]').addEventListener('click', close);
    el.querySelectorAll('[data-act]').forEach((btn) => {
      btn.addEventListener('click', () => onAction(btn.dataset.act, currentRoom));
    });
    el.querySelectorAll('[data-camera]').forEach((btn) => {
      btn.addEventListener('click', () => onAction('camera', { room: currentRoom, cameraId: btn.dataset.camera }));
    });
    open();
  }

  /**
   * F149.2: hueco de la planta sin habitación asignada. La ficha se abre igual
   * (petición del operador) pero sin datos y con las acciones desactivadas.
   */
  function renderUnassigned(info) {
    const i = info || {};
    currentRoom = { code: i.code, room_id: null, roomId: null, floor: i.floor || null };
    const rows = [
      ['Estado', '—'],
      ['Tipo', '—'],
      ['Planta', i.floor ? 'Planta ' + esc(i.floor) : '—'],
      ['Posición', i.slot ? esc(i.slot) : '—'],
      ['Dispositivos', '—'],
      ['Reserva', '—'],
      ['Ocupación', '—'],
      ['Puerta', '—'],
      ['Luz', '—'],
      ['Presencia', '—'],
      ['Cámaras', '—'],
    ];
    el.innerHTML = `
      <header class="vv-sheet__head">
        <div>
          <h2>${esc(i.code || '—')}</h2>
          <p class="vv-muted">${esc(i.floor ? 'Planta ' + i.floor : 'Sin planta')} · hueco sin asignar</p>
        </div>
        <button class="vv-btn vv-btn--icon" data-close aria-label="Cerrar ficha">✕</button>
      </header>
      <p class="vv-sheet__note" role="note">Hueco sin habitación asignada · los datos se completarán cuando se asigne una sala a esta posición.</p>
      <div class="vv-sheet__actions">
        <button class="vv-btn" data-act="unlock" disabled title="Hueco sin habitación asignada">🔓 Abrir</button>
        <button class="vv-btn" data-act="light" disabled title="Hueco sin habitación asignada">💡 Luz</button>
        <button class="vv-btn" data-act="occupations" disabled title="Hueco sin habitación asignada">👥 Ocupaciones</button>
      </div>
      <div class="vv-sheet__body">
        <table class="vv-kv">${rows.map(([k, v]) => `<tr><th>${esc(k)}</th><td>${v}</td></tr>`).join('')}</table>
      </div>`;
    el.querySelector('[data-close]').addEventListener('click', close);
    open();
  }

  function open() {
    el.classList.add('vv-sheet--open');
    el.setAttribute('aria-hidden', 'false');
  }

  function close() {
    el.classList.remove('vv-sheet--open');
    el.setAttribute('aria-hidden', 'true');
    if (opts.onClose) opts.onClose();
  }

  function isLoading() {
    return el.innerHTML.indexOf('vv-skeleton') !== -1;
  }

  function isOpen() {
    return el.classList.contains('vv-sheet--open');
  }

  /** Resalta la ficha (acción «Info» del menú, ya abierta). */
  function focus() {
    if (!isOpen()) return;
    el.classList.add('vv-sheet--focus');
    clearTimeout(focus.timer);
    focus.timer = setTimeout(() => el.classList.remove('vv-sheet--focus'), 900);
    const closeBtn = el.querySelector('[data-close]');
    if (closeBtn) closeBtn.focus({ preventScroll: true });
  }

  return { el, render, renderLoading, renderUnassigned, open, close, isLoading, isOpen, focus, room: () => currentRoom };
}

/** Emergente genérico (ocupaciones y cámara). */
export function createModal(root, options) {
  const opts = options || {};
  const el = document.createElement('div');
  el.className = 'vv-modal';
  el.setAttribute('role', 'dialog');
  el.setAttribute('aria-modal', 'true');
  el.setAttribute('aria-hidden', 'true');
  root.appendChild(el);

  function show(title, contentHtml) {
    el.innerHTML = `
      <div class="vv-modal__backdrop" data-close></div>
      <div class="vv-modal__panel">
        <header class="vv-modal__head"><h2>${title}</h2>
          <button class="vv-btn vv-btn--icon" data-close aria-label="Cerrar">✕</button></header>
        <div class="vv-modal__body">${contentHtml}</div>
      </div>`;
    el.classList.add('vv-modal--open');
    el.setAttribute('aria-hidden', 'false');
    el.querySelectorAll('[data-close]').forEach((n) => n.addEventListener('click', hide));
    document.addEventListener('keydown', onKey);
    if (opts.onShow) opts.onShow(el);
  }

  function onKey(ev) {
    if (ev.key === 'Escape') hide();
  }

  function hide() {
    el.classList.remove('vv-modal--open');
    el.setAttribute('aria-hidden', 'true');
    document.removeEventListener('keydown', onKey);
    el.innerHTML = '';
    if (opts.onHide) opts.onHide();
  }

  return { el, show, hide, isOpen: () => el.classList.contains('vv-modal--open') };
}

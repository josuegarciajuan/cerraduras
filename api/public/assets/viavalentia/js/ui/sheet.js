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

  function renderLoading() {
    el.innerHTML = '<div class="vv-sheet__head"><h2>Cargando…</h2></div><div class="vv-sheet__body"><div class="vv-skeleton"></div></div>';
  }

  function render(room, status, events) {
    currentRoom = room;
    const stay = status.reservation || {};
    const occ = status.occupancy || {};
    const door = status.door || {};
    const light = status.light || {};
    const lock = status.lock || {};
    const caps = status.capabilities || {};
    const anomalies = status.anomalies || [];
    const cameras = (status.cameras || status.hotel_cameras || []);
    const devices = status.devices || [];

    const rows = [];
    rows.push(['Estado', badge(status.room_status || (room && room.status) || '—', 'neutral')]);
    rows.push(['Reserva', stay.active
      ? `${badge(stay.status || 'RESERVED', 'ok')} ${esc(fmtTime(stay.started_at || stay.reserved_at))}`
      : '—']);
    rows.push(['Ocupación', occ.state ? badge(occ.state, occ.state === 'OCCUPIED' ? 'ok' : 'neutral') : '—']);
    rows.push(['Personas dentro', (occ.guest_inside ? '👤 huésped' : '') + (occ.workers_inside ? ' 🧹 ' + occ.workers_inside : '') || '—']);
    rows.push(['Puerta', `${badge(door.state || '—', door.state === 'OPEN' ? 'warn' : 'neutral')}${door.stale ? ' <span class="vv-muted">sin datos</span>' : ''}`]);
    rows.push(['Luz', light.installed
      ? badge(light.state || (light.pending_confirmation ? 'pendiente' : 'sin datos'), light.state === 'ON' ? 'warn' : 'neutral')
        + (light.unreachable ? ' <span class="vv-muted">inalcanzable</span>' : '')
      : '—']);
    rows.push(['Presencia', occ.presence_state ? badge(occ.presence_state, 'neutral') : '—']);
    rows.push(['Cerradura', lock.online === true ? badge('online', 'ok') : (lock.online === false ? badge('offline', 'danger') : '—')
      + (lock.firmware ? ' <span class="vv-muted">' + esc(lock.firmware) + '</span>' : '')]);
    rows.push(['Anomalías', anomalies.length ? badge(String(anomalies.length) + ' abiertas', 'danger') : '—']);
    if (status.debt && status.debt.amount) {
      rows.push(['Deuda', badge(status.debt.amount + ' €', 'danger')]);
    }

    const eventItems = (events && events.items ? events.items : []).slice(0, 10).map((e) => `
      <li><span class="vv-ev__time">${esc(fmtTime(e.occurred_at || e.at))}</span>
          <span class="vv-ev__cat">${esc(e.category || e.source || '')}</span>
          <span class="vv-ev__text">${esc(e.type || e.summary || e.result || '')}</span></li>`).join('');

    const cameraItems = cameras.map((c) => `
      <li>${esc(c.code || c.label || c.id)} ${c.coverage ? `<span class="vv-muted">${esc(c.coverage)}</span>` : ''}
        <button class="vv-btn vv-btn--ghost" data-camera="${esc(c.id || c.camera_id)}">▶ Directo</button></li>`).join('');

    const deviceItems = devices.map((d) => `
      <li>${esc(d.kind || d.type)} ${d.label ? '· ' + esc(d.label) : ''} ${d.online_state === 0 ? badge('offline', 'danger') : ''}</li>`).join('');

    el.innerHTML = `
      <header class="vv-sheet__head">
        <div>
          <h2>${esc(room ? room.code : '')}</h2>
          <p class="vv-muted">${esc((room && room.floor ? 'Planta ' + room.floor : ''))}</p>
        </div>
        <button class="vv-btn vv-btn--icon" data-close aria-label="Cerrar ficha">✕</button>
      </header>
      <div class="vv-sheet__actions">
        <button class="vv-btn" data-act="unlock" ${caps.lock === false ? 'disabled title="Sala sin cerradura"' : ''}>🔓 Abrir</button>
        <button class="vv-btn" data-act="light" ${caps.light === false ? 'disabled title="Sala sin luz"' : ''}>💡 Luz</button>
        <button class="vv-btn" data-act="occupations">👥 Ocupaciones</button>
      </div>
      <div class="vv-sheet__body">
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

  return { el, render, renderLoading, open, close, isLoading, room: () => currentRoom };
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

/**
 * interaction.js — acciones del plano (F149 / RF-578, RF-579, RF-587).
 *
 * Une el menú en arco, la confirmación por pulsación, la ficha lateral, el
 * historial de ocupaciones y el directo de cámara. Toda la lógica comprobable
 * (máquina de «mantener pulsado», filtrado de acciones, luz optimista) vive en
 * `commands.js`; aquí solo está la parte de DOM.
 */
export function createInteraction(deps) {
  const api = deps.api;
  const commands = deps.commands;
  const sheet = deps.sheet;
  const modal = deps.modal;
  const cameraPopup = deps.cameraPopup;
  const root = deps.root;
  const onRoomAction = deps.onRoomAction || (() => {});
  const toast = deps.toast || (() => {});
  const readOnly = deps.readOnly === true;
  // F149.1: la demo inyecta un ejecutor puramente local. Si no llega, se usa la
  // API real sin cambiar ninguna llamada existente.
  const executor = deps.actionExecutor || {
    unlock: (roomId) => api.unlock(roomId),
    light: (roomId, state) => api.light(roomId, state),
    status: (roomId) => api.status(roomId),
    events: (roomId, limit) => api.events(roomId, limit),
    occupations: (roomId, query) => api.occupations(roomId, query),
    occupation: (id) => api.occupation(id),
  };

  const arc = document.createElement('div');
  arc.className = 'vv-arc';
  arc.setAttribute('role', 'menu');
  arc.setAttribute('aria-hidden', 'true');
  root.appendChild(arc);

  const toastEl = document.createElement('div');
  toastEl.className = 'vv-toast';
  toastEl.setAttribute('role', 'status');
  toastEl.setAttribute('aria-live', 'polite');
  root.appendChild(toastEl);

  function showToast(text, kind) {
    toastEl.textContent = text;
    toastEl.className = 'vv-toast vv-toast--show ' + (kind ? 'vv-toast--' + kind : '');
    clearTimeout(showToast.timer);
    showToast.timer = setTimeout(() => {
      toastEl.className = 'vv-toast';
    }, 3500);
  }

  let currentVisual = null;
  let closeArc = null;

  /** Hueco de la planta sin habitación asignada en el plano. */
  function isUnassigned(code) {
    const id = deps.roomIdFor ? deps.roomIdFor(code) : null;
    return !id;
  }

  /** Visual de reserva para un hueco: todo desactivado, sin datos. */
  function unassignedVisual() {
    return { noDevices: true, unassigned: true, light: {}, ring: { kind: 'none' }, monigote: {} };
  }

  /** Posición del arco dentro del viewport (móvil incluido). */
  function arcPoint(event) {
    const margin = 12;
    const halfW = Math.min(210, window.innerWidth / 2 - margin);
    const halfH = Math.min(110, window.innerHeight / 2 - margin);
    const cx = event ? event.clientX : window.innerWidth / 2;
    const cy = event ? event.clientY : window.innerHeight / 2;
    return {
      x: Math.min(window.innerWidth - halfW, Math.max(halfW, cx)),
      y: Math.min(window.innerHeight - halfH, Math.max(halfH, cy)),
    };
  }

  /**
   * F149.2: un clic sobre una habitación (volumen, número o puerta) abre a la
   * vez la ficha lateral y el menú de acciones en el punto pulsado.
   */
  function openRoom(hit, event, visual) {
    const code = hit && hit.code;
    if (!code) return;
    const roomId = deps.roomIdFor ? deps.roomIdFor(code) : null;
    const v = visual || (deps.visualFor && deps.visualFor(code)) || (roomId ? null : unassignedVisual());
    openSheet(code, roomId);
    openMenu({ code }, event, v || unassignedVisual());
  }

  /** Resalta la ficha abierta (acción «Info» del menú). */
  function focusSheet() {
    if (sheet && typeof sheet.focus === 'function') sheet.focus();
  }

  /** Menú en arco alrededor del punto pulsado. */
  function openMenu(hit, event, visual) {
    currentVisual = visual;
    closeArc && closeArc();
    const unassigned = Boolean(visual.unassigned);
    const actions = commands.actionsFor({ noDevices: visual.noDevices, capabilities: {
      lock: visual.light || true, // placeholder; se ajusta abajo
    } }, { readOnly });

    // Capacidades reales: se pasan desde main con el último MapRoomView.
    const caps = (deps.capabilitiesFor ? deps.capabilitiesFor(hit.code) : null) || { lock: true, light: true };
    const list = commands.actionsFor({
      noDevices: visual.noDevices,
      unassigned: unassigned,
      capabilities: { lock: caps.lock !== false, light: caps.light !== false },
    }, { readOnly });

    const point = arcPoint(event);
    arc.style.left = point.x + 'px';
    arc.style.top = point.y + 'px';
    arc.innerHTML = list.map((a) => `
      <button class="vv-arc__item${a.enabled ? '' : ' vv-arc__item--off'}"
              data-action="${a.id}"
              ${a.enabled ? '' : 'disabled'}
              title="${a.reason || a.label}">
        <span class="vv-arc__icon">${a.icon}</span><span class="vv-arc__label">${a.label}</span>
      </button>`).join('');
    arc.classList.add('vv-arc--open');
    arc.setAttribute('aria-hidden', 'false');

    arc.querySelectorAll('[data-action]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const action = btn.dataset.action;
        closeArc && closeArc();
        run(action, hit, btn);
      });
      if (btn.dataset.action === 'unlock' && !btn.disabled) {
        attachHold(btn, hit);
      }
    });

    const onDocClick = (ev) => {
      if (!arc.contains(ev.target)) closeArc && closeArc();
    };
    closeArc = () => {
      arc.classList.remove('vv-arc--open');
      arc.setAttribute('aria-hidden', 'true');
      document.removeEventListener('pointerdown', onDocClick, true);
      closeArc = null;
    };
    setTimeout(() => document.addEventListener('pointerdown', onDocClick, true), 0);
  }

  /** Abrir requiere mantener pulsado 1,2 s (o el diálogo accesible equivalente). */
  function attachHold(btn, hit) {
    const hold = commands.createHold(commands.HOLD_MS);
    const ring = document.createElement('span');
    ring.className = 'vv-hold';
    btn.appendChild(ring);

    const start = (ev) => {
      ev.preventDefault();
      hold.start(Date.now());
      btn.classList.add('vv-arc__item--holding');
      const tick = () => {
        if (!hold.isHolding()) return;
        ring.style.setProperty('--p', String(hold.progress(Date.now())));
        requestAnimationFrame(tick);
      };
      tick();
    };
    const end = () => {
      btn.classList.remove('vv-arc__item--holding');
      ring.style.setProperty('--p', '0');
      if (hold.release(Date.now())) {
        doUnlock(hit);
      }
    };
    btn.addEventListener('pointerdown', start);
    btn.addEventListener('pointerup', end);
    btn.addEventListener('pointerleave', () => {
      hold.cancel();
      btn.classList.remove('vv-arc__item--holding');
      ring.style.setProperty('--p', '0');
    });
    btn.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter' || ev.key === ' ') {
        ev.preventDefault();
        if (window.confirm(`¿Abrir la cerradura de la sala ${hit.code}?`)) doUnlock(hit);
      }
    });
  }

  async function doUnlock(hit) {
    const room = deps.roomIdFor ? deps.roomIdFor(hit.code) : null;
    if (!room) {
      showToast('Sala sin identificador remoto', 'error');
      return;
    }
    try {
      showToast('Abriendo…');
      const res = await executor.unlock(room, hit.code);
      const ok = res && (res.ok !== false) && (res.replayed !== true || true);
      const prefix = res && res.demo ? 'Simulación: ' : '';
      showToast(ok ? prefix + 'apertura completada' : 'No se pudo abrir', ok ? 'ok' : 'error');
      onRoomAction('unlock', { code: hit.code, roomId: room, result: res });
    } catch (err) {
      showToast(traduirError(err), 'error');
    }
  }

  async function toggleLight(hit) {
    const room = deps.roomIdFor ? deps.roomIdFor(hit.code) : null;
    if (!room) return;
    const visual = (deps.visualFor && deps.visualFor(hit.code)) || currentVisual || {};
    const next = visual.light && visual.light.on ? 'OFF' : 'ON';
    const optimistic = commands.optimisticLight(visual, next);
    try {
      const res = await executor.light(room, next, hit.code);
      const prefix = res && res.demo ? 'Simulación: ' : '';
      showToast(prefix + 'luz ' + (next === 'ON' ? 'encendida' : 'apagada')
        + (res && res.demo ? '' : ' (pendiente de confirmación)'));
      if (res && res.demo && deps.onStatus) deps.onStatus(hit.code, res.status || null);
      if (!res || !res.demo) {
        // Revalidación 0 / 1,8 / 5 s con el estado real.
        [0, 1, 2].forEach((attempt) => {
          setTimeout(async () => {
            try {
              const status = await executor.status(room);
              if (deps.onStatus) deps.onStatus(hit.code, status);
              if (deps.onLightRecheck) deps.onLightRecheck(hit.code, status);
            } catch (e) { /* silencio: el SSE corregirá */ }
          }, commands.LIGHT_RECHECK_MS[attempt]);
        });
      }
      onRoomAction('light', { code: hit.code, roomId: room, state: next, optimistic, result: res });
    } catch (err) {
      showToast('No se pudo cambiar la luz: ' + traduirError(err), 'error');
      onRoomAction('light', { code: hit.code, roomId: room, state: optimistic.previous });
    }
  }

  async function openSheet(code, roomId) {
    // F149.4: si llega el número de hueco (`303`) se resuelve a la sala que lo
    // ocupa (`HOTEL1`); la ficha muestra ambas cosas.
    const resolved = deps.roomCodeFor ? deps.roomCodeFor(code) : code;
    const position = deps.positionFor ? deps.positionFor(resolved) : resolved;
    const positionLabel = position && position !== resolved ? position : null;
    // F149.2: un hueco sin habitación asignada abre la ficha vacía, sin API.
    if (!roomId) {
      sheet.renderUnassigned({
        code,
        floor: deps.floorFor ? deps.floorFor(code) : null,
        slot: deps.slotFor ? deps.slotFor(code) : null,
      });
      onRoomAction('sheet', { code, roomId: null, unassigned: true });
      return;
    }
    sheet.renderLoading();
    // La vista agregada del plano ya trae planta, tipo, cámaras, reserva,
    // ocupación y último acceso: se usa como base y se completa con el estado
    // de control de la sala.
    const rawView = deps.viewFor ? deps.viewFor(resolved) : null;
    const visual = deps.visualFor ? deps.visualFor(resolved) : null;
    const view = rawView
      ? Object.assign({}, rawView, {
        stateName: visual && visual.stateName ? visual.stateName : null,
        noDevices: Boolean(visual && visual.noDevices),
      })
      : null;
    try {
      const [status, events] = await Promise.all([
        executor.status(roomId),
        executor.events(roomId, 10).catch(() => ({ items: [] })),
      ]);
      const room = {
        code: resolved,
        position: positionLabel,
        roomId,
        room_id: roomId,
        floor: (view && view.floor) || null,
        room_type: status.room ? status.room.room_type : null,
        pack_name: status.room ? status.room.pack_name : null,
      };
      sheet.render(room, Object.assign({}, status, {
        room_status: status.room ? status.room.status : undefined,
      }), events, view);
      onRoomAction('sheet', { code: resolved, position: positionLabel, roomId });
    } catch (err) {
      sheet.render({ code: resolved, position: positionLabel, roomId, floor: view ? view.floor : null }, { capabilities: {} }, { items: [] }, view);
      showToast('No se pudo cargar la ficha: ' + traduirError(err), 'error');
    }
  }

  async function openOccupations(roomId, code) {
    modal.show('Ocupaciones · ' + (code || ''), '<div class="vv-skeleton"></div>');
    try {
      const data = await executor.occupations(roomId, { limit: 20 });
      const items = (data.items || []);
      if (items.length === 0) {
        modal.show('Ocupaciones · ' + (code || ''), '<p class="vv-muted">Sin ocupaciones registradas.</p>');
        return;
      }
      const rows = items.map((o, i) => `
        <li class="vv-occ">
          <button class="vv-occ__head" data-occ="${o.id}" aria-expanded="false">
            <span>${escAttr(o.status || '—')}</span>
            <span class="vv-muted">${fmt(o.opened_at)} → ${o.closed_at ? fmt(o.closed_at) : 'abierta'}</span>
          </button>
          <div class="vv-occ__body" id="vv-occ-${i}" hidden></div>
        </li>`).join('');
      modal.show('Ocupaciones · ' + escAttr(code || ''), `<ul class="vv-occ-list">${rows}</ul>`);
      modal.el.querySelectorAll('[data-occ]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = btn.dataset.occ;
          const body = btn.parentElement.querySelector('.vv-occ__body');
          if (!body.hidden) {
            body.hidden = true;
            btn.setAttribute('aria-expanded', 'false');
            return;
          }
          body.hidden = false;
          btn.setAttribute('aria-expanded', 'true');
          body.innerHTML = '<div class="vv-skeleton"></div>';
          try {
            const occ = await executor.occupation(id);
            const evts = (occ.occupation && occ.occupation.events) || occ.events || [];
            const parts = (occ.occupation && occ.occupation.participants) || occ.participants || [];
            body.innerHTML = `
              <p class="vv-muted">Participantes: ${parts.length}</p>
              <ul class="vv-events">${evts.map((e) => `<li><span class="vv-ev__time">${fmt(e.occurred_at)}</span> <span class="vv-ev__text">${escAttr(e.type || '')}</span></li>`).join('')}</ul>`;
          } catch (e) {
            body.innerHTML = '<p class="vv-muted">No se pudo cargar la cronología.</p>';
          }
        });
      });
    } catch (err) {
      modal.show('Ocupaciones · ' + escAttr(code || ''), '<p class="vv-muted">No se pudieron cargar las ocupaciones.</p>');
    }
  }

  function openCamera(cameraOrId, label) {
    cameraPopup.show(cameraOrId, label);
    const cameraId = cameraOrId && typeof cameraOrId === 'object' ? cameraOrId.cameraId : cameraOrId;
    onRoomAction('camera', { cameraId, camera: typeof cameraOrId === 'object' ? cameraOrId : null });
  }

  function run(action, hit, btn) {
    switch (action) {
      case 'unlock':
        if (!btn.disabled) showToast('Mantén pulsado 1,2 s para abrir');
        break;
      case 'light':
        toggleLight(hit);
        break;
      case 'info':
        // La ficha ya está abierta al pulsar la sala (F149.2): solo se resalta.
        if (sheet && typeof sheet.isOpen === 'function' && sheet.isOpen()) focusSheet();
        else openSheet(hit.code, deps.roomIdFor ? deps.roomIdFor(hit.code) : null);
        break;
      case 'occupations':
        if (isUnassigned(hit.code)) {
          showToast('Hueco sin habitación asignada', 'warn');
          break;
        }
        openOccupations(deps.roomIdFor ? deps.roomIdFor(hit.code) : null, hit.code);
        break;
      default:
        break;
    }
  }

  function traduirError(err) {
    const map = {
      csrf_required: 'sesión sin token CSRF (recarga la página)',
      auth_insufficient_scope: 'sin permisos para esta acción',
      idempotency_conflict: 'la petición ya se estaba procesando',
      lock_unreachable: 'la cerradura no responde',
      no_pack: 'la sala no tiene dispositivos',
      room_has_no_pack: 'la sala no tiene dispositivos',
    };
    return map[err && err.code] || (err && err.message) || 'error desconocido';
  }

  function escAttr(value) {
    return String(value === null || value === undefined ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function fmt(value) {
    if (!value) return '—';
    const d = new Date(String(value).replace(' ', 'T') + (String(value).endsWith('Z') ? '' : 'Z'));
    return isFinite(d.getTime()) ? d.toLocaleString('es-ES', { hour12: false }) : String(value);
  }

  // Acciones del panel lateral.
  sheet.el.addEventListener('click', (ev) => {
    const act = ev.target.closest('[data-act]');
    if (!act) return;
    const room = sheet.room();
    if (!room) return;
    if (act.dataset.act === 'unlock') openMenu({ code: room.code }, null, currentVisual || { noDevices: false });
    if (act.dataset.act === 'light') toggleLight({ code: room.code });
    if (act.dataset.act === 'occupations') openOccupations(room.room_id || room.roomId, room.code);
  });

  return {
    openMenu,
    openRoom,
    openSheet,
    openOccupations,
    openCamera,
    toggleLight,
    doUnlock,
    showToast,
    focusSheet,
    setVisual: (v) => { currentVisual = v; },
    closeMenu: () => closeArc && closeArc(),
    toastEl,
  };
}

/**
 * interaction.js — acciones del plano (F149 / RF-578, RF-579, RF-587).
 *
 * Une el menú en arco, la confirmación por pulsación, la ficha lateral, el
 * historial de ocupaciones y el directo de cámara. Toda la lógica comprobable
 * (máquina de «mantener pulsado», filtrado de acciones, luz optimista) vive en
 * `commands.js`; aquí solo está la parte de DOM.
 */
/**
 * F149.11 — lógica pura del listado de ocupaciones. Se carga como UMD antes
 * que este módulo (`/assets/viavalentia/js/model/occupation-list.js`).
 */
const OL = typeof window !== 'undefined' ? window.VVOccupationList : null;
/**
 * F200 — agrupación de eventos consecutivos idénticos. Se carga como UMD antes
 * que este módulo (`/assets/occupation-events.js`).
 */
const OE = typeof window !== 'undefined' ? window.VVOccupationEvents : null;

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

  /**
   * F149.11 — listado de ocupaciones de la habitación.
   *
   * El servidor, sin `from`/`to`, solo devuelve las ocupaciones abiertas y las
   * abiertas **hoy**; por eso el emergente salía vacío casi siempre. Aquí se
   * envía siempre un periodo explícito (30 días por defecto), se ofrecen
   * filtros, paginación por cursor y, en el detalle, la cronología con sus
   * clips reproducibles dentro del propio emergente.
   */
  function openOccupations(roomId, code) {
    const label = code === null || code === undefined ? '' : String(code);
    const roomKey = roomId === null || roomId === undefined ? '' : String(roomId);
    const modalTitle = (state) => 'Ocupaciones · ' + (state.code || 'habitación');

    if (!OL) {
      modal.show('Ocupaciones · ' + escAttr(label), '<p class="vv-muted">No se pudo cargar el listado: falta el módulo de filtros.</p>');
      return;
    }
    if (!roomKey || roomKey === '0' || roomKey === 'null' || roomKey === 'undefined') {
      modal.show('Ocupaciones · ' + escAttr(label), '<p class="vv-muted">Este hueco no tiene una habitación asignada, así que no hay ocupaciones que mostrar.</p>');
      return;
    }

    const state = {
      roomId: roomKey,
      code: label,
      filters: { range: OL.DEFAULT_RANGE, status: '', origin: '', withVideo: false },
      items: [],
      nextCursor: null,
      loading: false,
      error: null,
      seq: 0,
      expanded: Object.create(null),
      details: Object.create(null),
    };

    modal.show(modalTitle(state), occupationsShell(state));
    const panel = modal.el;
    const results = panel.querySelector('#vv-occ-results');
    const summary = panel.querySelector('#vv-occ-summary');
    const moreBtn = panel.querySelector('#vv-occ-more');
    if (!results || !summary) return;

    // Cambio de periodo: recarga desde cero y conserva el foco.
    const rangeSel = panel.querySelector('#vv-occ-range');
    if (rangeSel) {
      rangeSel.addEventListener('change', () => {
        state.filters.range = rangeSel.value;
        load(false);
      });
    }
    const statusSel = panel.querySelector('#vv-occ-status');
    if (statusSel) {
      statusSel.addEventListener('change', () => {
        state.filters.status = statusSel.value;
        load(false);
      });
    }
    const originSel = panel.querySelector('#vv-occ-origin');
    if (originSel) {
      originSel.addEventListener('change', () => {
        state.filters.origin = originSel.value;
        load(false);
      });
    }
    const videoChk = panel.querySelector('#vv-occ-video');
    if (videoChk) {
      videoChk.addEventListener('change', () => {
        state.filters.withVideo = videoChk.checked;
        load(false);
      });
    }
    if (moreBtn) moreBtn.addEventListener('click', () => load(true));

    // Delegación: expandir filas, reintentar y ampliar el periodo.
    results.addEventListener('click', (ev) => {
      const retry = ev.target.closest('[data-retry]');
      if (retry) { load(false); return; }
      const widen = ev.target.closest('[data-widen]');
      if (widen) {
        state.filters = { range: 'all', status: '', origin: '', withVideo: false };
        syncFilters();
        load(false);
        return;
      }
      const head = ev.target.closest('[data-occ]');
      if (!head) return;
      toggleDetail(head.dataset.occ);
    });

    function syncFilters() {
      if (rangeSel) rangeSel.value = state.filters.range;
      if (statusSel) statusSel.value = state.filters.status;
      if (originSel) originSel.value = state.filters.origin;
      if (videoChk) videoChk.checked = !!state.filters.withVideo;
    }

    function paintStatus() {
      if (state.loading && state.items.length === 0) {
        summary.textContent = 'Cargando ocupaciones…';
      } else if (state.error) {
        summary.textContent = '';
      } else if (state.items.length === 0) {
        summary.textContent = 'Sin resultados';
      } else {
        summary.textContent = OL.labelOfRange(state.filters.range) + ' · ' +
          OL.countLabel(state.items.length) + (state.nextCursor ? '+' : '');
      }
      if (moreBtn) moreBtn.hidden = !state.nextCursor || !!state.error;
    }

    function emptyHtml() {
      const widened = OL.canWiden(state.filters);
      return `<li class="vv-occ-empty"><p class="vv-muted">${escAttr(OL.emptyMessage(state.filters))}</p>` +
        (widened ? '<button class="vv-btn" data-widen>Buscar en todo el historial</button>' : '') +
        '</li>';
    }

    function errorHtml() {
      return `<li class="vv-occ-error"><p class="vv-muted">No se pudieron cargar las ocupaciones: ${escAttr(traduirError(state.error))}.</p>` +
        '<button class="vv-btn" data-retry>Reintentar</button></li>';
    }

    async function load(append) {
      const seq = ++state.seq;
      const cursor = append ? state.nextCursor : null;
      state.loading = true;
      state.error = null;
      if (!append) {
        state.items = [];
        state.nextCursor = null;
        state.expanded = Object.create(null);
        state.details = Object.create(null);
        results.innerHTML = '<li class="vv-occ-loading"><div class="vv-skeleton"></div></li>';
        paintStatus();
      } else if (moreBtn) {
        moreBtn.disabled = true;
        moreBtn.textContent = 'Cargando…';
      }

      let data = null;
      let failure = null;
      try {
        data = await executor.occupations(state.roomId, OL.buildQuery(state.filters, cursor));
      } catch (err) {
        failure = err || new Error('error');
      }
      // Una respuesta lenta de un filtro anterior no pisa a la última.
      if (seq !== state.seq) return;
      if (moreBtn) {
        moreBtn.disabled = false;
        moreBtn.textContent = 'Cargar más';
      }
      state.loading = false;

      if (failure) {
        state.error = failure;
        if (!append) {
          state.items = [];
          state.nextCursor = null;
          results.innerHTML = errorHtml();
        } else {
          // Al paginar, conserva lo ya visible y avisa.
          showToast('No se pudo cargar más: ' + traduirError(failure), 'error');
        }
        paintStatus();
        return;
      }

      const incoming = (data && data.items) || [];
      state.nextCursor = (data && data.next_cursor) || null;
      if (append) {
        state.items = state.items.concat(incoming);
        if (results.querySelector('.vv-occ-loading, .vv-occ-empty, .vv-occ-error')) results.innerHTML = '';
        results.insertAdjacentHTML('beforeend', incoming.map(rowHtml).join(''));
      } else {
        state.items = incoming;
        results.innerHTML = incoming.length === 0 ? emptyHtml() : incoming.map(rowHtml).join('');
      }
      paintStatus();
    }

    function rowHtml(item) {
      const row = OL.rowView(item);
      const bodyId = 'vv-occ-body-' + safeId(row.id);
      return `<li class="vv-occ vv-occ--s-${escAttr(row.statusKind)}">` +
        `<button class="vv-occ__head" type="button" data-occ="${escAttr(row.id)}" aria-expanded="false" aria-controls="${bodyId}">` +
        `<span class="vv-occ__dot" aria-hidden="true"></span>` +
        `<span class="vv-occ__status">${escAttr(row.statusLabel)}</span>` +
        `<span class="vv-occ__when">${escAttr(row.when)}</span>` +
        `<span class="vv-occ__meta">${escAttr(row.originLabel)} · ${escAttr(row.duration)}` +
        (row.participants > 1 ? ` · ${row.participants} personas` : '') + '</span>' +
        (row.hasVideo ? '<span class="vv-occ__video" title="Con vídeo" aria-label="Con vídeo">🎥</span>' : '') +
        '</button>' +
        `<div class="vv-occ__body" id="${bodyId}" hidden></div>` +
        '</li>';
    }

    function toggleDetail(id) {
      const body = panel.querySelector('#vv-occ-body-' + safeId(id));
      if (!body) return;
      const head = body.parentElement.querySelector('[data-occ]');
      if (!body.hidden) {
        body.hidden = true;
        if (head) head.setAttribute('aria-expanded', 'false');
        state.expanded[id] = false;
        return;
      }
      body.hidden = false;
      if (head) head.setAttribute('aria-expanded', 'true');
      state.expanded[id] = true;
      const cached = state.details[id];
      if (cached && cached.data) {
        body.innerHTML = detailHtml(id, cached.data);
        return;
      }
      if (cached && cached.loading) return;
      state.details[id] = { loading: true };
      body.innerHTML = '<div class="vv-skeleton"></div>';
      executor.occupation(id).then((payload) => {
        state.details[id] = { data: payload };
        body.innerHTML = detailHtml(id, payload);
      }).catch(() => {
        state.details[id] = { error: true };
        body.innerHTML = '<p class="vv-muted">No se pudo cargar la cronología. Vuelve a pulsar para reintentar.</p>';
      });
    }

    load(false);
  }

  function safeId(value) {
    return String(value === null || value === undefined ? '' : value).replace(/[^A-Za-z0-9_-]/g, '_');
  }

  function occupationsShell(state) {
    const rangeOptions = OL.RANGES.map((r) =>
      `<option value="${escAttr(r.id)}"${r.id === state.filters.range ? ' selected' : ''}>${escAttr(r.label)}</option>`).join('');
    const statusOptions = OL.STATUS_FILTERS.map((s) =>
      `<option value="${escAttr(s.id)}"${s.id === state.filters.status ? ' selected' : ''}>${escAttr(s.label)}</option>`).join('');
    const originOptions = OL.ORIGIN_FILTERS.map((o) =>
      `<option value="${escAttr(o.id)}"${o.id === state.filters.origin ? ' selected' : ''}>${escAttr(o.label)}</option>`).join('');
    return `
      <div class="vv-occ-filters" role="group" aria-label="Filtros del historial">
        <label class="vv-occ-field"><span>Periodo</span>
          <select id="vv-occ-range">${rangeOptions}</select></label>
        <label class="vv-occ-field"><span>Estado</span>
          <select id="vv-occ-status">${statusOptions}</select></label>
        <label class="vv-occ-field"><span>Origen</span>
          <select id="vv-occ-origin">${originOptions}</select></label>
        <label class="vv-occ-check"><input type="checkbox" id="vv-occ-video"> Solo con vídeo</label>
      </div>
      <p class="vv-occ-summary" id="vv-occ-summary" role="status" aria-live="polite">Cargando ocupaciones…</p>
      <ul class="vv-occ-list" id="vv-occ-results"></ul>
      <button class="vv-btn vv-occ-more" id="vv-occ-more" type="button" hidden>Cargar más</button>`;
  }

  function participantLabel(p) {
    const part = p || {};
    return part.display_label || part.participant_type || part.participant_key || 'Sin identificar';
  }

  /** « · entrada» / « · salida» cuando el evento lo declara. */
  function directionSuffix(event) {
    const label = OL.directionLabel(event && event.direction);
    return label ? ' · ' + escAttr(label) : '';
  }

  function clipsHtml(event) {
    const clips = (event && Array.isArray(event.clips)) ? event.clips : [];
    const playable = clips.filter((c) => c && c.video_url);
    if (playable.length === 0) {
      if (clips.length > 0) return '<span class="vv-clip-pending">Clip en preparación</span>';
      return '';
    }
    return '<div class="vv-clips">' + playable.map((c) => {
      const label = c.camera_label ? escAttr(c.camera_label) : 'cámara';
      return `<figure class="vv-clip"><video controls preload="metadata" playsinline` +
        ` src="${escAttr(c.video_url)}"${c.poster_url ? ` poster="${escAttr(c.poster_url)}"` : ''}` +
        ` aria-label="Vídeo de ${label}"></video>` +
        `<figcaption>${label}${c.duration_s ? ' · ' + escAttr(c.duration_s) + ' s' : ''}</figcaption></figure>`;
    }).join('') + '</div>';
  }

  /**
   * F200 — filas de la cronología. Los eventos consecutivos idénticos (tipo,
   * sentido y confianza) sin vídeo se muestran una sola vez con su rango y el
   * número de repeticiones. Sin el módulo compartido, cada evento va en su fila.
   */
  function groupEvents(list) {
    if (OE && typeof OE.group === 'function') return OE.group(list);
    return list.map((e) => ({
      event: e,
      events: [e],
      count: 1,
      firstAt: e && e.occurred_at,
      lastAt: e && e.occurred_at,
      grouped: false
    }));
  }

  /** Etiqueta del evento. Los eventos de cámara antiguos pueden traer `trigger`. */
  function labelOf(event, legacy) {
    return legacy
      ? OL.eventLabel(event && (event.event_type || event.trigger || event.type))
      : OL.eventLabel(event);
  }

  function eventRowHtml(row, legacy) {
    if (row.grouped) {
      const range = escAttr(OL.formatDateTime(row.firstAt)) + ' → ' + escAttr(OL.formatDateTime(row.lastAt));
      return '<li class="vv-ev vv-ev--group">' +
        `<span class="vv-ev__time">${range}</span>` +
        `<span class="vv-ev__text">${escAttr(labelOf(row.event, legacy))}${directionSuffix(row.event)} · ${row.count} veces</span>` +
        '</li>';
    }
    const e = row.event;
    return '<li class="vv-ev">' +
      `<span class="vv-ev__time">${escAttr(OL.formatDateTime(e && e.occurred_at))}</span>` +
      `<span class="vv-ev__text">${escAttr(labelOf(e, legacy))}${directionSuffix(e)}</span>` +
      clipsHtml(e) + '</li>';
  }

  function detailHtml(id, payload) {
    const occ = (payload && payload.occupation) || payload || {};
    const events = Array.isArray(occ.events) ? occ.events : [];
    const legacy = Array.isArray(occ.legacy_events) ? occ.legacy_events : [];
    const parts = Array.isArray(occ.participants) ? occ.participants : [];
    const participants = parts.length > 0
      ? parts.map((p) => escAttr(participantLabel(p))).join(' · ')
      : 'Sin participantes identificados';
    const eventsHtml = events.length > 0
      ? '<ul class="vv-events">' + groupEvents(events).map((row) => eventRowHtml(row, false)).join('') + '</ul>'
      : '<p class="vv-muted">Sin eventos agrupados en esta ocupación.</p>';
    const legacyHtml = legacy.length > 0
      ? '<p class="vv-muted vv-occ-legacy-title">Eventos anteriores al agrupado</p><ul class="vv-events">' +
        groupEvents(legacy).map((row) => eventRowHtml(row, true)).join('') + '</ul>'
      : '';
    return `<div class="vv-occ-detail" data-occ-id="${escAttr(id)}">` +
      `<p class="vv-muted">${participants}</p>` +
      `<p class="vv-muted vv-occ-detail__meta">${escAttr(OL.durationLabel(occ.duration_seconds))} · ${escAttr(OL.originLabel(occ.origin))}</p>` +
      eventsHtml + legacyHtml + '</div>';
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

/**
 * editor.js — editor de posiciones del plano (F149 / RF-574, RF-581).
 *
 * Modo «papel de calco»: lista de posiciones de la planta con su ocupante
 * actual, bandeja con salas y cámaras sin colocar, borrador con deshacer y
 * rehacer, y publicación con revisión optimista (409) y validación (422).
 *
 * La interacción es HTML (drag&drop + clic), accesible con teclado.
 */
export function createEditor(deps) {
  const root = deps.root;
  const api = deps.api;
  const drafts = deps.drafts;
  const layoutCode = deps.layoutCode || 'viavalentia';
  const currentFloor = deps.currentFloor || (() => 2);
  const onPublished = deps.onPublished || (() => {});
  const toast = deps.toast || (() => {});

  const el = document.createElement('section');
  el.className = 'vv-editor';
  el.setAttribute('aria-hidden', 'true');
  el.setAttribute('role', 'dialog');
  el.setAttribute('aria-label', 'Editor de posiciones del plano');
  root.appendChild(el);

  let layout = null;
  let inventory = null;
  let model = null;
  let floor = currentFloor();
  let pendingPick = null;

  function esc(v) {
    return String(v === null || v === undefined ? '' : v)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function slotKind(slotKey) {
    return slotKey.startsWith('C') ? 'CAMERA' : 'ROOM';
  }

  function slotsFor(floorNumber) {
    const tpl = layout.template;
    const rooms = tpl.room_slots.map((s) => ({ key: s.key, kind: 'ROOM' }));
    const cams = tpl.camera_slots.map((s) => ({ key: s.key, kind: 'CAMERA' }));
    return rooms.concat(cams);
  }

  function assignmentAt(floorNumber, slotKey) {
    const assigned = (layout.assignments || []).filter((a) => Number(a.floor) === Number(floorNumber) && a.slot_key === slotKey)[0] || null;
    const draft = model.current(floorNumber, slotKey);
    if (draft) return draft;
    return assigned;
  }

  function labelOf(entry) {
    if (!entry) return '<span class="vv-muted">hueco</span>';
    if (entry.kind === 'ROOM') return entry.room_code ? esc(entry.room_code) : ('sala #' + entry.room_id);
    return entry.camera_code ? esc(entry.camera_code) : ('cámara #' + (entry.camera_id || entry.hotel_camera_id));
  }

  function render() {
    const slots = slotsFor(floor);
    const assignedRefs = new Set();
    slots.forEach((s) => {
      const a = assignmentAt(floor, s.key);
      if (a) {
        if (a.kind === 'ROOM' && a.room_id) assignedRefs.add('R' + a.room_id);
        if (a.kind === 'CAMERA' && (a.camera_id || a.hotel_camera_id)) assignedRefs.add('C' + (a.camera_id || a.hotel_camera_id));
      }
    });
    // Añadir referencias usadas en otras plantas para no ofrecerlas.
    (layout.assignments || []).forEach((a) => {
      if (Number(a.floor) !== Number(floor)) {
        if (a.kind === 'ROOM' && a.room_id) assignedRefs.add('R' + a.room_id);
        if (a.kind === 'CAMERA' && (a.camera_id || a.hotel_camera_id)) assignedRefs.add('C' + (a.camera_id || a.hotel_camera_id));
      }
    });

    const freeRooms = (inventory.rooms || []).filter((r) => !assignedRefs.has('R' + r.room_id));
    const freeCameras = (inventory.cameras || []).filter((c) => !assignedRefs.has('C' + c.camera_id));

    el.innerHTML = `
      <header class="vv-editor__head">
        <h2>Editar plano · planta ${floor}</h2>
        <div class="vv-editor__tools">
          <button class="vv-btn" data-undo ${model.canUndo() ? '' : 'disabled'}>↶ Deshacer</button>
          <button class="vv-btn" data-redo ${model.canRedo() ? '' : 'disabled'}>↷ Rehacer</button>
          <button class="vv-btn vv-btn--primary" data-publish ${model.count() ? '' : 'disabled'}>
            Publicar${model.count() ? ' (' + model.count() + ')' : ''}
          </button>
          <button class="vv-btn vv-btn--ghost" data-close>Cerrar</button>
        </div>
      </header>
      <div class="vv-editor__grid">
        <div class="vv-editor__slots">
          <h3>Posiciones</h3>
          <ul>
            ${slots.map((s) => {
              const a = assignmentAt(floor, s.key);
              const changed = Boolean(model.current(floor, s.key));
              return `<li class="vv-slot ${changed ? 'is-changed' : ''}" data-slot="${s.key}" data-kind="${s.kind}">
                <span class="vv-slot__key">${s.key}</span>
                <span class="vv-slot__who">${labelOf(a)}</span>
                <span class="vv-slot__acts">
                  <button class="vv-btn vv-btn--ghost" data-pick="${s.key}" aria-label="Asignar ${s.key}">Asignar</button>
                  <button class="vv-btn vv-btn--ghost" data-free="${s.key}" aria-label="Liberar ${s.key}" ${a ? '' : 'disabled'}>Liberar</button>
                </span>
              </li>`;
            }).join('')}
          </ul>
        </div>
        <div class="vv-editor__tray">
          <h3>Bandeja</h3>
          <p class="vv-muted">Salas y cámaras sin colocar. Arrástralas a una posición o usa «Asignar».</p>
          <h4>Salas (${freeRooms.length})</h4>
          <ul class="vv-tray-list">
            ${freeRooms.map((r) => `<li draggable="true" data-room="${r.room_id}" data-code="${esc(r.code)}">
              <span>${esc(r.code)}</span><span class="vv-muted">planta ${r.floor}</span></li>`).join('') || '<li class="vv-muted">sin salas libres</li>'}
          </ul>
          <h4>Cámaras (${freeCameras.length})</h4>
          <ul class="vv-tray-list">
            ${freeCameras.map((c) => `<li draggable="true" data-camera="${c.camera_id}" data-code="${esc(c.code)}">
              <span>${esc(c.code)}</span></li>`).join('') || '<li class="vv-muted">sin cámaras libres</li>'}
          </ul>
          <p class="vv-editor__revision vv-muted">Revisión ${layout.layout.revision}</p>
        </div>
      </div>`;

    // Drag & drop desde la bandeja a las posiciones (y fallback con clic).
    el.querySelectorAll('.vv-tray-list li[draggable]').forEach((item) => {
      item.addEventListener('dragstart', (ev) => {
        ev.dataTransfer.setData('text/plain', JSON.stringify({
          roomId: item.dataset.room ? Number(item.dataset.room) : null,
          cameraId: item.dataset.camera ? Number(item.dataset.camera) : null,
        }));
      });
      item.addEventListener('click', () => {
        if (!pendingPick) return;
        applyPick(pendingPick, {
          roomId: item.dataset.room ? Number(item.dataset.room) : null,
          cameraId: item.dataset.camera ? Number(item.dataset.camera) : null,
        });
      });
    });
    el.querySelectorAll('.vv-slot').forEach((li) => {
      const slot = li.dataset.slot;
      li.addEventListener('dragover', (ev) => {
        ev.preventDefault();
        li.classList.add('is-over');
      });
      li.addEventListener('dragleave', () => li.classList.remove('is-over'));
      li.addEventListener('drop', (ev) => {
        ev.preventDefault();
        li.classList.remove('is-over');
        try {
          const data = JSON.parse(ev.dataTransfer.getData('text/plain'));
          applyPick(slot, data);
        } catch (e) { /* ignora */ }
      });
    });

    el.querySelectorAll('[data-pick]').forEach((btn) => {
      btn.addEventListener('click', () => {
        pendingPick = btn.dataset.pick;
        el.querySelectorAll('.vv-slot').forEach((x) => x.classList.toggle('is-target', x.dataset.slot === pendingPick));
        toast(`Elige una sala o cámara para ${pendingPick}`);
      });
    });
    el.querySelectorAll('[data-free]').forEach((btn) => {
      btn.addEventListener('click', () => freeSlot(btn.dataset.free));
    });
    el.querySelector('[data-undo]').addEventListener('click', () => { model.undo(); render(); });
    el.querySelector('[data-redo]').addEventListener('click', () => { model.redo(); render(); });
    el.querySelector('[data-publish]').addEventListener('click', publish);
    el.querySelector('[data-close]').addEventListener('click', close);
  }

  function applyPick(slotKey, data) {
    const kind = slotKind(slotKey);
    if (kind === 'ROOM' && !data.roomId) {
      toast('Esa posición admite una sala, no una cámara');
      return;
    }
    if (kind === 'CAMERA' && !data.cameraId) {
      toast('Esa posición admite una cámara, no una sala');
      return;
    }
    const ok = model.assign({
      floor,
      slot_key: slotKey,
      kind,
      room_id: data.roomId || null,
      camera_id: data.cameraId || null,
    });
    if (!ok) {
      toast('No se puede asignar ese elemento aquí');
      return;
    }
    pendingPick = null;
    render();
  }

  function freeSlot(slotKey) {
    const a = assignmentAt(floor, slotKey);
    if (!a) return;
    model.assign({
      floor,
      slot_key: slotKey,
      kind: slotKind(slotKey),
      room_id: null,
      camera_id: null,
    });
    render();
  }

  async function publish() {
    const changes = model.list();
    if (!changes.length) return;
    const body = changes.map((c) => ({
      floor: c.floor,
      slot_key: c.slot_key,
      kind: c.kind,
      room_id: c.kind === 'ROOM' ? c.room_id : null,
      camera_id: c.kind === 'CAMERA' ? c.camera_id : null,
    }));
    try {
      const res = await api.put(`/api/v1/map/layouts/${layoutCode}/assignments`, {
        revision: layout.layout.revision,
        changes: body,
      });
      toast('Plano publicado (revisión ' + res.revision + ')', 'ok');
      model.reset();
      await reload();
      onPublished(res);
      promptSyncLinks();
    } catch (err) {
      if (err.status === 409) {
        await reload();
        model.rebase(layout.assignments, layout.layout.revision);
        toast('Otra persona cambió el plano: se ha recargado y tu borrador se conserva', 'error');
        render();
        return;
      }
      if (err.status === 422) {
        toast('Cambio rechazado: ' + (err.body && err.body.error ? err.body.error.message : err.message), 'error');
        return;
      }
      toast('No se pudo publicar: ' + err.message, 'error');
    }
  }

  async function promptSyncLinks() {
    if (!layout) return;
    try {
      const dry = await api.post(`/api/v1/map/layouts/${layoutCode}/camera-links/sync`, { apply: false });
      if (!dry.to_create || dry.to_create.length === 0) return;
      if (window.confirm(`Hay ${dry.to_create.length} vínculos de grabación que faltan. ¿Crearlos?`)) {
        const res = await api.post(`/api/v1/map/layouts/${layoutCode}/camera-links/sync`, { apply: true });
        toast(`Vínculos creados: ${res.created}`, 'ok');
      }
    } catch (e) { /* el sync es opcional */ }
  }

  async function reload() {
    layout = await api.get(`/api/v1/map/layouts/${layoutCode}`);
    inventory = await api.get(`/api/v1/map/layouts/${layoutCode}/inventory`);
    if (!model) {
      model = drafts.create(layout.assignments || []);
    }
  }

  async function open() {
    el.classList.add('vv-editor--open');
    el.setAttribute('aria-hidden', 'false');
    el.innerHTML = '<div class="vv-editor__loading">Cargando inventario…</div>';
    floor = currentFloor();
    model = null;
    await reload();
    if (!model) model = drafts.create(layout.assignments || []);
    render();
  }

  function close() {
    el.classList.remove('vv-editor--open');
    el.setAttribute('aria-hidden', 'true');
    el.innerHTML = '';
  }

  function setFloor(n) {
    floor = Number(n);
    if (el.classList.contains('vv-editor--open')) render();
  }

  return {
    el,
    open,
    close,
    setFloor,
    publish,
    model: () => model,
    isOpen: () => el.classList.contains('vv-editor--open'),
    reload,
  };
}

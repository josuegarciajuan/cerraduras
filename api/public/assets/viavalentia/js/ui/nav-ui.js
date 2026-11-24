/**
 * nav-ui.js — contenido del panel «Explorar habitaciones» (F149 / RF-580 ·
 * F149.1 / RF-589).
 *
 * Búsqueda, filtros con contadores, listado de la planta activa y árbol
 * accesible. **No** cambia de planta: si la búsqueda apunta a otra planta, el
 * consumidor decide (y lo hace viajando con el ascensor/transición).
 * Ya no hay botones de planta ni minimapa: el ascensor es el único selector
 * manual.
 */
export function createNavUi(deps) {
  const root = deps.root;
  const nav = deps.nav;
  const onSelect = deps.onSelect || (() => {});
  const onFilter = deps.onFilter || (() => {});
  const getVisuals = deps.getVisuals || (() => []);
  const getRooms = deps.getRooms || (() => []);
  // F149.4: el listado usa el número de hueco; el estado vive en la sala
  // asignada (`303` → `HOTEL1`).
  const roomCodeFor = deps.roomCodeFor || ((code) => code);
  const currentFloor = deps.currentFloor || (() => 2);

  root.innerHTML = `
    <label class="vv-search">
      <span class="sr-only">Buscar habitación</span>
      <input type="search" id="vv-search" placeholder="Número de habitación (Ctrl+K)" autocomplete="off" />
    </label>
    <div class="vv-filters" role="group" aria-label="Filtros">
      ${nav.filters().map((f) => `
        <button class="vv-chipbtn" type="button" data-filter="${f.id}" aria-pressed="false">
          <span>${f.label}</span><span class="vv-chipbtn__count" data-filter-count="${f.id}">0</span>
        </button>`).join('')}
    </div>
    <p class="vv-explore__section">Habitaciones · <span data-floor-label>P${currentFloor()}</span></p>
    <ul class="vv-roomlist" data-roomlist></ul>
    <div class="vv-a11y"></div>`;

  const search = root.querySelector('#vv-search');
  const list = root.querySelector('[data-roomlist]');
  const results = document.createElement('datalist');
  results.id = 'vv-rooms';
  root.appendChild(results);
  search.setAttribute('list', 'vv-rooms');

  const a11y = root.querySelector('.vv-a11y');
  const floorLabel = root.querySelector('[data-floor-label]');

  let filter = '';

  function visualFor(code) {
    const roomCode = roomCodeFor(code);
    return getVisuals().find((v) => v.code === roomCode || v.code === code) || null;
  }

  function dotClass(visual) {
    if (!visual) return 'vv-roomlist__dot--muted';
    if (visual.flags && visual.flags.anomaly) return 'vv-roomlist__dot--danger';
    if (visual.noDevices) return 'vv-roomlist__dot--muted';
    if (visual.flags && visual.flags.stale) return 'vv-roomlist__dot--warn';
    if (visual.flags && visual.flags.guestInside) return 'vv-roomlist__dot--ok';
    return 'vv-roomlist__dot--muted';
  }

  function renderCounts() {
    const counts = nav.filterCounts(getVisuals());
    root.querySelectorAll('[data-filter-count]').forEach((node) => {
      const key = node.dataset.filterCount;
      node.textContent = String(counts[key] === undefined ? 0 : counts[key]);
    });
  }

  function renderRoomsList() {
    const rooms = getRooms();
    // F149.5: el listado visible va en orden numérico (01 → 20). El recorrido
    // del perímetro (`keyboardOrder`) se reserva para las flechas del teclado.
    const order = nav.sortByNumber
      ? nav.sortByNumber(rooms.map((r) => r.code))
      : rooms.map((r) => r.code);
    const byCode = {};
    rooms.forEach((r) => { byCode[r.code] = r; });
    if (floorLabel) floorLabel.textContent = 'P' + currentFloor();
    const assigned = order.map((code) => roomCodeFor(code)).filter((code, i) => code && code !== order[i]);
    const options = order.concat(assigned.filter((code) => order.indexOf(code) === -1));
    results.innerHTML = options.map((code) => `<option value="${code}"></option>`).join('');

    list.innerHTML = order.map((code) => {
      const v = visualFor(code);
      const stateName = v ? (v.stateName || '') : '';
      const assignedCode = roomCodeFor(code);
      const extra = assignedCode && assignedCode !== code
        ? ` <span class="vv-roomlist__assigned">${assignedCode}</span>`
        : '';
      return `<li>
        <button class="vv-roomlist__item" type="button" data-room="${code}">
          <span class="vv-roomlist__dot ${dotClass(v)}" aria-hidden="true"></span>
          <span class="vv-roomlist__code">${code}${extra}</span>
          <span class="vv-roomlist__state">${stateName}</span>
        </button>
      </li>`;
    }).join('');

    a11y.innerHTML = `<ul class="sr-only" aria-label="Habitaciones de la planta ${currentFloor()}">${order.map((code) => {
      const v = visualFor(code);
      const text = v ? `${code}: ${v.stateName}${v.noDevices ? ', sin dispositivos' : ''}` : code;
      return `<li><button type="button" data-room="${code}">${text}</button></li>`;
    }).join('')}</ul>`;

    root.querySelectorAll('[data-room]').forEach((btn) => {
      btn.addEventListener('click', () => onSelect(btn.dataset.room));
    });
    // `byCode` se conserva para futuras ampliaciones (estado por sala).
    void byCode;
  }

  function setFilter(next) {
    filter = next || '';
    root.querySelectorAll('[data-filter]').forEach((b) => {
      const active = b.dataset.filter === filter;
      b.classList.toggle('is-active', active);
      b.setAttribute('aria-pressed', String(active));
    });
    onFilter(filter);
    renderCounts();
  }

  function focusSearch() {
    search.focus();
    search.select();
  }

  search.addEventListener('change', () => {
    const code = search.value.trim();
    if (code) onSelect(code);
  });
  search.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter') {
      ev.preventDefault();
      const code = search.value.trim();
      if (code) onSelect(code);
    }
    if (ev.key === 'Escape') search.blur();
  });
  root.querySelectorAll('[data-filter]').forEach((b) => {
    b.addEventListener('click', () => setFilter(b.dataset.filter));
  });

  renderRoomsList();
  renderCounts();
  setFilter('');

  return {
    el: root,
    focusSearch,
    setFilter,
    renderRoomsList,
    renderCounts,
    filter: () => filter,
    searchInput: () => search,
  };
}

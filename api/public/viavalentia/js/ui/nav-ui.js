/**
 * nav-ui.js — búsqueda, filtros, minimapa y alternativa accesible
 * (F149 / RF-580, RF-586).
 */
export function createNavUi(deps) {
  const root = deps.root;
  const nav = deps.nav;
  const onSelect = deps.onSelect || (() => {});
  const onFilter = deps.onFilter || (() => {});
  const onFloor = deps.onFloor || (() => {});
  const getVisuals = deps.getVisuals || (() => []);
  const getRooms = deps.getRooms || (() => []);
  const currentFloor = deps.currentFloor || (() => 2);

  const bar = document.createElement('div');
  bar.className = 'vv-toolbar';
  bar.innerHTML = `
    <label class="vv-search">
      <span class="sr-only">Buscar sala</span>
      <input type="search" id="vv-search" placeholder="Buscar sala (Ctrl+K)" autocomplete="off" />
    </label>
    <div class="vv-filters" role="group" aria-label="Filtros">
      ${nav.filters().map((f) => `<button class="vv-chipbtn" data-filter="${f.id}">${f.label}</button>`).join('')}
    </div>
    <div class="vv-floors" role="group" aria-label="Plantas">
      ${nav.FLOORS.map((f) => `<button class="vv-chipbtn" data-floor="${f}">P${f}</button>`).join('')}
    </div>`;
  root.appendChild(bar);

  const minimap = document.createElement('div');
  minimap.className = 'vv-minimap';
  minimap.setAttribute('aria-hidden', 'true');
  root.appendChild(minimap);

  // Árbol accesible: una entrada por sala, con su estado en texto.
  const a11y = document.createElement('div');
  a11y.className = 'vv-a11y';
  root.appendChild(a11y);

  const search = bar.querySelector('#vv-search');
  const results = document.createElement('datalist');
  results.id = 'vv-rooms';
  root.appendChild(results);
  search.setAttribute('list', 'vv-rooms');

  let filter = '';

  function renderRoomsList() {
    const rooms = getRooms();
    const order = nav.keyboardOrder(rooms);
    const byCode = {};
    rooms.forEach((r) => { byCode[r.code] = r; });
    results.innerHTML = order.map((code) => `<option value="${code}"></option>`).join('');
    a11y.innerHTML = `<ul class="sr-only" aria-label="Habitaciones del hotel">${order.map((code) => {
      const v = getVisuals().find((x) => x.code === code);
      const text = v ? `${code}: ${v.stateName}${v.noDevices ? ', sin dispositivos' : ''}` : code;
      return `<li><button tabindex="0" data-room="${code}">${text}</button></li>`;
    }).join('')}</ul>`;
    a11y.querySelectorAll('[data-room]').forEach((btn) => {
      btn.addEventListener('click', () => onSelect(btn.dataset.room));
    });
  }

  function renderMinimap() {
    const visuals = getVisuals();
    minimap.innerHTML = nav.FLOORS.map((f) => {
      const rooms = visuals.filter((v) => v.floor === f);
      const alerts = rooms.filter((v) => v.flags && (v.flags.anomaly || v.flags.stale)).length;
      const occupied = rooms.filter((v) => v.flags && v.flags.guestInside).length;
      return `<div class="vv-minimap__floor ${f === currentFloor() ? 'is-active' : ''}" data-mini-floor="${f}">
        <span class="vv-minimap__label">P${f}</span>
        <span class="vv-minimap__bars">
          <i style="--w:${Math.min(100, occupied * 12)}%" class="is-occ"></i>
          <i style="--w:${Math.min(100, alerts * 20)}%" class="is-alert"></i>
        </span>
      </div>`;
    }).join('');
    minimap.querySelectorAll('[data-mini-floor]').forEach((node) => {
      node.addEventListener('click', () => onFloor(Number(node.dataset.miniFloor)));
    });
  }

  function setFilter(next) {
    filter = next || '';
    bar.querySelectorAll('[data-filter]').forEach((b) => {
      b.classList.toggle('is-active', b.dataset.filter === filter);
      b.setAttribute('aria-pressed', String(b.dataset.filter === filter));
    });
    onFilter(filter);
    renderMinimap();
  }

  function setFloorActive(floor) {
    bar.querySelectorAll('[data-floor]').forEach((b) => {
      b.classList.toggle('is-active', Number(b.dataset.floor) === Number(floor));
    });
  }

  function selectByCode(code) {
    if (!code) return;
    onSelect(code);
  }

  search.addEventListener('change', () => selectByCode(search.value.trim()));
  search.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter') {
      ev.preventDefault();
      selectByCode(search.value.trim());
    }
    if (ev.key === 'Escape') {
      search.blur();
    }
  });
  bar.querySelectorAll('[data-filter]').forEach((b) => {
    b.addEventListener('click', () => setFilter(b.dataset.filter));
  });
  bar.querySelectorAll('[data-floor]').forEach((b) => {
    b.addEventListener('click', () => onFloor(Number(b.dataset.floor)));
  });

  function focusSearch() {
    search.focus();
    search.select();
  }

  renderRoomsList();
  renderMinimap();
  setFloorActive(currentFloor());
  setFilter('');

  return {
    el: bar,
    focusSearch,
    setFilter,
    setFloorActive,
    renderMinimap,
    renderRoomsList,
    filter: () => filter,
    searchInput: () => search,
  };
}

/**
 * main.js — arranque del plano 3D «Vía Valentia» (F149 · F149.1).
 *
 * Cambios de F149.1:
 *   - las tres plantas se construyen una vez con sus materiales reales y viven
 *     en `y=0` (el viaje vertical es solo una animación),
 *   - la cámara es estable (giro horizontal, zoom acotado, sin paneo),
 *   - el ascensor es el único selector manual de planta,
 *   - las cámaras muestran su canal y abren el `hotel_camera_id` correcto,
 *   - `?demo=320` superpone una habitación ocupada y operable sin escrituras.
 */
import * as THREE from 'three';
import { createMaterials } from './scene/materials.js';
import { buildFloor } from './scene/building.js';
import { buildFurniture } from './scene/furniture.js';
import { buildCameras } from './scene/camera-dome.js';
import { createViewport } from './scene/renderer.js';
import { createRig } from './scene/rig.js';
import { createRoomLantern } from './scene/room-lantern.js';
import { createMonigote } from './scene/monigote.js';
import { createDoorController } from './scene/door.js';
import { createHourglass } from './scene/hourglass.js';
import { createQrToken } from './scene/qr-token.js';
import { createHealthBadge } from './scene/health-badge.js';
import { createRoomToasts } from './scene/room-toast.js';
import { createRoomCard } from './scene/room-card.js';
import { createLiveClient } from './net/live.js';
import { createApi } from './net/api.js';
import { createPicking } from './scene/picking.js';
import { createSheet, createModal } from './ui/sheet.js';
import { createCameraPopup } from './ui/camera-popup.js';
import { createInteraction } from './ui/interaction.js';
import { createElevator } from './ui/elevator.js';
import { createNavUi } from './ui/nav-ui.js';
import { createExplorePanel } from './ui/explore-panel.js';
import { createDemoActions } from './ui/demo-actions.js';
import { createNav } from './net/nav-bridge.js';
import { createEditor } from './editor/editor.js';
import { createReplayEngine } from './replay/replay-engine.js';
import { createReplayPanel } from './ui/replay-panel.js';

const VVGeometry = window.VVGeometry;
const VVRoomVisual = window.VVRoomVisual;
const VVCommands = window.VVCommands;
const VVNav = window.VVNav;
const VVDrafts = window.VVDrafts;
const VVCameraMap = window.VVCameraMap;
const VVFloorTransition = window.VVFloorTransition;
const VVDemoRoom = window.VVDemoRoom;
const VVRoomMap = window.VVRoomMap;
const VVRoomEvents = window.VVRoomEvents;

const mode = document.querySelector('meta[name="vv-mode"]')?.content || 'standalone';
const csrf = document.querySelector('meta[name="vv-csrf"]')?.content || '';
const role = document.querySelector('meta[name="vv-role"]')?.content || 'viewer';
// F149.5: el servidor decide si esta sesión puede editar. Sin `canEdit` no se
// crea el editor ni su botón (y la API rechazaría la escritura con 403).
const canEdit = document.querySelector('meta[name="vv-can-edit"]')?.content === 'true';
const statusEl = document.getElementById('vv-status');
const demoBadge = document.getElementById('vv-demo-badge');
const appEl = document.querySelector('.vv-app');
const exploreRoot = document.getElementById('vv-explore');
const exploreToggle = document.getElementById('vv-explore-toggle');
const params = new URLSearchParams(location.search);
const layoutCode = params.get('layout') || 'viavalentia';

const prefersReduced = typeof matchMedia === 'function'
  && matchMedia('(prefers-reduced-motion: reduce)').matches;

const state = {
  ready: false,
  mode,
  csrf,
  floor: Number(params.get('floor') || 2),
  floors: [],
  views: {},
  realViews: {},
  visuals: {},
  floorGroups: {},
  assets: {},
  assetsByFloor: {},
  camerasByFloor: {},
  roomIdByCode: {},
  roomMap: null,
  viewport: null,
  rig: null,
  materials: null,
  navUi: null,
  explore: null,
  elevator: null,
  transition: null,
  selected: null,
  live: null,
  transport: 'idle',
  ticker: null,
  demo: { enabled: false, roomCode: null, assignment: null, view: null, actions: null },
};

function setStatus(text) {
  if (statusEl) statusEl.textContent = text;
}

async function fetchLayout() {
  const res = await fetch('/api/v1/map/layouts/' + encodeURIComponent(layoutCode), {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
  if (!res.ok) throw new Error('layout_' + res.status);
  return res.json();
}

function assetFor(code) {
  if (state.assets[code]) return state.assets[code];
  // F149.4: el objeto 3D se indexa por el hueco (`303`), no por la sala
  // asignada (`HOTEL1`); se resuelve con el mapa posición ↔ habitación.
  const position = positionFor(code);
  return state.assets[position] || null;
}

// ── Posición del plano ↔ habitación asignada (F149.4) ─────────────────
function positionFor(code) {
  return state.roomMap ? state.roomMap.positionFor(code) : code;
}

function roomCodeFor(code) {
  return state.roomMap ? state.roomMap.roomCodeFor(code) : code;
}

function assignmentForPosition(code) {
  return state.roomMap ? state.roomMap.roomAt(code) : null;
}

/** Visual de una sala, buscando tanto por hueco como por código real. */
function visualForCode(code) {
  return state.visuals[code] || state.visuals[roomCodeFor(code)] || null;
}

/** Vista viva agregada de una sala (misma resolución que el visual). */
function viewForCode(code) {
  return state.views[code] || state.views[roomCodeFor(code)] || null;
}

function escHtml(value) {
  return String(value === null || value === undefined ? '' : value)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

/** Crea los objetos visuales por sala (de una planta) y los indexa por código. */
function buildRoomAssets(plan, group, materials) {
  const bucket = state.assetsByFloor[plan.floor] || (state.assetsByFloor[plan.floor] = {});
  plan.rooms.forEach((room) => {
    const lantern = createRoomLantern(room, materials);
    group.add(lantern.group);

    const person = createMonigote(room);
    group.add(person.group);

    const leaf = group.children.find((c) => c.name === 'door-' + room.code);
    // F178: una sola tarjeta DOM por habitación (número + insignias + avisos).
    const card = createRoomCard(room);
    group.add(card.object);
    const roomLabel = card.object;
    const hourglass = createHourglass(room);
    group.add(hourglass.group);
    const qrToken = createQrToken(room);
    group.add(qrToken.group);
    const toasts = createRoomToasts();
    card.addBadge(toasts.element);
    const health = createHealthBadge(room, {
      onOpen: (html, code) => {
        if (!state.modal) return;
        state.modal.show('Estado de los dispositivos · ' + escHtml(code), html);
      },
    });
    card.addBadge(health.element);
    card.addBadge(hourglass.labelEl);
    const badgeEl = null;
    const asset = leaf
      ? {
        room,
        lantern,
        person,
        card,
        roomLabel: { element: card.labelEl, object: card.object },
        door: createDoorController(leaf, {
          width: room.door.width,
          openAngleDeg: room.door.openAngle || 95,
          glow: leaf.userData.glow || null,
        }),
        leaf,
        hourglass,
        qrToken,
        health,
        toasts,
        badgeEl,
        lastDeniedAt: null,
      }
      : {
        room, lantern, person, card, roomLabel: { element: card.labelEl, object: card.object },
        door: null, leaf: null, hourglass, qrToken, health, toasts, badgeEl, lastDeniedAt: null,
      };
    bucket[room.code] = asset;
    state.assets[room.code] = asset;
    // F149.4: si el hueco contiene otra sala (303 → HOTEL1), se rotula debajo
    // sin perder el número de posición con el que se orienta el operador.
    const assignedCode = roomCodeFor(room.code);
    if (assignedCode && assignedCode !== room.code && asset.roomLabel) {
      const el = asset.roomLabel.element;
      el.classList.add('vv-label--assigned');
      const codeEl = el.querySelector('.vv-label__code');
      const assignedSpan = document.createElement('span');
      assignedSpan.className = 'vv-label__assigned';
      assignedSpan.textContent = assignedCode;
      if (codeEl) {
        codeEl.textContent = room.code;
        // El hueco visible une los dos códigos; el nombre accesible lo incluye.
        codeEl.parentNode.insertBefore(document.createTextNode(' '), codeEl.nextSibling);
        codeEl.parentNode.insertBefore(assignedSpan, codeEl.nextSibling.nextSibling);
      } else {
        el.textContent = room.code + ' ';
        el.appendChild(assignedSpan);
      }
      el.setAttribute('aria-label', `${room.code} ${assignedCode} · abrir habitación`);
      el.dataset.vvAssigned = assignedCode;
    }
  });
}

function applyRoom(view, options) {
  if (!view || !view.code) return;
  const opts = options || {};
  const now = Date.now();
  const prevView = state.views[view.code] || null;
  const prevVisual = state.visuals[view.code] || null;
  state.views[view.code] = view;
  if (!VVRoomVisual) return;
  const visual = VVRoomVisual.derive(view, now);
  state.visuals[view.code] = visual;
  const asset = assetFor(view.code);
  if (!asset) return;

  asset.lantern.update(visual, now);
  asset.person.setFigure(visual.figure);
  if (asset.door) asset.door.setOpen(visual.door.open);
  if (asset.hourglass) asset.hourglass.update(visual, now);
  if (asset.qrToken) asset.qrToken.update(visual, now);
  if (asset.health) asset.health.update(visual);

  // F196: triángulo de anomalía justo encima del nombre de la habitación.
  if (asset.card && asset.card.setAnomaly) {
    const flag = Boolean(visual.flags && visual.flags.anomaly);
    const list = Array.isArray(visual.anomalies) ? visual.anomalies : [];
    const detail = !flag
      ? ''
      : (list.length > 1
        ? `${list.length} anomalías abiertas · ${list.map((a) => a.type || a.name).join(' · ')}`
        : `Anomalía abierta · ${(list[0] && (list[0].type || list[0].name)) || 'sin detalle'}`);
    asset.card.setAnomaly(flag, detail);
  }

  if (asset.roomLabel) {
    const el = asset.roomLabel.element;
    if (el) {
      el.classList.toggle('vv-label--no-devices', Boolean(visual.noDevices));
      el.classList.toggle('vv-label--alert', Boolean(visual.flags && visual.flags.anomaly));
      el.classList.toggle('vv-label--occupied', Boolean(visual.flags && visual.flags.guestInside));
      el.classList.toggle('vv-label--overstay', Boolean(visual.stay && visual.stay.overstay));
      el.classList.toggle('vv-label--unassigned', Boolean(visual.unassigned));
      // Atenuar el rótulo mientras la sala «hace algo» para no taparlo.
      const busy = Boolean(
        (visual.flags && (visual.flags.anomaly || visual.flags.presence))
        || visual.countdown || visual.figure.kind !== 'NONE' || visual.stay
      );
      el.classList.toggle('vv-label--busy', busy);
    }
  }

  // Avisos flotantes: solo cambios reales, nunca la primera vista.
  if (!opts.silent && VVRoomEvents && prevView && asset.toasts) {
    VVRoomEvents.diff(
      { view: prevView, visual: prevVisual },
      { view, visual }
    ).forEach((evt) => asset.toasts.push(evt));
  }
  if (asset.toasts) asset.toasts.tick();

  // Acceso denegado: temblor de la puerta + doble destello.
  const denied = visual.denied;
  if (denied && denied.fresh && denied.at !== asset.lastDeniedAt) {
    asset.lastDeniedAt = denied.at;
    flashDenied(asset);
  }

  startTicker();
}

/** Flash de acceso denegado (solo representación). */
function flashDenied(asset) {
  if (!asset) return;
  const shell = asset.lantern && asset.lantern.shell;
  if (shell && shell.material) {
    let n = 0;
    const original = shell.material.emissive.getHex();
    const timer = setInterval(() => {
      shell.material.emissive.setHex(n % 2 ? 0xd64545 : original);
      shell.material.emissiveIntensity = n % 2 ? 0.9 : 0;
      if (++n >= 6) {
        clearInterval(timer);
        shell.material.emissive.setHex(original);
        shell.material.emissiveIntensity = 0;
      }
    }, 140);
  }
  const leaf = asset.leaf;
  if (leaf && (!asset.door || !asset.door.isAnimating())) {
    const base = leaf.rotation.y;
    let n = 0;
    const shake = setInterval(() => {
      leaf.rotation.y = base + (n % 2 ? 0.07 : -0.07);
      if (++n >= 8) {
        clearInterval(shake);
        leaf.rotation.y = base;
      }
    }, 60);
  }
}

/** Huecos sin habitación asignada: solo contorno y rótulo tenue. */
function applyUnassigned(now) {
  Object.keys(state.assets).forEach((code) => {
    const asset = state.assets[code];
    if (!asset || !asset.room) return;
    const assigned = assignmentForPosition(code);
    const view = viewForCode(code);
    if (assigned || view) return;
    const visual = VVRoomVisual.derive({
      unassigned: true,
      code,
      floor: asset.room.floor || Number(String(code)[0]),
      slot_key: asset.room.slot,
    }, now, { unassigned: true });
    state.visuals[code] = visual;
    asset.lantern.update(visual, now);
    asset.person.setFigure(visual.figure);
    if (asset.hourglass) asset.hourglass.update(visual, now);
    if (asset.qrToken) asset.qrToken.update(visual, now);
    if (asset.health) asset.health.update(visual);
    if (asset.roomLabel && asset.roomLabel.element) {
      const el = asset.roomLabel.element;
      el.classList.add('vv-label--unassigned');
      el.setAttribute('aria-label', 'Hueco libre para asignar: ' + code);
      const codeEl = el.querySelector('.vv-label__code');
      if (codeEl) codeEl.textContent = code;
    }
  });
}

/** Aplica la demo si procede y devuelve la vista que debe pintarse. */
function resolveView(view) {
  if (!view || !view.code) return view;
  state.realViews[view.code] = view;
  if (state.demo.enabled && String(view.code) === String(state.demo.roomCode)) {
    state.demo.view = VVDemoRoom.createView(view, state.demo.assignment, Date.now());
    return state.demo.view;
  }
  return view;
}

function setDemoView(next) {
  state.demo.view = next;
  applyRoom(next);
  state.viewport && state.viewport.requestRender();
}

/** id interno de la sala a partir del código real (vista viva o layout). */
function roomIdFor(code) {
  if (state.demo.enabled && String(code) === String(state.demo.roomCode)) {
    const live = state.demo.view && state.demo.view.room_id;
    if (live) return live;
  }
  // F149.4: acepta tanto el hueco (`303`) como la sala asignada (`HOTEL1`).
  if (state.roomMap) {
    const assigned = state.roomMap.roomIdFor(code);
    if (assigned) return assigned;
  }
  const view = state.views[code];
  return (view && view.room_id) || state.roomIdByCode[code] || null;
}

function applySnapshot(payload) {
  if (!payload || !Array.isArray(payload.rooms)) return;
  payload.rooms.forEach((room) => applyRoom(resolveView(room)));
  applyUnassigned(Date.now());
  state.viewport.requestRender();
  scheduleNavRefresh();
  updateStatus();
}

function applyRooms(payload) {
  if (!payload || !Array.isArray(payload.changed)) return;
  payload.changed.forEach((room) => applyRoom(resolveView(room)));
  state.viewport.requestRender();
  scheduleNavRefresh();
}

let navRefreshFrame = null;

/** Refresca el listado del panel sin re-renderizar en cada evento del SSE. */
function scheduleNavRefresh() {
  if (!state.navUi) return;
  if (navRefreshFrame) return;
  navRefreshFrame = requestAnimationFrame(() => {
    navRefreshFrame = null;
    if (!state.navUi) return;
    const input = state.navUi.searchInput && state.navUi.searchInput();
    const typing = input && document.activeElement === input;
    state.navUi.renderCounts();
    if (!typing) state.navUi.renderRoomsList();
  });
}

function updateStatus() {
  const active = state.floors.find((f) => f.floor === state.floor);
  const total = state.floors.reduce((acc, f) => acc + f.rooms.length, 0);
  const inside = Object.values(state.views).filter((v) => v.stay && v.stay.guest_inside).length;
  const alerts = Object.values(state.visuals).filter((v) => v.flags && (v.flags.anomaly || v.flags.stale)).length;
  const parts = [
    `Planta ${state.floor}`,
    `${active ? active.rooms.length : 0} habitaciones`,
    `${total} en el hotel`,
    `${inside} dentro`,
    `${alerts} alertas`,
  ];
  setStatus(parts.join(' · '));
}

/**
 * Cambia de planta con la transición vertical. Es el único punto que muta
 * `state.floor`: el ascensor, la búsqueda y los enlaces profundos pasan por aquí.
 */
async function setFloor(nextFloor, options) {
  const opts = options || {};
  const target = Number(nextFloor);
  if (!state.floorGroups[target] || target === state.floor) return;
  const from = state.floor;
  state.floor = target;
  try {
    if (state.transition && opts.animate !== false) {
      await state.transition.travel({ from, to: target });
    } else {
      // Sin animación: estado final directo (movimiento reducido o salto interno).
      Object.keys(state.floorGroups).forEach((f) => {
        const group = state.floorGroups[f];
        group.visible = Number(f) === target;
        group.position.y = 0;
        group.scale.set(1, 1, 1);
      });
    }
  } catch (err) {
    state.floor = from;
    Object.keys(state.floorGroups).forEach((f) => {
      state.floorGroups[f].visible = Number(f) === from;
      state.floorGroups[f].position.y = 0;
      state.floorGroups[f].scale.set(1, 1, 1);
    });
    setStatus('No se pudo cambiar de planta.');
    throw err;
  }

  const plan = state.floors.find((f) => f.floor === target);
  if (plan && state.rig) state.rig.overview(plan.dimensions, state.viewport ? state.viewport.aspect() : undefined);
  if (state.navUi) state.navUi.renderRoomsList();
  applyFilter(state.navUi ? state.navUi.filter() : '');
  updateStatus();
  const url = new URL(location.href);
  url.searchParams.set('floor', String(target));
  history.replaceState({}, '', url);
  state.viewport.requestRender();
}

/** Ticker ligero: solo mientras hay animaciones (parpadeo, anillos, cuentas). */
function startTicker() {
  if (state.ticker) return;
  const step = () => {
    const now = Date.now();
    let needMore = false;
    Object.keys(state.visuals).forEach((code) => {
      const v = state.visuals[code];
      const asset = assetFor(code);
      if (!v || !asset) return;
      // F196.1: la ráfaga de aristas se anima hasta apagarse, aunque el estado
      // nuevo ya no pida parpadeo (`presence.edges === false`).
      const lanternTick = asset.lantern && asset.lantern.needsTick ? asset.lantern.needsTick(now) : false;
      const needsLantern = v.light.unconfirmed || v.ring.kind === 'pending' || v.ring.kind === 'countdown'
        || v.countdown || (v.presence && v.presence.edges) || (v.flags && v.flags.anomaly) || lanternTick;
      const needsExtras = Boolean(v.stay) || v.qrToken || (asset.toasts && asset.toasts.hasPending && asset.toasts.hasPending());
      if (needsLantern) asset.lantern.update(v, now);
      if (v.stay && asset.hourglass) asset.hourglass.update(v, now);
      if (v.qrToken && asset.qrToken) asset.qrToken.update(v, now);
      if (asset.toasts) asset.toasts.tick();
      if (needsLantern || needsExtras) needMore = true;
    });
    if (needMore) state.ticker = requestAnimationFrame(step);
    else state.ticker = null;
    state.viewport.requestRender();
  };
  state.ticker = requestAnimationFrame(step);
}

/** Atenúa (no oculta) las salas que no cumplen el filtro. */
function applyFilter(filter, force) {
  const key = String(filter || '');
  // Repetir el mismo filtro no cambia nada: evita recorrer 60 salas en cada
  // cambio de planta (el viaje con movimiento reducido tiene presupuesto).
  if (!force && state.lastFilterKey === key) {
    if (state.navUi) state.navUi.renderCounts();
    return;
  }
  state.lastFilterKey = key;
  const dimmed = new Set(VVNav.dimmedFor(Object.values(state.visuals), filter));
  Object.keys(state.assets).forEach((code) => {
    const asset = state.assets[code];
    if (!asset) return;
    const dim = dimmed.has(code) || dimmed.has(roomCodeFor(code));
    if (asset.lantern) {
      asset.lantern.shell.material.opacity = dim ? 0.1 : 0.42;
      if (asset.lantern.tag && asset.lantern.tag.element) {
        asset.lantern.tag.element.classList.toggle('vv-dim', dim);
      }
      if (asset.lantern.group) asset.lantern.group.visible = true;
    }
    if (asset.roomLabel && asset.roomLabel.element) {
      asset.roomLabel.element.classList.toggle('vv-dim', dim);
    }
    const codeVisual = visualForCode(code);
    if (asset.hourglass && codeVisual) {
      asset.hourglass.update(codeVisual, Date.now());
      if (dim) asset.hourglass.group.visible = false;
    }
    if (asset.qrToken && codeVisual) {
      asset.qrToken.update(codeVisual, Date.now());
      if (dim) asset.qrToken.group.visible = false;
    }
    if (asset.person && codeVisual && codeVisual.figure) {
      asset.person.setFigure(Object.assign({}, codeVisual.figure, { visible: codeVisual.figure.visible && !dim }));
    }
  });
  if (state.navUi) state.navUi.renderCounts();
  state.viewport && state.viewport.requestRender();
}

/** Selecciona una sala (viajando con el ascensor si está en otra planta). */
async function selectRoom(code, openSheet) {
  if (!code) return;
  // Acepta el número de hueco (`303`) o la sala asignada (`HOTEL1`).
  const position = positionFor(code);
  const targetFloor = Number(String(position).substring(0, 1));
  state.selected = position;
  if (VVNav.FLOORS.indexOf(targetFloor) !== -1 && targetFloor !== state.floor) {
    await setFloor(targetFloor, { reason: 'search' });
  }
  const plan = state.floors.find((f) => f.floor === targetFloor);
  const room = plan && plan.rooms.find((r) => r.code === position);
  if (room) {
    state.selected = position;
    state.rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetY: 0.9 });
    if (openSheet !== false && state.interaction) {
      state.interaction.openSheet(roomCodeFor(code), roomIdFor(code));
    }
  }
}

/**
 * F149.6: vuelve a la vista normal de la planta actual. Cierra el menú en arco
 * y la ficha, limpia la selección y encuadra la planta completa. Lo dispara un
 * clic en vacío sobre la maqueta o `Esc` cuando no hay nada más abierto.
 */
function resetView() {
  state.selected = null;
  if (state.interaction) state.interaction.closeMenu();
  if (state.sheet && typeof state.sheet.isOpen === 'function' && state.sheet.isOpen()) {
    state.sheet.close();
  }
  const plan = state.floors.find((f) => f.floor === state.floor);
  if (plan && state.rig) {
    state.rig.overview(plan.dimensions, state.viewport ? state.viewport.aspect() : undefined);
  }
  state.viewport && state.viewport.requestRender();
}

/** Teclado: búsqueda, recorrido, menú y cierre. Sin atajos de planta. */
function wireKeyboard() {
  document.addEventListener('keydown', (ev) => {
    const tag = (ev.target && ev.target.tagName) || '';
    const typing = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT';

    if ((ev.key === 'k' || ev.key === 'K') && (ev.ctrlKey || ev.metaKey)) {
      ev.preventDefault();
      openExplore();
      return;
    }
    if (ev.key === '/' && !typing) {
      ev.preventDefault();
      openExplore();
      return;
    }
    // Con la barra de reproducción abierta, sus atajos mandan.
    if (state.replayPanel && state.replayPanel.hasBar()) return;
    if (ev.key === 'Escape') {
      if (state.replayPanel && state.replayPanel.isOpen() && !state.replayPanel.hasBar()) {
        state.replayPanel.exit();
        return;
      }
      if (state.cameraPopup && state.cameraPopup.isOpen()) { state.cameraPopup.hide(); return; }
      if (state.modal && state.modal.isOpen()) { state.modal.hide(); return; }
      // F149.6: con ficha o menú abiertos, `Esc` cierra y vuelve a la vista
      // normal de la planta. Sin nada abierto, también vuelve a la vista normal.
      if (state.sheet && state.sheet.el.classList.contains('vv-sheet--open')) { resetView(); return; }
      // El buscador del panel tiene el foco (`typing`): `Esc` también cierra el
      // panel si el foco está dentro de él.
      const inExplore = state.explore && state.explore.isOpen()
        && state.explore.el && state.explore.el.contains(ev.target);
      if (state.explore && state.explore.isOpen() && (!typing || inExplore)) { state.explore.close(); return; }
      resetView();
      return;
    }
    if (typing) return;

    if (ev.key === 'ArrowRight' || ev.key === 'ArrowLeft') {
      const rooms = (state.floors.find((f) => f.floor === state.floor) || { rooms: [] }).rooms;
      const order = VVNav.keyboardOrder(rooms);
      const next = VVNav.step(order, state.selected, ev.key === 'ArrowRight' ? 1 : -1);
      if (next) {
        state.selected = next;
        const room = rooms.find((r) => r.code === next);
        if (room) state.rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetY: 0.9 });
      }
      return;
    }
    if (ev.key === 'Enter' && state.selected) {
      ev.preventDefault();
      const roomCode = roomCodeFor(state.selected);
      const position = positionFor(state.selected);
      state.interaction.setVisual(visualForCode(roomCode) || { noDevices: false });
      state.interaction.openMenu(
        { code: roomCode, position: position !== roomCode ? position : null },
        null,
        visualForCode(roomCode) || { noDevices: false }
      );
      return;
    }
    if (['1', '2', '3', '4'].includes(ev.key) && state.selected) {
      const ids = ['unlock', 'light', 'info', 'occupations'];
      const id = ids[Number(ev.key) - 1];
      const roomCode = roomCodeFor(state.selected);
      const position = positionFor(state.selected);
      const hit = { code: roomCode, position: position !== roomCode ? position : null };
      if (id === 'unlock') state.interaction.openMenu(hit, null, visualForCode(roomCode) || { noDevices: false });
      if (id === 'light') state.interaction.toggleLight(hit);
      if (id === 'info') state.interaction.openSheet(roomCode, roomIdFor(roomCode));
      if (id === 'occupations') state.interaction.openOccupations(roomIdFor(roomCode), roomCode);
    }
  });
}

function openExplore() {
  if (!state.explore) return;
  state.explore.open();
  if (state.navUi) state.navUi.focusSearch();
}

/** Enlace profundo `?room=305&floor=3`. */
function wireDeepLink() {
  const link = VVNav.parseDeepLink(location.search);
  const position = link.room ? positionFor(link.room) : null;
  if (link.floor && link.floor !== state.floor) setFloor(link.floor);
  if (position) {
    const floor = Number(String(position).substring(0, 1));
    if (VVNav.FLOORS.indexOf(floor) !== -1 && floor !== state.floor) setFloor(floor);
    const plan = state.floors.find((f) => f.floor === floor);
    const room = plan && plan.rooms.find((r) => r.code === position);
    if (room) {
      state.selected = position;
      state.rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetY: 0.9 });
    }
  }
}

/** Puente con el panel embebido. */
function wireBridge() {
  state.bridge = createNav({
    allowedOrigin: location.origin,
    onFocusRoom: (code) => {
      const position = positionFor(code);
      const floor = Number(String(position).substring(0, 1));
      if (VVNav.FLOORS.indexOf(floor) !== -1 && floor !== state.floor) setFloor(floor);
      const plan = state.floors.find((f) => f.floor === floor);
      const room = plan && plan.rooms.find((r) => r.code === position);
      if (room) {
        state.selected = position;
        state.rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetY: 0.9 });
      }
      if (state.bridge) state.bridge.sendSelect(position);
    },
    onPause: () => state.live && state.live.pause(),
    onResume: () => state.live && state.live.resume(),
  });
  if (state.bridge) state.bridge.sendReady();
}

function build(floors, layout) {
  const container = document.getElementById('vv-stage');
  const materials = createMaterials();
  const viewport = createViewport(container);
  state.viewport = viewport;
  state.materials = materials;
  const rig = createRig(viewport.camera, viewport.renderer.domElement, viewport.requestRender);
  state.rig = rig;
  state.floors = floors;
  state.layout = layout;

  // Código real → id interno, disponible desde el primer render.
  state.roomIdByCode = {};
  (layout.assignments || []).forEach((a) => {
    if (a.kind === 'ROOM' && a.room_code && a.room_id) {
      state.roomIdByCode[a.room_code] = Number(a.room_id);
    }
  });

  // F149.4: hueco de la plantilla (`303`) → sala asignada (`HOTEL1`).
  state.roomMap = VVRoomMap ? VVRoomMap.create(layout.assignments, floors) : null;

  // Demo: solo con `?demo=320` y posición real asignada.
  const demoMode = VVDemoRoom ? VVDemoRoom.parse(location.search) : { enabled: false, roomCode: null };
  if (demoMode.enabled) {
    const assignment = VVDemoRoom.assignmentFor(layout.assignments, demoMode.roomCode);
    state.demo.enabled = Boolean(assignment);
    state.demo.roomCode = demoMode.roomCode;
    state.demo.assignment = assignment || null;
    if (!assignment) {
      setStatus('La habitación 320 no tiene posición asignada en el plano.');
    } else {
      if (appEl) appEl.dataset.demo = 'true';
      if (demoBadge) demoBadge.hidden = false;
      if (VVNav.FLOORS.indexOf(VVDemoRoom.DEMO_FLOOR) !== -1) state.floor = VVDemoRoom.DEMO_FLOOR;
    }
  }

  // Todas las plantas: materiales reales, y=0 y visibilidad por grupo.
  floors.forEach((plan) => {
    const group = buildFloor(plan, materials, { showLabels: true });
    group.position.y = 0;
    group.visible = plan.floor === state.floor;
    viewport.scene.add(group);
    state.floorGroups[plan.floor] = group;
    group.add(buildFurniture(plan, materials));
    const cameras = buildCameras(plan, layout.assignments || []);
    group.add(cameras);
    state.camerasByFloor[plan.floor] = cameras.userData.cameras || [];
    buildRoomAssets(plan, group, materials);
  });

  const activePlan = floors.find((f) => f.floor === state.floor) || floors[0];
  rig.overview(activePlan.dimensions, viewport.aspect());

  state.transition = VVFloorTransition
    ? VVFloorTransition.createTransition({
      groups: state.floorGroups,
      requestRender: viewport.requestRender,
      reducedMotion: prefersReduced,
      durationMs: 1050,
    })
    : null;

  const debug = params.get('debug');
  if (debug && debug.startsWith('camera:')) {
    const slot = debug.split(':')[1];
    const cam = (state.camerasByFloor[state.floor] || []).find((c) => c.slot === slot);
    if (cam) rig.debugCamera(cam);
  }

  viewport.requestRender();
  state.ready = true;
  updateStatus();

  // ── Estado en vivo ────────────────────────────────────────────────
  state.live = createLiveClient({
    layout: layoutCode,
    onSnapshot: applySnapshot,
    onRooms: applyRooms,
    onLayout: () => { fetchLayout().catch(() => {}); },
    onStatus: (s) => {
      if (s.transport) state.transport = s.transport;
    },
  });
  state.live.start();
  startTicker();

  // ── Interacción y control (fase 8) ───────────────────────────────
  const api = createApi({ csrf, mode });
  const uiRoot = appEl || container;
  const sheet = createSheet(uiRoot, {
    onAction: (action, payload) => {
      if (action !== 'camera' || !payload) return;
      state.interaction && state.interaction.openCamera(payload.cameraId);
    },
  });
  const modal = createModal(uiRoot);
  const cameraPopup = createCameraPopup(uiRoot);
  state.cameraPopup = cameraPopup;
  state.modal = modal;

  // ── Modo Reproducir (F178) ─────────────────────────────────────────
  const replayToggle = document.getElementById('vv-replay-toggle');

  function applyReplayState(map) {
    Object.keys(map || {}).forEach((rid) => {
      const view = map[rid];
      if (view && view.code) applyRoom(view, { silent: true });
    });
    state.viewport.requestRender();
  }

  const replayEngine = createReplayEngine({
    fetchReplay: async ({ from, to }) => {
      const url = '/api/v1/map/replay?layout=' + encodeURIComponent(layoutCode)
        + '&from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to);
      const res = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        cache: 'no-store',
      });
      if (!res.ok) throw new Error('replay_' + res.status);
      return res.json();
    },
    onInitial: (payload) => {
      replayPanel.onInitial(payload);
      applyReplayState(replayEngine.stateMap());
      state.viewport.requestRender();
    },
    onBatch: (batch) => {
      const map = replayEngine.stateMap() || {};
      const rooms = new Set();
      batch.forEach((ev) => rooms.add(ev.room_id));
      rooms.forEach((rid) => {
        const view = map[rid];
        if (view && view.code) applyRoom(view, { silent: batch.length > 150 });
      });
      replayPanel.renderCounters(map);
      state.viewport.requestRender();
    },
    onTick: (tick) => replayPanel.onTick(tick),
    onEnd: () => {
      replayPanel.renderPlayButton();
    },
    onError: () => {
      if (state.interaction) state.interaction.showToast('No se pudo cargar la repetición', 'error');
    },
  });

  const replayPanel = createReplayPanel({
    root: uiRoot,
    engine: replayEngine,
    onStart: () => {
      if (appEl) appEl.dataset.replay = 'true';
      if (state.live) state.live.pause();
      state.transport = 'replay';
    },
    onExit: () => {
      if (appEl) appEl.dataset.replay = 'false';
      if (state.live) state.live.resume();
    },
  });
  state.replayEngine = replayEngine;
  state.replayPanel = replayPanel;
  if (replayToggle) {
    replayToggle.addEventListener('click', () => replayPanel.open());
  }

  if (state.demo.enabled) {
    state.demo.actions = createDemoActions({
      demoRoom: VVDemoRoom,
      getView: () => state.demo.view,
      setView: (next) => { state.demo.view = next; },
      onUpdate: (next) => setDemoView(next),
    });
    // Semilla inmediata: el estado demo existe aunque el SSE tarde.
    applyRoom(VVDemoRoom.createView(state.realViews[state.demo.roomCode] || null, state.demo.assignment, Date.now()));
  }

  const interaction = createInteraction({
    api,
    commands: VVCommands,
    sheet,
    modal,
    cameraPopup,
    root: uiRoot,
    readOnly: false,
    actionExecutor: state.demo.enabled ? state.demo.actions : null,
    roomIdFor,
    // F149.4: resolución hueco ↔ sala asignada en toda la interacción.
    roomCodeFor,
    positionFor,
    // F149.2: planta y posición de un hueco de la plantilla (aunque no tenga sala).
    floorFor: (code) => {
      const position = positionFor(code);
      const found = (state.floors || []).find((f) => (f.rooms || []).some((r) => r.code === position));
      return found ? found.floor : null;
    },
    slotFor: (code) => {
      const position = positionFor(code);
      const found = (state.floors || []).map((f) => (f.rooms || []).find((r) => r.code === position)).find(Boolean);
      return found ? found.slot : null;
    },
    focusSheet: () => { state.sheet && state.sheet.focus && state.sheet.focus(); },
    viewFor: (code) => viewForCode(code),
    visualFor: (code) => visualForCode(code),
    capabilitiesFor: (code) => {
      const view = viewForCode(code);
      return view ? Object.assign({}, view.capabilities) : null;
    },
    onRoomAction: (action, data) => {
      if (data && data.result && data.result.demo) return;
      if (action === 'light' && data && data.state) {
        const visual = state.visuals[data.code];
        const asset = assetFor(data.code);
        if (visual && asset) {
          visual.light = Object.assign({}, visual.light, {
            on: data.state === 'ON',
            unconfirmed: true,
            installed: true,
          });
          visual.badges = Object.assign({}, visual.badges, { light: data.state + '?' });
          asset.lantern.update(visual, Date.now());
          viewport.requestRender();
          startTicker();
        }
      }
    },
    onLightRecheck: (code, status) => {
      if (sheet.room() && sheet.room().code === code) {
        sheet.render(sheet.room(), status, { items: [] }, state.views[code] || null);
      }
    },
    toast: (text, kind) => interaction && interaction.showToast(text, kind),
  });
  state.interaction = interaction;
  state.sheet = sheet;

  state.picking = createPicking(viewport.camera, viewport.renderer.domElement, viewport.scene, {
    onClick: (hit, event) => {
      if (hit.kind === 'elevator') {
        state.elevator.open();
        return;
      }
      if (hit.kind === 'camera') {
        openCameraAt(hit.camera || hit.slot, hit.channelLabel || null);
        return;
      }
      if (hit.kind === 'room') openRoomFromCode(hit.code, event);
    },
    // F149.6: clic en cualquier punto fuera de una habitación (o del ascensor
    // o de una cámara) devuelve la maqueta a la vista normal.
    onMiss: () => resetView(),
  });

  /**
   * F149.2: selección de una habitación (volumen, número o puerta). Abre la
   * ficha lateral y el menú en el punto pulsado; un hueco sin sala asignada
   * abre la ficha vacía y el menú con todo desactivado.
   */
  function openRoomFromCode(code, event) {
    if (!code) return;
    // F149.4: la etiqueta y el volumen usan el número de hueco; la ficha y las
    // acciones usan la sala realmente asignada a ese hueco.
    const position = positionFor(code);
    const roomCode = roomCodeFor(code);
    const id = roomIdFor(roomCode);
    const visual = visualForCode(roomCode) || { noDevices: true, unassigned: !id, light: {}, ring: { kind: 'none' }, monigote: {} };
    state.selected = position;
    interaction.setVisual(visual);
    interaction.openRoom({ code: roomCode, position: position !== roomCode ? position : null }, event, visual);
    viewport.requestRender();
  }

  /** Directo de cámara por slot (etiqueta `CH nn` clicable). */
  function openCameraAt(cameraOrSlot, label) {
    const cam = typeof cameraOrSlot === 'object' && cameraOrSlot
      ? cameraOrSlot
      : (state.camerasByFloor[state.floor] || []).find((c) => c.slot === cameraOrSlot);
    if (!cam) {
      interaction.showToast('Esta posición no tiene cámara asignada', 'warn');
      return;
    }
    // El emergente informa por sí mismo si el canal no tiene cámara vinculada.
    interaction.openCamera(cam, label || cam.channelLabel || null);
  }

  // Rótulos CSS2D: número de habitación y canal de cámara (delegación única).
  document.addEventListener('click', (ev) => {
    const target = ev.target && ev.target.closest ? ev.target : null;
    if (!target) return;
    const roomEl = target.closest('[data-vv-room]');
    if (roomEl) {
      ev.preventDefault();
      openRoomFromCode(roomEl.dataset.vvRoom, ev);
      return;
    }
    const camEl = target.closest('[data-vv-camera]');
    if (camEl) {
      ev.preventDefault();
      openCameraAt(camEl.dataset.vvCamera);
    }
  });

  // ── Navegación: panel Explorar, ascensor, teclado y enlaces ──────
  state.explore = createExplorePanel({
    root: exploreRoot,
    toggle: exploreToggle,
    app: appEl,
    onToggle: () => viewport.resize(),
  });

  state.navUi = createNavUi({
    root: state.explore.body,
    nav: VVNav,
    currentFloor: () => state.floor,
    getRooms: () => (state.floors.find((f) => f.floor === state.floor) || { rooms: [] }).rooms
      .map((r) => ({ code: r.code, wall: r.wall, t: r.t })),
    getVisuals: () => Object.values(state.visuals),
    roomCodeFor,
    onSelect: (code) => selectRoom(code, true),
    onFilter: (filter) => applyFilter(filter),
  });
  state.explore.setFocusTarget(() => state.navUi.focusSearch());

  // Leyenda de efectos (F178): disponible sin salir del plano.
  const legend = document.createElement('details');
  legend.className = 'vv-legend';
  legend.innerHTML = `
    <summary>¿Qué significa cada efecto?</summary>
    <ul class="vv-legend__list">
      <li><b>Habitación iluminada</b> · la luz está encendida</li>
      <li><b>Aristas rojas</b> · presencia confirmada dentro (hasta el próximo ciclo de puerta)</li>
      <li><b>Aristas rojas intermitentes</b> · presencia dudosa</li>
      <li><b>Monigote dentro</b> · habitación ocupada</li>
      <li><b>Monigote en el lector</b> · se ha leído un QR o una ficha</li>
      <li><b>Reloj de arena</b> · tiempo restante de la estancia (naranja si se pasó)</li>
      <li><b>Tarjeta QR girando</b> · QR emitido y sin usar</li>
      <li><b>Destello y temblor de puerta</b> · acceso denegado</li>
      <li><b>Baliza magenta</b> · anomalía abierta (pulsa la habitación para el detalle)</li>
      <li><b>Nube gris con ?</b> · sensores caídos (púlsala para ver cuáles)</li>
      <li><b>Pila</b> · batería baja o crítica</li>
      <li><b>Sin figura</b> · habitación libre</li>
    </ul>`;
  state.explore.body.appendChild(legend);

  state.elevator = createElevator({
    root: document.body,
    stage: container,
    currentFloor: () => state.floor,
    countsFor: () => VVNav.floorAlertCounts(Object.values(state.visuals)),
    onFloorChange: (f) => setFloor(f),
  });

  // ── Editor de posiciones (fase 10) ───────────────────────────────
  if (VVDrafts && canEdit) {
    state.editor = createEditor({
      root: uiRoot,
      api,
      drafts: VVDrafts,
      layoutCode,
      currentFloor: () => state.floor,
      toast: (t, k) => interaction.showToast(t, k),
      onPublished: () => {
        state.live && state.live.forcePoll();
      },
    });
    const editBtn = document.createElement('button');
    editBtn.className = 'vv-btn vv-btn--ghost vv-editbtn vv-editbtn--inline';
    editBtn.type = 'button';
    editBtn.textContent = '✎ Editar plano';
    editBtn.addEventListener('click', () => state.editor.open());
    const headerActions = document.querySelector('.vv-header__actions');
    (headerActions || uiRoot).appendChild(editBtn);
  }

  // ── Cerrar sesión (solo acceso independiente) ────────────────────
  // El embebido en `/panel` vive dentro de la sesión CRM: allí no se ofrece.
  if (mode !== 'embed') {
    const logoutBtn = document.createElement('button');
    logoutBtn.className = 'vv-btn vv-btn--ghost vv-logoutbtn';
    logoutBtn.type = 'button';
    logoutBtn.textContent = 'Salir';
    logoutBtn.title = 'Cerrar la sesión de este panel';
    logoutBtn.setAttribute('aria-label', 'Salir · cerrar sesión del panel del plano');
    logoutBtn.addEventListener('click', async () => {
      logoutBtn.disabled = true;
      try {
        await fetch('/__gate/logout', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
        });
      } catch (_) {
        /* aunque falle, se vuelve a la pantalla del patrón */
      }
      location.replace('/viavalentia');
    });
    const headerActions = document.querySelector('.vv-header__actions');
    (headerActions || uiRoot).appendChild(logoutBtn);
  }

  applyFilter('');
  wireKeyboard();
  wireDeepLink();
  wireBridge();

  const totalRooms = floors.reduce((acc, f) => acc + f.rooms.length, 0);

  window.__vv = {
    mode,
    role,
    canEdit,
    nav: VVNav,
    get floor() { return state.floor; },
    get selected() { return state.selected; },
    setFloor: (f, opts) => setFloor(f, opts),
    applyFilter: (f) => applyFilter(f),
    elevator: () => state.elevator,
    explore: () => state.explore,
    navUi: () => state.navUi,
    editor: () => state.editor,
    rig: () => state.rig,
    csrf,
    ready: true,
    scene: viewport.scene,
    camera: viewport.camera,
    THREE,
    rooms: (n) => (state.assets ? Object.values(state.assets).filter((a) => String(a.room.code).startsWith(String(n))).length : 0),
    totalRooms,
    floors: floors.map((f) => ({ floor: f.floor, center: f.center, rooms: f.rooms.length, atrium: !!f.atrium })),
    coverage: floors.flatMap((f) => VVGeometry.coverageReport(f).map((c) => Object.assign({ floor: f.floor }, c))),
    stats: () => viewport.stats(),
    visual: (code) => visualForCode(code),
    view: (code) => viewForCode(code),
    /** F149.4: qué sala ocupa un hueco y viceversa. */
    roomAt: (code) => assignmentForPosition(code),
    roomCodeFor,
    positionFor,
    applyState: (payload) => applySnapshot(payload),
    transport: () => state.live.transport(),
    interaction: () => state.interaction,
    replay: () => ({
      engine: state.replayEngine,
      panel: state.replayPanel,
      open: () => state.replayPanel && state.replayPanel.open(),
      exit: () => state.replayPanel && state.replayPanel.exit(),
    }),
    openMenu: (code) => {
      const roomCode = roomCodeFor(code);
      const position = positionFor(code);
      return state.interaction && state.interaction.openMenu(
        { code: roomCode, position: position !== roomCode ? position : null },
        null,
        visualForCode(roomCode) || { noDevices: false }
      );
    },
    openSheet: (code) => state.interaction && state.interaction.openSheet(roomCodeFor(code), roomIdFor(code)),
    // F149.2: misma ruta que un clic real (ficha + menú), sin coordenadas.
    openRoom: (code) => openRoomFromCode(code, null),
    // F149.6: vista normal (misma ruta que un clic en vacío o `Esc`).
    resetView: () => resetView(),
    openCamera: (slot) => openCameraAt(slot),
    select: (code) => {
      const position = positionFor(code);
      const plan = floors.find((f) => String(f.floor) === String(position).substring(0, 1)) || activePlan;
      const room = plan.rooms.find((r) => r.code === position);
      if (room) rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetY: 0.9 });
    },
    cameras: (floor) => state.camerasByFloor[floor || state.floor] || [],
    demo: () => ({
      enabled: state.demo.enabled,
      roomCode: state.demo.roomCode,
      view: state.demo.view,
      assignment: state.demo.assignment,
    }),
    transition: () => state.transition,
    pick: (x, y) => state.picking.pick({ clientX: x, clientY: y }),
    /**
     * Centro en píxeles de un objeto de la escena, relativo a la ventana.
     * Usa el rectángulo real del canvas (el escenario no ocupa toda la
     * ventana), que es lo que necesita cualquier prueba de clic.
     */
    screenPoint: (name) => {
      let found = null;
      viewport.scene.traverse((o) => {
        if (o.name !== name) return;
        let node = o;
        let visible = true;
        while (node) { if (node.visible === false) visible = false; node = node.parent; }
        if (visible) found = o;
      });
      if (!found) return null;
      const p = found.getWorldPosition(new THREE.Vector3());
      p.project(viewport.camera);
      const rect = viewport.renderer.domElement.getBoundingClientRect();
      return {
        x: rect.x + (p.x * 0.5 + 0.5) * rect.width,
        y: rect.y + (-p.y * 0.5 + 0.5) * rect.height,
      };
    },
    reducedMotion: prefersReduced,
  };
}

async function boot() {
  if (!VVGeometry || !VVRoomVisual) {
    setStatus('No se pudo cargar el motor de geometría.');
    return;
  }
  try {
    const layout = await fetchLayout();
    build(VVGeometry.build(layout.template), layout);
  } catch (err) {
    setStatus(err.message === 'layout_401'
      ? 'Sesión del plano no válida. Vuelve a entrar por /viavalentia.'
      : 'No se pudo cargar el plano.');
    window.__vv = { mode, ready: false, error: String(err) };
  }
}

boot();

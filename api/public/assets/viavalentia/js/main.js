/**
 * main.js — arranque del plano 3D «Vía Valentia» (F149).
 *
 * Fase 7: además de la maqueta estática, aplica el estado en vivo por SSE (con
 * respaldo por polling) usando exactamente las mismas reglas que `/dashboard`
 * (`VVRoomVisual` → `CroquisLogic` + `DashboardStates`).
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
import { createLiveClient } from './net/live.js';
import { createApi } from './net/api.js';
import { createPicking } from './scene/picking.js';
import { createSheet, createModal } from './ui/sheet.js';
import { createCameraPopup } from './ui/camera-popup.js';
import { createInteraction } from './ui/interaction.js';
import { createElevator } from './ui/elevator.js';
import { createNavUi } from './ui/nav-ui.js';
import { createNav } from './net/nav-bridge.js';
import { createEditor } from './editor/editor.js';

const VVGeometry = window.VVGeometry;
const VVRoomVisual = window.VVRoomVisual;
const VVCommands = window.VVCommands;
const VVNav = window.VVNav;
const VVDrafts = window.VVDrafts;
const mode = document.querySelector('meta[name="vv-mode"]')?.content || 'standalone';
const csrf = document.querySelector('meta[name="vv-csrf"]')?.content || '';
const statusEl = document.getElementById('vv-status');
const params = new URLSearchParams(location.search);
const layoutCode = params.get('layout') || 'viavalentia';

const state = {
  ready: false,
  mode,
  csrf,
  floor: Number(params.get('floor') || 2),
  floors: [],
  views: {},
  visuals: {},
  floorGroups: {},
  assets: {},
  viewport: null,
  rig: null,
  materials: null,
  navUi: null,
  elevator: null,
  selected: null,
  live: null,
  transport: 'idle',
  ticker: null,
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

/** Crea los objetos visuales por sala de la planta activa. */
function buildRoomAssets(plan, group, materials) {
  plan.rooms.forEach((room) => {
    const lantern = createRoomLantern(room, materials);
    group.add(lantern.group);

    const person = createMonigote(room);
    group.add(person.group);

    const leaf = group.children.find((c) => c.name === 'door-' + room.code);
    const roomLabel = group.children.find((c) => c.isCSS2DObject
      && c.userData && c.userData.room === room.code && c.userData.kind === 'room-label');
    if (leaf) {
      state.assets[room.code] = {
        room,
        lantern,
        person,
        roomLabel: roomLabel || null,
        door: createDoorController(leaf, { width: room.door.width, openAngleDeg: room.door.openAngle }),
        leaf,
      };
    } else {
      state.assets[room.code] = { room, lantern, person, roomLabel: roomLabel || null, door: null, leaf: null };
    }
  });
}

function applyRoom(view) {
  if (!view || !view.code) return;
  state.views[view.code] = view;
  if (!VVRoomVisual) return;
  const visual = VVRoomVisual.derive(view, Date.now());
  state.visuals[view.code] = visual;
  const asset = state.assets[view.code];
  if (!asset) return;
  asset.lantern.update(visual, Date.now());
  asset.person.set(visual.monigote.pos, visual.monigote.face, visual.monigote.opacity);
  asset.person.setVisible(visual.monigote.visible);
  if (asset.door) asset.door.setOpen(visual.door.open);
  if (asset.roomLabel) {
    const el = asset.roomLabel.element;
    if (el) {
      el.classList.toggle('vv-label--no-devices', Boolean(visual.noDevices));
      el.classList.toggle('vv-label--alert', Boolean(visual.flags && visual.flags.anomaly));
      el.classList.toggle('vv-label--occupied', Boolean(visual.flags && visual.flags.guestInside));
    }
  }
}

/** id interno de la sala a partir del código real (vista viva o layout). */
function roomIdFor(code) {
  const view = state.views[code];
  return (view && view.room_id) || state.roomIdByCode[code] || null;
}

function applySnapshot(payload) {
  if (!payload || !Array.isArray(payload.rooms)) return;
  payload.rooms.forEach(applyRoom);
  state.viewport.requestRender();
  const active = state.floors.find((f) => f.floor === state.floor);
  const total = state.floors.reduce((acc, f) => acc + f.rooms.length, 0);
  const inside = Object.values(state.views).filter((v) => v.stay && v.stay.guest_inside).length;
  setStatus(`Planta ${state.floor} · ${active ? active.rooms.length : 0} habitaciones · ${total} en el hotel · ${inside} dentro`);
}

function applyRooms(payload) {
  if (!payload || !Array.isArray(payload.changed)) return;
  payload.changed.forEach(applyRoom);
  state.viewport.requestRender();
}

/** Cambia de planta: oculta la anterior, prepara la nueva y reaplica estado. */
function setFloor(nextFloor) {
  const target = Number(nextFloor);
  if (!state.floorGroups[target] || target === state.floor) {
    state.navUi && state.navUi.setFloorActive(state.floor);
    return;
  }
  Object.keys(state.floorGroups).forEach((f) => {
    state.floorGroups[f].visible = Number(f) === target;
  });
  // Liberar los objetos de la planta anterior y construir los de la nueva.
  Object.keys(state.assets).forEach((code) => {
    const asset = state.assets[code];
    if (asset && asset.lantern) asset.lantern.dispose();
    if (asset && asset.person) asset.person.group.removeFromParent();
    delete state.assets[code];
  });
  state.assets = {};
  state.floor = target;
  const plan = state.floors.find((f) => f.floor === target);
  if (plan) buildRoomAssets(plan, state.floorGroups[target], state.materials);
  // Reaplica lo que ya conocemos de esas salas.
  Object.keys(state.views).forEach((code) => {
    if (String(code).startsWith(String(target))) applyRoom(state.views[code]);
  });
  const dims = plan.dimensions;
  state.rig.overview(dims);
  if (state.navUi) {
    state.navUi.setFloorActive(target);
    state.navUi.renderMinimap();
    // El árbol accesible y la búsqueda solo listan la planta activa.
    state.navUi.renderRoomsList();
  }
  applyFilter(state.navUi ? state.navUi.filter() : '');
  updateStatus();
  const url = new URL(location.href);
  url.searchParams.set('floor', String(target));
  history.replaceState({}, '', url);
  state.viewport.requestRender();
}

function updateStatus() {
  const active = state.floors.find((f) => f.floor === state.floor);
  const total = state.floors.reduce((acc, f) => acc + f.rooms.length, 0);
  const inside = Object.values(state.views).filter((v) => v.stay && v.stay.guest_inside).length;
  const alerts = Object.values(state.visuals).filter((v) => v.flags && (v.flags.anomaly || v.flags.stale)).length;
  setStatus(`Planta ${state.floor} · ${active ? active.rooms.length : 0} habitaciones · ${total} en el hotel · ${inside} dentro · ${alerts} alertas`);
}

/** Ticker ligero: solo mientras hay animaciones (parpadeo, anillos, cuentas). */
function startTicker() {
  if (state.ticker) return;
  const step = () => {
    const now = Date.now();
    let needMore = false;
    Object.keys(state.visuals).forEach((code) => {
      const v = state.visuals[code];
      const asset = state.assets[code];
      if (!v || !asset) return;
      if (v.light.unconfirmed || v.ring.kind === 'pending' || v.ring.kind === 'countdown' || v.countdown) {
        asset.lantern.update(v, now);
        needMore = true;
      }
    });
    if (needMore) {
      state.ticker = requestAnimationFrame(step);
    } else {
      state.ticker = null;
    }
    state.viewport.requestRender();
  };
  state.ticker = requestAnimationFrame(step);
}


/** Atenúa (no oculta) las salas que no cumplen el filtro. */
function applyFilter(filter) {
  const dimmed = new Set(VVNav.dimmedFor(Object.values(state.visuals), filter));
  Object.keys(state.assets).forEach((code) => {
    const asset = state.assets[code];
    if (!asset) return;
    const dim = dimmed.has(code);
    if (asset.lantern) {
      asset.lantern.shell.material.opacity = dim ? 0.12 : 0.42;
      asset.lantern.tag.element.classList.toggle('vv-dim', dim);
    }
    if (asset.roomLabel && asset.roomLabel.element) {
      asset.roomLabel.element.classList.toggle('vv-dim', dim);
    }
    if (asset.person) asset.person.setVisible(!dim && asset.person.isVisible());
  });
  state.viewport && state.viewport.requestRender();
}

/** Teclado: búsqueda, plantas, recorrido, menú y cierre. */
function wireKeyboard() {
  document.addEventListener('keydown', (ev) => {
    const tag = (ev.target && ev.target.tagName) || '';
    const typing = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT';

    if ((ev.key === 'k' || ev.key === 'K') && (ev.ctrlKey || ev.metaKey)) {
      ev.preventDefault();
      state.navUi.focusSearch();
      return;
    }
    if (ev.key === '/' && !typing) {
      ev.preventDefault();
      state.navUi.focusSearch();
      return;
    }
    if (ev.key === 'Escape') {
      state.interaction.closeMenu();
      return;
    }
    if (typing) return;

    if (ev.key === 'PageDown' || ev.key === 'PageUp') {
      ev.preventDefault();
      setFloor(VVNav.nextFloor(state.floor, ev.key === 'PageDown' ? 1 : -1));
      return;
    }
    if (ev.key === 'ArrowRight' || ev.key === 'ArrowLeft') {
      const rooms = (state.floors.find((f) => f.floor === state.floor) || { rooms: [] }).rooms;
      const order = VVNav.keyboardOrder(rooms);
      const next = VVNav.step(order, state.selected, ev.key === 'ArrowRight' ? 1 : -1);
      if (next) {
        state.selected = next;
        const room = rooms.find((r) => r.code === next);
        if (room) state.rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetX: 3, offsetY: 2.4, offsetZ: 4 });
      }
      return;
    }
    if (ev.key === 'Enter' && state.selected) {
      ev.preventDefault();
      state.interaction.setVisual(state.visuals[state.selected] || { noDevices: false });
      state.interaction.openMenu({ code: state.selected }, null, state.visuals[state.selected] || { noDevices: false });
      return;
    }
    if (['1', '2', '3', '4'].includes(ev.key) && state.selected) {
      const ids = ['unlock', 'light', 'info', 'occupations'];
      const id = ids[Number(ev.key) - 1];
      const hit = { code: state.selected };
      if (id === 'unlock') state.interaction.openMenu(hit, null, state.visuals[state.selected] || { noDevices: false });
      if (id === 'light') state.interaction.toggleLight(hit);
      if (id === 'info') state.interaction.openSheet(state.selected, roomIdFor(state.selected));
      if (id === 'occupations') state.interaction.openOccupations(roomIdFor(state.selected), state.selected);
    }
  });
}

/** Enlace profundo `?room=305&floor=3`. */
function wireDeepLink() {
  const link = VVNav.parseDeepLink(location.search);
  if (link.floor && link.floor !== state.floor) {
    setFloor(link.floor);
  }
  if (link.room) {
    const floor = Number(String(link.room).substring(0, 1));
    if (VVNav.FLOORS.indexOf(floor) !== -1 && floor !== state.floor) setFloor(floor);
    const plan = state.floors.find((f) => f.floor === floor);
    const room = plan && plan.rooms.find((r) => r.code === link.room);
    if (room) {
      state.selected = link.room;
      state.rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetX: 3, offsetY: 2.4, offsetZ: 4 });
    }
  }
}

/** Puente con el panel embebido. */
function wireBridge() {
  state.bridge = createNav({
    allowedOrigin: location.origin,
    onFocusRoom: (code) => {
      const floor = Number(String(code).substring(0, 1));
      if (VVNav.FLOORS.indexOf(floor) !== -1 && floor !== state.floor) setFloor(floor);
      const plan = state.floors.find((f) => f.floor === floor);
      const room = plan && plan.rooms.find((r) => r.code === code);
      if (room) {
        state.selected = code;
        state.rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetX: 3, offsetY: 2.4, offsetZ: 4 });
      }
      if (state.bridge) state.bridge.sendSelect(code);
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
  // Código real → id interno, disponible desde el primer render (antes de que
  // llegue el primer snapshot en vivo). Evita fichas vacías al hacer clic muy
  // pronto.
  state.roomIdByCode = {};
  (layout.assignments || []).forEach((a) => {
    if (a.kind === 'ROOM' && a.room_code && a.room_id) {
      state.roomIdByCode[a.room_code] = Number(a.room_id);
    }
  });

  floors.forEach((plan) => {
    const active = plan.floor === state.floor;
    // Los rótulos se crean en todas las plantas: el renderer CSS2D oculta los
    // de la planta que no está visible, así que al cambiar de piso aparecen
    // los suyos y desaparecen los anteriores.
    const group = buildFloor(plan, materials, { active, showLabels: true });
    group.position.y = (plan.floor - 2) * (plan.dimensions.floor_height || 3.3);
    group.visible = active;
    viewport.scene.add(group);
    state.floorGroups[plan.floor] = group;
    group.add(buildFurniture(plan, materials));
    group.add(buildCameras(plan));
    if (active) buildRoomAssets(plan, group, materials);
  });

  const activePlan = floors.find((f) => f.floor === state.floor) || floors[0];
  rig.overview(activePlan.dimensions);

  const debug = params.get('debug');
  if (debug && debug.startsWith('camera:')) {
    const slot = debug.split(':')[1];
    const cam = activePlan.cameras.find((c) => c.slot === slot);
    if (cam) rig.debugCamera(cam);
  }

  viewport.requestRender();
  state.ready = true;

  const totalRooms = floors.reduce((acc, f) => acc + f.rooms.length, 0);
  setStatus(`Planta ${state.floor} · ${activePlan.rooms.length} habitaciones · ${totalRooms} en el hotel`);

  // ── Estado en vivo ────────────────────────────────────────────────
  state.live = createLiveClient({
    layout: layoutCode,
    onSnapshot: applySnapshot,
    onRooms: applyRooms,
    onLayout: () => { fetchLayout().catch(() => {}); },
    onStatus: (s) => {
      if (s.transport) {
        state.transport = s.transport;
      }
    },
  });
  state.live.start();
  startTicker();

  // ── Interacción y control (fase 8) ───────────────────────────────
  const api = createApi({ csrf, mode });
  const sheet = createSheet(container);
  const modal = createModal(container);
  const cameraPopup = createCameraPopup(container);

  const interaction = createInteraction({
    api,
    commands: VVCommands,
    sheet,
    modal,
    cameraPopup,
    root: container,
    readOnly: mode === 'embed' && false,
    roomIdFor,
    viewFor: (code) => state.views[code] || null,
    visualFor: (code) => state.visuals[code] || null,
    capabilitiesFor: (code) => {
      const view = state.views[code];
      return view ? Object.assign({}, view.capabilities) : null;
    },
    onRoomAction: (action, data) => {
      // Luz optimista: se pinta el estado pedido como «pendiente» hasta que el
      // servidor confirme (o el SSE corrija).
      if (action === 'light' && data && data.state) {
        const visual = state.visuals[data.code];
        const asset = state.assets[data.code];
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
      // El SSE actualizará la escena; aquí solo se marca la ficha si está abierta.
      if (sheet.room() && sheet.room().code === code) {
        sheet.render(sheet.room(), status, { items: [] });
      }
    },
    toast: (text, kind) => interaction && interaction.showToast(text, kind),
  });
  state.interaction = interaction;
  state.sheet = sheet;

  createPicking(viewport.camera, viewport.renderer.domElement, viewport.scene, {
    onClick: (hit, event) => {
      if (hit.kind === 'elevator') {
        state.elevator.open();
        return;
      }
      if (hit.kind === 'camera') {
        interaction.openCamera(hit.slot, null);
        return;
      }
      if (hit.kind === 'room') {
        state.selected = hit.code;
        const view = state.views[hit.code];
        interaction.setVisual(state.visuals[hit.code] || { noDevices: false });
        // Un clic en la habitación abre su ficha completa (estado, reserva,
        // ocupación, cámaras y acciones); el menú en arco sigue disponible
        // desde la propia ficha y con el teclado.
        interaction.openSheet(hit.code, roomIdFor(hit.code));
      }
    },
  });

  // ── Navegación: ascensor, búsqueda, filtros, teclado y enlaces ────
  state.elevator = createElevator({
    root: container,
    currentFloor: () => state.floor,
    countsFor: () => VVNav.floorAlertCounts(Object.values(state.visuals)),
    onFloorChange: (f) => setFloor(f),
  });

  state.navUi = createNavUi({
    root: container,
    nav: VVNav,
    currentFloor: () => state.floor,
    getRooms: () => (state.floors.find((f) => f.floor === state.floor) || { rooms: [] }).rooms
      .map((r) => ({ code: r.code, wall: r.wall, t: r.t })),
    getVisuals: () => Object.values(state.visuals),
    onSelect: (code) => {
      const targetFloor = Number(String(code).substring(0, 1));
      if (VVNav.FLOORS.indexOf(targetFloor) !== -1 && targetFloor !== state.floor) {
        setFloor(targetFloor);
      }
      const plan = state.floors.find((f) => f.floor === Number(String(code).substring(0, 1)));
      const room = plan && plan.rooms.find((r) => r.code === code);
      if (room) {
        state.rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetX: 3, offsetY: 2.4, offsetZ: 4 });
        state.selected = code;
        interaction.openSheet(code, roomIdFor(code));
      }
    },
    onFilter: (filter) => applyFilter(filter),
    onFloor: (f) => setFloor(f),
  });

  // ── Editor de posiciones (fase 10) ───────────────────────────────
  if (VVDrafts) {
    state.editor = createEditor({
      root: container,
      api,
      drafts: VVDrafts,
      layoutCode,
      currentFloor: () => state.floor,
      toast: (t, k) => interaction.showToast(t, k),
      onPublished: () => {
        // La revisión cambia: la escena se recarga en el siguiente snapshot.
        state.live && state.live.forcePoll();
      },
    });
    const nav = state.navUi;
    const editBtn = document.createElement('button');
    editBtn.className = 'vv-btn vv-btn--ghost vv-editbtn';
    editBtn.textContent = '✎ Editar plano';
    editBtn.addEventListener('click', () => state.editor.open());
    container.appendChild(editBtn);
  }

  applyFilter('');
  wireKeyboard();
  wireDeepLink();
  wireBridge();

  window.__vv = {
    mode,
    nav: VVNav,
    get floor() { return state.floor; },
    get selected() { return state.selected; },
    setFloor,
    applyFilter: (f) => applyFilter(f),
    elevator: () => state.elevator,
    navUi: () => state.navUi,
    editor: () => state.editor,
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
    visual: (code) => state.visuals[code] || null,
    applyState: (payload) => applySnapshot(payload),
    transport: () => state.live.transport(),
    interaction: () => state.interaction,
    openMenu: (code) => state.interaction && state.interaction.openMenu({ code }, null, state.visuals[code] || { noDevices: false }),
    openSheet: (code) => state.interaction && state.interaction.openSheet(code, roomIdFor(code)),
    select: (code) => {
      const plan = floors.find((f) => String(f.floor) === String(code).substring(0, 1)) || activePlan;
      const room = plan.rooms.find((r) => r.code === code);
      if (room) rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetX: 3, offsetY: 2.4, offsetZ: 4 });
    },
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

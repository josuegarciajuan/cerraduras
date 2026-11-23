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

const VVGeometry = window.VVGeometry;
const VVRoomVisual = window.VVRoomVisual;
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
  assets: {},
  viewport: null,
  rig: null,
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
    if (leaf) {
      state.assets[room.code] = {
        room,
        lantern,
        person,
        door: createDoorController(leaf, { width: room.door.width, openAngleDeg: room.door.openAngle }),
        leaf,
      };
    } else {
      state.assets[room.code] = { room, lantern, person, door: null, leaf: null };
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

function build(floors, layout) {
  const container = document.getElementById('vv-stage');
  const materials = createMaterials();
  const viewport = createViewport(container);
  state.viewport = viewport;
  const rig = createRig(viewport.camera, viewport.renderer.domElement, viewport.requestRender);
  state.rig = rig;
  state.floors = floors;

  floors.forEach((plan) => {
    const active = plan.floor === state.floor;
    const group = buildFloor(plan, materials, { active, showLabels: active });
    group.position.y = (plan.floor - 2) * (plan.dimensions.floor_height || 3.3);
    group.visible = active;
    viewport.scene.add(group);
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

  window.__vv = {
    mode,
    csrf,
    ready: true,
    floor: state.floor,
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

/**
 * main.js — arranque del plano 3D «Vía Valentia» (F149).
 *
 * Fase 6: carga la plantilla desde el servidor, valida la geometría y construye
 * la maqueta estática de las tres plantas con su cámara orbital. El estado en
 * vivo llega en la fase 7.
 */
import * as THREE from 'three';
import { createMaterials } from './scene/materials.js';
import { buildFloor } from './scene/building.js';
import { buildFurniture } from './scene/furniture.js';
import { buildCameras } from './scene/camera-dome.js';
import { createViewport } from './scene/renderer.js';
import { createRig } from './scene/rig.js';

const VVGeometry = window.VVGeometry;
const mode = document.querySelector('meta[name="vv-mode"]')?.content || 'standalone';
const csrf = document.querySelector('meta[name="vv-csrf"]')?.content || '';
const statusEl = document.getElementById('vv-status');
const params = new URLSearchParams(location.search);

const state = {
  ready: false,
  mode,
  csrf,
  floor: Number(params.get('floor') || 2),
  template: null,
  assignments: null,
  viewport: null,
  rig: null,
  materials: null,
  floorGroups: {},
  coverage: [],
  stats: {},
};

function setStatus(text) {
  if (statusEl) statusEl.textContent = text;
}

async function fetchLayout() {
  const res = await fetch('/api/v1/map/layouts/viavalentia', {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
  if (!res.ok) {
    throw new Error('layout_' + res.status);
  }
  return res.json();
}

function build(floors, template) {
  const container = document.getElementById('vv-stage');
  const materials = createMaterials();
  state.materials = materials;
  const viewport = createViewport(container);
  state.viewport = viewport;
  const rig = createRig(viewport.camera, viewport.renderer.domElement, viewport.requestRender);
  state.rig = rig;

  floors.forEach((plan, index) => {
    const active = plan.floor === state.floor;
    const group = buildFloor(plan, materials, { active, showLabels: active });
    group.position.y = (plan.floor - 2) * (plan.dimensions.floor_height || 3.3);
    // Fase 6: solo la planta activa se dibuja. La transición entre plantas
    // (ascensor por el atrio) llega en la fase 9.
    group.visible = active;
    viewport.scene.add(group);
    group.add(buildFurniture(plan, materials));
    group.add(buildCameras(plan));

    const coverage = VVGeometry.coverageReport(plan);
    coverage.forEach((c) => state.coverage.push(Object.assign({ floor: plan.floor }, c)));
    state.floorGroups[plan.floor] = group;
  });

  const activePlan = floors.find((f) => f.floor === state.floor) || floors[0];
  rig.overview(activePlan.dimensions);

  const debug = params.get('debug');
  if (debug && debug.startsWith('camera:')) {
    const slot = debug.split(':')[1];
    const cam = activePlan.cameras.find((c) => c.slot === slot);
    if (cam) {
      rig.debugCamera(cam);
    }
  }

  viewport.requestRender();
  state.ready = true;

  const totalRooms = floors.reduce((acc, f) => acc + f.rooms.length, 0);
  setStatus(`Planta ${state.floor} · ${activePlan.rooms.length} habitaciones · ${totalRooms} en el hotel`);

  window.__vv = {
    mode,
    scene: viewport.scene,
    camera: viewport.camera,
    THREE,
    csrf,
    ready: true,
    floor: state.floor,
    rooms: (n) => (state.floorGroups[n] ? state.floorGroups[n].children.filter((c) => c.name && c.name.startsWith('door-')).length : 0),
    totalRooms,
    coverage: state.coverage,
    stats: () => viewport.stats(),
    floors: floors.map((f) => ({ floor: f.floor, center: f.center, rooms: f.rooms.length, atrium: !!f.atrium })),
    select: (code) => {
      const plan = floors.find((f) => f.floor === Number(String(code).substring(0, 1)) - 0) || activePlan;
      const room = plan.rooms.find((r) => r.code === code);
      if (room) rig.flyTo({ x: room.door.x, z: room.door.z }, { offsetX: 3, offsetY: 2.4, offsetZ: 4 });
    },
  };
}

async function boot() {
  if (!VVGeometry) {
    setStatus('No se pudo cargar el motor de geometría.');
    return;
  }
  try {
    const layout = await fetchLayout();
    state.template = layout.template;
    state.assignments = layout.assignments;
    const errors = VVGeometry ? [] : [];
    const floors = VVGeometry.build(layout.template);
    if (errors.length) {
      setStatus('La plantilla tiene errores.');
      return;
    }
    build(floors, layout.template);
  } catch (err) {
    setStatus(err.message === 'layout_401'
      ? 'Sesión del plano no válida. Vuelve a entrar por /viavalentia.'
      : 'No se pudo cargar el plano.');
    window.__vv = { mode, ready: false, error: String(err) };
  }
}

boot();

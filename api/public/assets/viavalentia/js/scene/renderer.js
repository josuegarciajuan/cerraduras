/**
 * renderer.js — renderer, escena, cámara y luces del plano (F149 / RF-585, F149.1 / RF-588).
 *
 * - **Canvas transparente**: la fotografía corporativa vive en CSS y se ve bajo
 *   la maqueta (sin fondo opaco que la tape).
 * - Render **bajo demanda** (`requestRender`), no en bucle continuo.
 * - DPR limitado a 1,5 y calidad adaptativa (si el frame es lento se quita el
 *   antialias fino y baja el DPR).
 * - Pausa automática cuando la pestaña está oculta.
 */
import * as THREE from 'three';
import { CSS2DRenderer } from 'three/addons/renderers/CSS2DRenderer.js';

// Se conserva el nombre por compatibilidad con el rig anterior.
export const LIMITS = { minPolar: 40, maxPolar: 40, minDistance: 27, maxDistance: 58 };

export function createViewport(container) {
  const scene = new THREE.Scene();
  scene.background = null; // la fachada es CSS

  const renderer = new THREE.WebGLRenderer({
    antialias: true,
    alpha: true,
    premultipliedAlpha: true,
    powerPreference: 'high-performance',
  });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
  renderer.setClearColor(0x000000, 0);
  renderer.shadowMap.enabled = false; // maqueta de arquitecto: luz plana y legible
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  container.appendChild(renderer.domElement);

  const labelRenderer = new CSS2DRenderer();
  labelRenderer.domElement.style.position = 'absolute';
  labelRenderer.domElement.style.top = '0';
  labelRenderer.domElement.style.left = '0';
  labelRenderer.domElement.style.pointerEvents = 'none';
  container.appendChild(labelRenderer.domElement);

  const camera = new THREE.PerspectiveCamera(45, 1, 0.1, 400);
  camera.position.set(40, 34, 46);
  camera.lookAt(14, 0, 7);

  // Luz de estudio cálida: ambiente de piedra + direccional suave.
  const hemi = new THREE.HemisphereLight(0xfff8ea, 0x8a7f70, 1.75);
  scene.add(hemi);
  const dir = new THREE.DirectionalLight(0xfff5e8, 1.15);
  dir.position.set(-18, 40, -12);
  scene.add(dir);
  const fill = new THREE.DirectionalLight(0xdfe7f2, 0.45);
  fill.position.set(26, 18, 30);
  scene.add(fill);

  let pending = false;
  let frameMs = 16;
  let slowFrames = 0;
  let quality = 'high';

  function resize() {
    const width = container.clientWidth || 1;
    const height = container.clientHeight || 1;
    renderer.setSize(width, height, false);
    labelRenderer.setSize(width, height);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
    requestRender();
  }

  function renderFrame() {
    pending = false;
    const t0 = performance.now();
    renderer.render(scene, camera);
    labelRenderer.render(scene, camera);
    const dt = performance.now() - t0;
    frameMs = frameMs * 0.8 + dt * 0.2;
    if (frameMs > 22) {
      slowFrames += 1;
      if (slowFrames > 12 && quality === 'high') {
        // Calidad adaptativa: menor DPR y antialias fuera de la ecuación.
        quality = 'low';
        renderer.setPixelRatio(1);
        resize();
      }
    } else if (frameMs < 12) {
      slowFrames = 0;
    }
  }

  function requestRender() {
    if (pending) return;
    pending = true;
    requestAnimationFrame(renderFrame);
  }

  const ro = new ResizeObserver(resize);
  ro.observe(container);
  window.addEventListener('resize', resize);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) requestRender();
  });

  resize();

  return {
    scene,
    camera,
    renderer,
    labelRenderer,
    requestRender,
    resize,
    aspect: () => (Number(camera.aspect) > 0 ? Number(camera.aspect) : 1),
    stats: () => ({
      calls: renderer.info.render.calls,
      triangles: renderer.info.render.triangles,
      frameMs: Math.round(frameMs * 10) / 10,
      quality,
      alpha: renderer.getClearAlpha(),
      background: scene.background,
    }),
  };
}

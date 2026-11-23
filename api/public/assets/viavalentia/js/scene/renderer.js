/**
 * renderer.js — renderer, escena, cámara y luces del plano (F149 / RF-585).
 *
 * - Render **bajo demanda** (`requestRender`), no en bucle continuo.
 * - DPR limitado a 1,5 y calidad adaptativa (si el frame es lento se quitan
 *   sombras y AO).
 * - Pausa automática cuando la pestaña está oculta.
 */
import * as THREE from 'three';
import { CSS2DRenderer } from 'three/addons/renderers/CSS2DRenderer.js';

export const LIMITS = { minPolar: 12, maxPolar: 82, minDistance: 4, maxDistance: 90 };

export function createViewport(container) {
  const scene = new THREE.Scene();
  scene.background = new THREE.Color(0x0b1220);

  const renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
  renderer.shadowMap.enabled = false; // Fase 6: sin sombras, la maqueta se lee mejor
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;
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

  // Luces de estudio: una direccional con sombras y ambiente suave.
  const hemi = new THREE.HemisphereLight(0xffffff, 0x2a3446, 1.7);
  scene.add(hemi);
  const dir = new THREE.DirectionalLight(0xffffff, 1.1);
  dir.position.set(-18, 40, -12);
  dir.castShadow = true;
  dir.shadow.mapSize.set(1024, 1024);
  dir.shadow.camera.left = -30;
  dir.shadow.camera.right = 30;
  dir.shadow.camera.top = 30;
  dir.shadow.camera.bottom = -30;
  scene.add(dir);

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
    if (frameMs > 20) {
      slowFrames += 1;
      if (slowFrames > 12 && quality === 'high') {
        // Calidad adaptativa: fuera sombras y menor DPR.
        quality = 'low';
        renderer.shadowMap.enabled = false;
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
    stats: () => ({
      calls: renderer.info.render.calls,
      triangles: renderer.info.render.triangles,
      frameMs: Math.round(frameMs * 10) / 10,
      quality,
    }),
  };
}

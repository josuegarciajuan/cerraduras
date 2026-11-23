/**
 * camera-popup.js — directo MJPEG de una cámara (F149 / RF-579).
 *
 * La imagen la sirve `cameras-live.js` con `?hc=<hotel_camera_id>`; al cerrar el
 * emergente se elimina el `<img>` y el proceso de ffmpeg se apaga solo.
 */
export function createCameraPopup(root) {
  const el = document.createElement('div');
  el.className = 'vv-camera-popup';
  el.setAttribute('role', 'dialog');
  el.setAttribute('aria-label', 'Directo de cámara');
  el.setAttribute('aria-hidden', 'true');
  root.appendChild(el);

  function show(cameraId, label) {
    el.innerHTML = `
      <div class="vv-camera-popup__head">
        <strong>${label || ('Cámara ' + cameraId)}</strong>
        <button class="vv-btn vv-btn--icon" data-close aria-label="Cerrar directo">✕</button>
      </div>
      <div class="vv-camera-popup__body">
        <img alt="Directo de la cámara ${cameraId}" src="/almacen-live?hc=${encodeURIComponent(cameraId)}">
        <p class="vv-muted vv-camera-popup__hint">Si no hay señal, la cámara está apagada o inaccesible.</p>
      </div>`;
    el.classList.add('vv-camera-popup--open');
    el.setAttribute('aria-hidden', 'false');
    el.querySelector('[data-close]').addEventListener('click', hide);
    const img = el.querySelector('img');
    img.addEventListener('error', () => {
      img.classList.add('vv-camera-popup__offline');
    });
  }

  function hide() {
    // Quitar el <img> corta el MJPEG inmediatamente.
    const img = el.querySelector('img');
    if (img) img.src = '';
    el.innerHTML = '';
    el.classList.remove('vv-camera-popup--open');
    el.setAttribute('aria-hidden', 'true');
  }

  return { el, show, hide, isOpen: () => el.classList.contains('vv-camera-popup--open') };
}

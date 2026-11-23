/**
 * camera-popup.js — directo MJPEG de una cámara (F149 / RF-579 · F149.1 / RF-594).
 *
 * La imagen la sirve `cameras-live.js` con `?hc=<hotel_camera_id>`; al cerrar el
 * emergente se elimina el `<img>` y el proceso de ffmpeg se apaga solo.
 *
 * Acepta un objeto de cámara resuelto (`VVCameraMap.resolve`) o, por
 * compatibilidad, un id escalar. Sin `hotel_camera_id` **no** abre ningún
 * stream: muestra que el canal no está vinculado.
 */
export function createCameraPopup(root) {
  const el = document.createElement('div');
  el.className = 'vv-camera-popup';
  el.setAttribute('role', 'dialog');
  el.setAttribute('aria-modal', 'true');
  el.setAttribute('aria-label', 'Directo de cámara');
  el.setAttribute('aria-hidden', 'true');
  root.appendChild(el);

  let opener = null;

  function normalize(first, label) {
    if (first && typeof first === 'object') return first;
    const id = first === null || first === undefined || first === '' ? null : first;
    return {
      cameraId: id,
      assigned: id !== null,
      channelLabel: label || null,
      slot: null,
      floor: null,
    };
  }

  function show(first, label) {
    const cam = normalize(first, label);
    opener = document.activeElement;
    const hasId = cam.cameraId !== null && cam.cameraId !== undefined && cam.cameraId !== '';
    const channel = cam.channelLabel || (cam.channelNumber ? 'CH ' + cam.channelNumber : null);
    const place = [channel || 'Cámara', cam.floor ? 'Planta ' + cam.floor : null, cam.slot || null]
      .filter(Boolean).join(' · ');
    const meta = cam.assigned === false || !hasId
      ? 'Canal sin cámara vinculada'
      : place;

    const body = hasId
      ? `<img alt="Directo de la cámara ${escapeAttr(meta)}" src="/almacen-live?hc=${encodeURIComponent(cam.cameraId)}">`
      : `<div class="vv-camera-popup__empty">${escapeHtml(meta)}<br><span class="vv-camera-popup__meta">Asigna una cámara del hotel a esta posición para ver el directo.</span></div>`;

    el.innerHTML = `
      <div class="vv-camera-popup__card">
        <div class="vv-camera-popup__head">
          <div>
            <strong>${escapeHtml(place || 'Cámara')}</strong>
            <div class="vv-camera-popup__meta">${escapeHtml(meta)}</div>
          </div>
          <button class="vv-btn vv-btn--icon" data-close aria-label="Cerrar directo">✕</button>
        </div>
        <div class="vv-camera-popup__body">${body}</div>
        <p class="vv-muted vv-camera-popup__hint">Si no hay señal, la cámara está apagada, deshabilitada o inaccesible.</p>
      </div>`;

    el.classList.add('vv-camera-popup--open');
    el.setAttribute('aria-hidden', 'false');

    const closeBtn = el.querySelector('[data-close]');
    if (closeBtn) closeBtn.focus({ preventScroll: true });
    el.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', hide));
    const img = el.querySelector('img');
    if (img) {
      img.addEventListener('error', () => img.classList.add('vv-camera-popup__offline'));
    }
    document.addEventListener('keydown', onKey);
    el.addEventListener('pointerdown', onBackdrop);
  }

  function onKey(ev) {
    if (ev.key === 'Escape') {
      ev.preventDefault();
      hide();
    }
  }

  function onBackdrop(ev) {
    if (ev.target === el) hide();
  }

  function hide() {
    // Quitar el <img> corta el MJPEG inmediatamente.
    const img = el.querySelector('img');
    if (img) img.src = '';
    el.innerHTML = '';
    el.classList.remove('vv-camera-popup--open');
    el.setAttribute('aria-hidden', 'true');
    document.removeEventListener('keydown', onKey);
    el.removeEventListener('pointerdown', onBackdrop);
    if (opener && typeof opener.focus === 'function') {
      try { opener.focus({ preventScroll: true }); } catch (e) { /* el nodo pudo desaparecer */ }
    }
    opener = null;
  }

  function escapeHtml(value) {
    return String(value === null || value === undefined ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function escapeAttr(value) {
    return escapeHtml(value).replace(/"/g, '&quot;');
  }

  return { el, show, hide, isOpen: () => el.classList.contains('vv-camera-popup--open') };
}

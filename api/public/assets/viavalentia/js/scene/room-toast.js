/**
 * room-toast.js — avisos flotantes sobre la habitación (F178).
 *
 * Cada cambio que llega por SSE se compara con la vista anterior
 * (`model/room-events.js`) y se muestra como una burbuja anclada sobre el
 * techo: sube, se queda ~4 s y se desvanece. Máximo 3 por habitación y los
 * repetidos dentro de 2 s se agrupan.
 */

const MAX_TOASTS = 3;
const DEDUPE_MS = 2000;
const LIFE_MS = 4200;

export function createRoomToasts(options) {
  const opts = options || {};
  const root = document.createElement('div');
  root.className = 'vv-room-toasts';

  const stack = [];
  const recent = new Map();

  function prune() {
    const now = Date.now();
    for (let i = stack.length - 1; i >= 0; i--) {
      if (stack[i].until <= now) {
        if (stack[i].el.parentNode) stack[i].el.parentNode.removeChild(stack[i].el);
        stack.splice(i, 1);
      }
    }
  }

  function push(evt) {
    if (!evt || opts.enabled === false) return;
    const now = Date.now();
    const key = evt.type + ':' + (evt.text || '');
    const last = recent.get(key);
    if (last && now - last < DEDUPE_MS) return;
    recent.set(key, now);

    prune();
    const el = document.createElement('div');
    el.className = 'vv-room-toast' + (evt.tone ? ' vv-room-toast--' + evt.tone : '');
    el.innerHTML = `<span class="vv-room-toast__icon" aria-hidden="true">${evt.icon || '•'}</span>`
      + `<span class="vv-room-toast__text"></span>`;
    el.querySelector('.vv-room-toast__text').textContent = evt.text || '';
    root.appendChild(el);
    // Reflow explícito: garantiza que la transición se vea (rAF podía no
    // ejecutarse si la pestaña estaba ocupada y el aviso se quedaba invisible).
    void el.offsetWidth;
    el.classList.add('vv-room-toast--in');

    stack.push({ el, until: now + LIFE_MS });
    while (stack.length > MAX_TOASTS) {
      const old = stack.shift();
      if (old.el.parentNode) old.el.parentNode.removeChild(old.el);
    }
  }

  function tick() {
    prune();
  }

  function clear() {
    stack.splice(0).forEach((t) => {
      if (t.el.parentNode) t.el.parentNode.removeChild(t.el);
    });
    recent.clear();
  }

  return { element: root, push, tick, clear, hasPending: () => stack.length > 0 };
}

/**
 * elevator.js — cambio de planta como un viaje en ascensor (F149 / RF-580).
 *
 * Secuencia: se pulsan las puertas del núcleo → botonera con alertas por planta
 * → la cabina «viaja» por el atrio (la cámara baja/sube y las plantas se
 * desvanecen) → se abre la planta destino. Se puede saltar con Esc o con otro
 * clic, y con `prefers-reduced-motion` es un fundido de 200 ms.
 */
export function createElevator(deps) {
  const root = deps.root;
  const onFloorChange = deps.onFloorChange || (() => {});
  const countsFor = deps.countsFor || (() => ({}));
  const currentFloor = deps.currentFloor || (() => 2);

  const el = document.createElement('div');
  el.className = 'vv-elevator';
  el.setAttribute('aria-hidden', 'true');
  root.appendChild(el);

  const reduced = typeof matchMedia === 'function'
    && matchMedia('(prefers-reduced-motion: reduce)').matches;

  let busy = false;

  function open() {
    const counts = countsFor();
    el.innerHTML = `
      <div class="vv-elevator__panel" role="dialog" aria-modal="true" aria-label="Elegir planta">
        <p class="vv-elevator__title">Ascensor</p>
        <div class="vv-elevator__buttons">
          ${[2, 3, 4].map((f) => `
            <button class="vv-elevator__btn ${f === currentFloor() ? 'is-current' : ''}"
                    data-floor="${f}"
                    aria-label="Planta ${f}${counts[f] ? ', ' + counts[f] + ' alertas' : ''}">
              <span class="vv-elevator__digit">${f}</span>
              ${counts[f] ? `<span class="vv-elevator__badge">${counts[f]}</span>` : ''}
            </button>`).join('')}
        </div>
        <button class="vv-btn vv-btn--ghost" data-cancel>Cancelar (Esc)</button>
      </div>`;
    el.classList.add('vv-elevator--open');
    el.setAttribute('aria-hidden', 'false');
    el.querySelectorAll('[data-floor]').forEach((btn) => {
      btn.addEventListener('click', () => travel(Number(btn.dataset.floor)));
    });
    el.querySelector('[data-cancel]').addEventListener('click', close);
    document.addEventListener('keydown', onKey);
    const first = el.querySelector('[data-floor]:not(.is-current)') || el.querySelector('[data-floor]');
    if (first) first.focus();
  }

  function onKey(ev) {
    if (ev.key === 'Escape') {
      ev.preventDefault();
      if (busy) skip();
      else close();
    }
  }

  function close() {
    el.classList.remove('vv-elevator--open');
    el.setAttribute('aria-hidden', 'true');
    el.innerHTML = '';
    document.removeEventListener('keydown', onKey);
  }

  let skip = () => {};

  function travel(target) {
    if (busy || target === currentFloor()) {
      close();
      return;
    }
    busy = true;
    const from = currentFloor();
    const up = target > from;
    el.innerHTML = `
      <div class="vv-elevator__cabin" role="status" aria-live="polite">
        <div class="vv-elevator__display">${from}</div>
        <p class="vv-elevator__hint">${up ? 'Subiendo' : 'Bajando'} a la planta ${target}…</p>
        <p class="vv-elevator__skip">Esc para saltar</p>
      </div>`;
    el.classList.add('vv-elevator--travelling', up ? 'is-up' : 'is-down');

    let done = false;
    const finish = () => {
      if (done) return;
      done = true;
      busy = false;
      el.classList.remove('vv-elevator--travelling', 'is-up', 'is-down');
      close();
      onFloorChange(target);
    };
    skip = finish;
    el.addEventListener('click', finish, { once: true });

    // El display cuenta las plantas intermedias y luego llega a la destino.
    const steps = Math.abs(target - from);
    const stepMs = reduced ? 70 : 520;
    let i = 0;
    const tick = () => {
      if (done) return;
      i++;
      const shown = up ? from + i : from - i;
      const display = el.querySelector('.vv-elevator__display');
      if (display) display.textContent = String(Math.min(4, Math.max(2, shown)));
      if (i >= steps) {
        setTimeout(finish, reduced ? 120 : 260);
        return;
      }
      setTimeout(tick, stepMs);
    };
    setTimeout(tick, stepMs);
  }

  return {
    open,
    close,
    travel,
    isBusy: () => busy,
    reducedMotion: () => reduced,
  };
}

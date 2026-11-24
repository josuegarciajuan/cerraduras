/**
 * elevator.js — viaje en ascensor boutique (F149 / RF-580 · F149.1 / RF-592).
 *
 * Secuencia cinematográfica:
 *   1. se abre la cabina (puertas correderas),
 *   2. se pulsa una planta y las puertas se cierran,
 *   3. el plano viaja en vertical (lo hace `onFloorChange` → transición),
 *   4. la cabina «llega» con un destello cálido,
 *   5. las puertas se abren sobre la planta nueva.
 *
 * `Esc` salta las esperas decorativas pero **no** cancela el viaje: la planta
 * destino siempre queda aplicada y el estado se normaliza. Con
 * `prefers-reduced-motion` las puertas se funden en 120 ms y no hay banda.
 */
const FLOORS = [2, 3, 4];

export function createElevator(deps) {
  const root = deps.root;
  const onFloorChange = deps.onFloorChange || (() => Promise.resolve());
  const countsFor = deps.countsFor || (() => ({}));
  const currentFloor = deps.currentFloor || (() => 2);
  const stage = deps.stage || null;

  const el = document.createElement('div');
  el.className = 'vv-elevator';
  el.setAttribute('aria-hidden', 'true');
  root.appendChild(el);

  const media = typeof matchMedia === 'function' ? matchMedia('(prefers-reduced-motion: reduce)') : null;
  const reduced = () => Boolean(media && media.matches);

  let busy = false;
  let skipRequested = false;
  let pending = [];

  function timings() {
    return reduced()
      ? { doors: 120, hold: 60, arrival: 80, after: 80 }
      : { doors: 420, hold: 180, arrival: 200, after: 360 };
  }

  function delay(ms) {
    return new Promise((resolve) => {
      if (skipRequested || ms <= 0) {
        resolve();
        return;
      }
      let done = false;
      const finish = () => {
        if (done) return;
        done = true;
        pending = pending.filter((fn) => fn !== finish);
        resolve();
      };
      pending.push(finish);
      setTimeout(finish, ms);
    });
  }

  function releaseAll() {
    const list = pending.slice();
    pending = [];
    list.forEach((fn) => fn());
  }

  function marker(floor) {
    // F149.2: la planta baja se rotula «2» (así se llama en el hotel).
    const label = String(floor);
    el.querySelectorAll('[data-cabin-floor]').forEach((n) => { n.textContent = label; });
  }

  function renderCell() {
    const counts = countsFor();
    const current = currentFloor();
    el.innerHTML = `
      <div class="vv-elevator__cabin">
        <div class="vv-elevator__shell">
          <div class="vv-elevator__ceiling"></div>
          <div class="vv-elevator__wall vv-elevator__wall--left"></div>
          <div class="vv-elevator__wall vv-elevator__wall--right"></div>
          <div class="vv-elevator__mirror"></div>
          <div class="vv-elevator__lights"></div>
          <div class="vv-elevator__floor-label" data-cabin-floor>${current}</div>
          <div class="vv-elevator__band"></div>
          <div class="vv-elevator__arrival"></div>
          <div class="vv-elevator__doors">
            <i class="vv-elevator__door vv-elevator__door--left"></i>
            <i class="vv-elevator__door vv-elevator__door--right"></i>
          </div>
        </div>

        <div class="vv-elevator__panel" role="dialog" aria-modal="true" aria-label="Elegir planta">
          <p class="vv-elevator__title">Ascensor</p>
          <p class="vv-elevator__sub">Selecciona la planta</p>
          <div class="vv-elevator__display-row">
            <span class="vv-elevator__direction" data-direction aria-hidden="true">•</span>
            <span class="vv-elevator__display" data-display-floor aria-live="polite">${current}</span>
          </div>
          <div class="vv-elevator__buttons">
            ${FLOORS.map((f) => `
              <button class="vv-elevator__btn ${f === current ? 'is-current' : ''}"
                      type="button"
                      data-floor="${f}"
                      aria-label="Planta ${f}${counts[f] ? ', ' + counts[f] + ' alertas' : ''}">
                <span class="vv-elevator__digit">${f}</span>
                ${counts[f] ? `<span class="vv-elevator__badge">${counts[f]}</span>` : ''}
              </button>`).join('')}
          </div>
          <p class="vv-elevator__hint" data-hint>Viaje entre plantas del hotel</p>
          <button class="vv-btn vv-btn--ghost" type="button" data-cancel>Cancelar (Esc)</button>
        </div>
      </div>`;
  }

  function open() {
    if (busy) return;
    renderCell();
    el.classList.add('vv-elevator--open');
    el.setAttribute('aria-hidden', 'false');
    el.querySelectorAll('[data-floor]').forEach((btn) => {
      btn.addEventListener('click', () => travel(Number(btn.dataset.floor)));
    });
    el.querySelector('[data-cancel]').addEventListener('click', close);
    document.addEventListener('keydown', onKey);
    // Las puertas se abren al entrar en la cabina.
    requestAnimationFrame(() => el.classList.add('vv-elevator--doors-open'));
    const first = el.querySelector('[data-floor]:not(.is-current)') || el.querySelector('[data-floor]');
    if (first) first.focus({ preventScroll: true });
  }

  function onKey(ev) {
    if (ev.key !== 'Escape') return;
    ev.preventDefault();
    if (busy) {
      skipRequested = true;
      releaseAll();
      return;
    }
    close();
  }

  function close() {
    el.classList.remove('vv-elevator--open', 'vv-elevator--doors-open', 'vv-elevator--travelling',
      'vv-elevator--arrived', 'is-up', 'is-down');
    el.setAttribute('aria-hidden', 'true');
    el.innerHTML = '';
    document.removeEventListener('keydown', onKey);
    if (stage && typeof stage.focus === 'function') stage.focus({ preventScroll: true });
  }

  /** Cuenta plantas intermedias en el display mientras dura el viaje. */
  function startDisplay(target, from) {
    const up = target > from;
    const display = () => el.querySelector('[data-display-floor]');
    const direction = () => el.querySelector('[data-direction]');
    if (direction()) direction().textContent = up ? '▲' : '▼';
    const total = Math.abs(target - from);
    if (total <= 1) return;
    let step = 0;
    const tick = () => {
      if (!busy || skipRequested) return;
      step += 1;
      const shown = up ? from + step : from - step;
      const node = display();
      if (node) node.textContent = String(Math.min(4, Math.max(2, shown)));
      marker(Math.min(4, Math.max(2, shown)));
      if (step < total) setTimeout(tick, reduced() ? 90 : 520);
    };
    setTimeout(tick, reduced() ? 90 : 520);
  }

  async function travel(target) {
    if (busy || !FLOORS.includes(Number(target))) return;
    const from = currentFloor();
    if (Number(target) === from) {
      close();
      return;
    }
    busy = true;
    skipRequested = false;
    const t = timings();

    const pressed = el.querySelector(`[data-floor="${target}"]`);
    if (pressed) pressed.classList.add('is-pressed');
    const hint = el.querySelector('[data-hint]');
    if (hint) hint.textContent = `${target > from ? 'Subiendo' : 'Bajando'} a la planta ${target}…`;

    // 1. Puertas cerradas.
    el.classList.remove('vv-elevator--doors-open');
    await delay(t.doors);

    // 2. Viaje: el plano se mueve en vertical.
    el.classList.add('vv-elevator--travelling', target > from ? 'is-up' : 'is-down');
    startDisplay(Number(target), from);
    try {
      await Promise.resolve(onFloorChange(Number(target)));
    } finally {
      // 3. Llegada: display y destello.
      el.classList.remove('vv-elevator--travelling', 'is-up', 'is-down');
      const node = el.querySelector('[data-display-floor]');
      if (node) node.textContent = String(target);
      const dir = el.querySelector('[data-direction]');
      if (dir) dir.textContent = '•';
      marker(Number(target));
      el.classList.add('vv-elevator--arrived');
      await delay(t.arrival);
      // 4. Puertas abiertas sobre la planta nueva.
      el.classList.add('vv-elevator--doors-open');
      el.classList.remove('vv-elevator--arrived');
      await delay(t.after);
      busy = false;
      skipRequested = false;
      close();
    }
  }

  return {
    open,
    close,
    travel,
    isBusy: () => busy,
    reducedMotion: () => reduced(),
    el,
  };
}

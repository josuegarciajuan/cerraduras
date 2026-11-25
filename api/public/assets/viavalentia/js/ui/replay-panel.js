/**
 * replay-panel.js — F178: interfaz del modo Reproducir.
 *
 * Dos piezas:
 *   1. **Diálogo de arranque**: hora de inicio, atajos (última hora, hoy, ayer)
 *      y velocidad (x1…x100).
 *   2. **Barra de cine**: reloj grande, indicador «● REPETICIÓN xN», play/pausa,
 *      línea de tiempo con histograma de eventos, contadores en vivo y salida.
 *
 * El motor (`replay/replay-engine.js`) solo mueve el reloj; este módulo pinta.
 */
import { SPEEDS, isoAt } from '../replay/replay-engine.js';

function clockText(ms) {
  const d = new Date(ms);
  const days = ['DOM', 'LUN', 'MAR', 'MIÉ', 'JUE', 'VIE', 'SÁB'];
  const pad = (n) => String(n).padStart(2, '0');
  return `${days[d.getUTCDay()]} ${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}:${pad(d.getUTCSeconds())}`;
}

function toLocalInput(ms) {
  const d = new Date(ms);
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function escHtml(v) {
  return String(v === null || v === undefined ? '' : v)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

export function createReplayPanel(deps) {
  const opts = deps || {};
  const root = opts.root;
  const engine = opts.engine;
  const onStart = opts.onStart || (() => {});
  const onExit = opts.onExit || (() => {});
  const onSpeed = opts.onSpeed || (() => {});

  let setupEl = null;
  let barEl = null;
  let summaryEl = null;
  let currentSpeed = 8;
  let range = { from: 0, to: 0 };
  let lastPayload = null;
  let lastClock = 0;

  function closeSetup() {
    if (setupEl) {
      setupEl.remove();
      setupEl = null;
    }
  }

  /** Diálogo de arranque. */
  function open() {
    if (setupEl) return;
    closeSummary();
    const defaultFrom = Date.now() - 60 * 60 * 1000;
    setupEl = document.createElement('div');
    setupEl.className = 'vv-replay-setup';
    setupEl.setAttribute('role', 'dialog');
    setupEl.setAttribute('aria-modal', 'true');
    setupEl.setAttribute('aria-label', 'Reproducir el día');
    setupEl.innerHTML = `
      <div class="vv-replay-setup__backdrop" data-close></div>
      <div class="vv-replay-setup__panel">
        <header class="vv-replay-setup__head">
          <h2>▶ Reproducir</h2>
          <button class="vv-btn vv-btn--icon" data-close aria-label="Cerrar">✕</button>
        </header>
        <p class="vv-replay-setup__hint">Elige desde cuándo y a qué velocidad. Se verá lo que pasó en el hotel, habitación a habitación.</p>
        <label class="vv-replay-setup__field">
          <span>Hora de inicio</span>
          <input type="datetime-local" data-from value="${toLocalInput(defaultFrom)}" />
        </label>
        <div class="vv-replay-setup__quick">
          <button type="button" class="vv-btn vv-btn--ghost" data-quick="3600000">Última hora</button>
          <button type="button" class="vv-btn vv-btn--ghost" data-quick="today">Hoy desde las 00:00</button>
          <button type="button" class="vv-btn vv-btn--ghost" data-quick="yesterday">Ayer</button>
        </div>
        <div class="vv-replay-setup__field">
          <span>Velocidad</span>
          <div class="vv-replay-speeds" role="group" aria-label="Velocidad">
            ${SPEEDS.map((s) => `<button type="button" class="vv-replay-speed${s === currentSpeed ? ' is-active' : ''}" data-speed="${s}">x${s}</button>`).join('')}
          </div>
        </div>
        <p class="vv-replay-setup__warn" data-warn hidden></p>
        <div class="vv-replay-setup__actions">
          <button type="button" class="vv-btn" data-close>Cancelar</button>
          <button type="button" class="vv-btn vv-btn--primary" data-play>▶ Reproducir</button>
        </div>
      </div>`;
    root.appendChild(setupEl);

    const input = setupEl.querySelector('[data-from]');
    setupEl.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', closeSetup));
    setupEl.querySelectorAll('[data-speed]').forEach((b) => {
      b.addEventListener('click', () => {
        currentSpeed = Number(b.dataset.speed);
        setupEl.querySelectorAll('[data-speed]').forEach((x) => x.classList.toggle('is-active', x === b));
        engine.setSpeed(currentSpeed);
        onSpeed(currentSpeed);
      });
    });
    setupEl.querySelectorAll('[data-quick]').forEach((b) => {
      b.addEventListener('click', () => {
        const q = b.dataset.quick;
        let from = Date.now() - 3600 * 1000;
        if (q === 'today') {
          const d = new Date();
          d.setHours(0, 0, 0, 0);
          from = d.getTime();
        } else if (q === 'yesterday') {
          const d = new Date();
          d.setHours(0, 0, 0, 0);
          from = d.getTime() - 24 * 3600 * 1000;
        }
        input.value = toLocalInput(from);
      });
    });
    setupEl.querySelector('[data-play]').addEventListener('click', async () => {
      const raw = input.value;
      const from = raw ? new Date(raw).getTime() : Date.now() - 3600 * 1000;
      const warn = setupEl.querySelector('[data-warn]');
      const to = Math.min(Date.now(), from + 24 * 3600 * 1000);
      if (!isFinite(from) || to - from < 60 * 1000) {
        warn.hidden = false;
        warn.textContent = 'Elige un inicio válido (el intervalo mínimo es 1 minuto).';
        return;
      }
      warn.hidden = true;
      setupEl.querySelector('[data-play]').disabled = true;
      try {
        await engine.load({ from, to });
        engine.setSpeed(currentSpeed);
        closeSetup();
        onStart();
        showBar();
        engine.play();
        renderPlayButton();
      } catch (err) {
        warn.hidden = false;
        warn.textContent = 'No se pudo cargar la repetición. Inténtalo con otro intervalo.';
      } finally {
        const btn = setupEl && setupEl.querySelector('[data-play]');
        if (btn) btn.disabled = false;
      }
    });
    const closeBtn = setupEl.querySelector('[data-close]');
    if (closeBtn) closeBtn.focus({ preventScroll: true });
  }

  /** Barra de cine (siempre visible mientras se reproduce). */
  function showBar() {
    if (barEl) return;
    barEl = document.createElement('div');
    barEl.className = 'vv-replay-bar';
    barEl.innerHTML = `
      <div class="vv-replay-bar__clock">
        <span class="vv-replay-bar__rec" aria-hidden="true">●</span>
        <span data-clock>--:--:--</span>
        <span class="vv-replay-bar__speedlabel" data-speedlabel>x8</span>
      </div>
      <button type="button" class="vv-btn vv-btn--icon" data-toggle aria-label="Pausar">❚❚</button>
      <div class="vv-replay-speeds vv-replay-speeds--bar" role="group" aria-label="Velocidad">
        ${SPEEDS.map((s) => `<button type="button" class="vv-replay-speed${s === currentSpeed ? ' is-active' : ''}" data-speed="${s}">x${s}</button>`).join('')}
      </div>
      <button type="button" class="vv-btn vv-btn--ghost vv-replay-bar__exit" data-exit>✕ Salir de la repetición</button>
      <div class="vv-replay-bar__timeline">
        <div class="vv-replay-bar__density" data-density aria-hidden="true"></div>
        <input type="range" min="0" max="1000" value="0" step="1" data-seek aria-label="Línea de tiempo de la repetición" />
      </div>
      <div class="vv-replay-bar__counters" data-counters>
        <span data-c-occupied>0 dentro</span>
        <span data-c-entries>0 entradas</span>
        <span data-c-denied>0 denegados</span>
        <span data-c-anomalies>0 anomalías</span>
      </div>`;
    root.appendChild(barEl);

    barEl.querySelectorAll('[data-speed]').forEach((b) => {
      b.addEventListener('click', () => {
        currentSpeed = Number(b.dataset.speed);
        engine.setSpeed(currentSpeed);
        barEl.querySelectorAll('[data-speed]').forEach((x) => x.classList.toggle('is-active', x === b));
        const label = barEl.querySelector('[data-speedlabel]');
        if (label) label.textContent = 'x' + currentSpeed;
        onSpeed(currentSpeed);
      });
    });
    barEl.querySelector('[data-toggle]').addEventListener('click', () => {
      if (engine.playing()) engine.pause();
      else {
        if (engine.position().index >= engine.position().total) engine.seek(engine.range().from);
        engine.play();
      }
      renderPlayButton();
    });
    barEl.querySelector('[data-exit]').addEventListener('click', exit);
    syncSpeed();
    if (lastPayload) {
      renderDensity(lastPayload.density || []);
      const clock = barEl.querySelector('[data-clock]');
      if (clock) clock.textContent = clockText(lastPayload.from ? Date.parse(lastPayload.from) : range.from);
    }
    const seek = barEl.querySelector('[data-seek]');
    seek.addEventListener('input', () => {
      const p = Number(seek.value) / 1000;
      engine.pause();
      engine.seek(range.from + (range.to - range.from) * p);
      renderPlayButton();
    });
    document.addEventListener('keydown', onKey);
  }

  function onKey(ev) {
    if (!barEl) return;
    const tag = (ev.target && ev.target.tagName) || '';
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
    if (ev.key === 'Escape') {
      ev.preventDefault();
      exit();
      return;
    }
    if (ev.key === ' ') {
      ev.preventDefault();
      if (engine.playing()) engine.pause();
      else engine.play();
      renderPlayButton();
      return;
    }
    if (ev.key === 'ArrowRight') {
      ev.preventDefault();
      engine.pause();
      engine.seek(engine.clock() + 60 * 1000);
      return;
    }
    if (ev.key === 'ArrowLeft') {
      ev.preventDefault();
      engine.pause();
      engine.seek(engine.clock() - 60 * 1000);
      return;
    }
    if (ev.key === '+' || ev.key === '=') {
      const i = SPEEDS.indexOf(currentSpeed);
      const next = SPEEDS[Math.min(SPEEDS.length - 1, i + 1)];
      engine.setSpeed(next);
      currentSpeed = next;
      if (barEl) {
        barEl.querySelectorAll('[data-speed]').forEach((x) => x.classList.toggle('is-active', Number(x.dataset.speed) === next));
        const label = barEl.querySelector('[data-speedlabel]');
        if (label) label.textContent = 'x' + next;
      }
      return;
    }
    if (ev.key === '-' || ev.key === '_') {
      const i = SPEEDS.indexOf(currentSpeed);
      const prev = SPEEDS[Math.max(0, i - 1)];
      engine.setSpeed(prev);
      currentSpeed = prev;
      if (barEl) {
        barEl.querySelectorAll('[data-speed]').forEach((x) => x.classList.toggle('is-active', Number(x.dataset.speed) === prev));
        const label = barEl.querySelector('[data-speedlabel]');
        if (label) label.textContent = 'x' + prev;
      }
    }
  }

  /** Refleja la velocidad activa en la barra (chips + etiqueta). */
  function syncSpeed() {
    if (!barEl) return;
    barEl.querySelectorAll('[data-speed]').forEach((x) => {
      x.classList.toggle('is-active', Number(x.dataset.speed) === currentSpeed);
    });
    const label = barEl.querySelector('[data-speedlabel]');
    if (label) label.textContent = 'x' + currentSpeed;
  }

  function renderPlayButton() {
    if (!barEl) return;
    const btn = barEl.querySelector('[data-toggle]');
    if (!btn) return;
    const playing = engine.playing();
    btn.textContent = playing ? '❚❚' : '▶';
    btn.setAttribute('aria-label', playing ? 'Pausar' : 'Reproducir');
  }

  function onInitial(payload) {
    lastPayload = payload;
    range = { from: Date.parse(payload.from), to: Date.parse(payload.to) };
    if (barEl) renderDensity(payload.density || []);
  }

  function renderDensity(density) {
    const box = barEl && barEl.querySelector('[data-density]');
    if (!box) return;
    const max = density.reduce((m, d) => Math.max(m, d.count), 1);
    box.innerHTML = density.map((d) => {
      const h = Math.max(4, Math.round((d.count / max) * 100));
      return `<i style="height:${h}%" title="${escHtml(d.t)} · ${d.count} eventos"></i>`;
    }).join('');
  }

  function onTick(tick) {
    if (!barEl) return;
    lastClock = tick.clockMs;
    const clock = barEl.querySelector('[data-clock]');
    if (clock) clock.textContent = clockText(tick.clockMs);
    const seek = barEl.querySelector('[data-seek]');
    if (seek && document.activeElement !== seek) {
      seek.value = String(Math.round(tick.progress * 1000));
    }
    renderCounters();
  }

  function renderCounters(stateMap) {
    if (!barEl) return;
    const map = stateMap || (engine.stateMap && engine.stateMap());
    if (!map) return;
    let occupied = 0;
    let anomalies = 0;
    Object.keys(map).forEach((rid) => {
      const v = map[rid];
      const occ = (v.occupancy || {}).state;
      if (occ === 'OCCUPIED' || occ === 'ENTRY_VERIFY' || occ === 'EXIT_VERIFY') occupied++;
      anomalies += Number(v.anomalies_open || 0);
    });
    const events = (engine.payload() || {}).events || [];
    const target = isoAt(lastClock);
    let entries = 0;
    let denied = 0;
    events.forEach((ev) => {
      if (ev.t > target) return;
      if (ev.type === 'stay_entry') entries++;
      if (ev.type === 'access' && ev.data && ev.data.result === 'FAIL') denied++;
      if (ev.type === 'key' && ev.data && ev.data.result === 'FAIL') denied++;
    });
    const set = (sel, text) => {
      const el = barEl.querySelector(sel);
      if (el) el.textContent = text;
    };
    set('[data-c-occupied]', occupied + ' dentro');
    set('[data-c-entries]', entries + ' entradas');
    set('[data-c-denied]', denied + ' denegados');
    set('[data-c-anomalies]', anomalies + ' anomalías');
  }

  function showSummary(payload) {
    if (summaryEl || !payload) return;
    const events = payload.events || [];
    const counts = {};
    let entries = 0;
    let denied = 0;
    let maxOccupied = 0;
    let maxAt = null;
    const occupancy = {};
    events.forEach((ev) => {
      const rid = ev.room_id;
      if (ev.type === 'stay_entry') {
        entries++;
        counts[rid] = (counts[rid] || 0) + 1;
      }
      if ((ev.type === 'access' || ev.type === 'key') && ev.data && ev.data.result === 'FAIL') denied++;
      if (ev.type === 'stay_entry') occupancy[rid] = (occupancy[rid] || 0) + 1;
      if (ev.type === 'stay_exit') occupancy[rid] = Math.max(0, (occupancy[rid] || 0) - 1);
      const total = Object.values(occupancy).reduce((a, b) => a + b, 0);
      if (total > maxOccupied) {
        maxOccupied = total;
        maxAt = ev.t;
      }
    });
    const topRoom = Object.keys(counts).sort((a, b) => counts[b] - counts[a])[0];
    const topCode = topRoom && payload.rooms
      ? (payload.rooms.find((r) => String(r.room_id) === String(topRoom)) || {}).code
      : null;

    summaryEl = document.createElement('div');
    summaryEl.className = 'vv-replay-summary';
    summaryEl.innerHTML = `
      <div class="vv-replay-summary__panel" role="dialog" aria-label="Resumen de la repetición">
        <h2>Resumen de la repetición</h2>
        <ul>
          <li><b>${entries}</b> entradas registradas</li>
          <li>Máxima ocupación simultánea: <b>${maxOccupied}</b>${maxAt ? ' · ' + clockText(Date.parse(maxAt)) : ''}</li>
          <li><b>${denied}</b> accesos denegados</li>
          <li>Habitación más usada: <b>${escHtml(topCode || '—')}</b>${topCode ? ' · ' + counts[Object.keys(counts).find((k) => String((payload.rooms.find((r) => String(r.room_id) === String(k)) || {}).code) === topCode)] + ' entradas' : ''}</li>
        </ul>
        <button type="button" class="vv-btn vv-btn--primary" data-summary-close>Volver al plano en vivo</button>
      </div>`;
    root.appendChild(summaryEl);
    summaryEl.querySelector('[data-summary-close]').addEventListener('click', () => {
      // Cerrar el resumen ya vuelve al directo: no se debe reabrir.
      closeSummary();
      hideBar();
      closeSetup();
      onExit();
    });
  }

  function closeSummary() {
    if (summaryEl) {
      summaryEl.remove();
      summaryEl = null;
    }
  }

  function hideBar() {
    if (barEl) {
      barEl.remove();
      barEl = null;
    }
    document.removeEventListener('keydown', onKey);
  }

  function exit() {
    engine.pause();
    const payload = engine.payload();
    hideBar();
    closeSetup();
    closeSummary();
    onExit();
    if (payload) showSummary(payload);
  }

  function isOpen() {
    return Boolean(setupEl || barEl || summaryEl);
  }

  return {
    open,
    exit,
    onInitial,
    onTick,
    renderPlayButton,
    renderCounters,
    isOpen,
    hasBar: () => Boolean(barEl),
  };
}

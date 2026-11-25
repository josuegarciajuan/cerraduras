/**
 * replay-engine.js — F178: reloj virtual del modo Reproducir.
 *
 * Pide el intervalo a `/api/v1/map/replay`, arranca con la foto inicial
 * (`rooms`) y va aplicando los eventos según un reloj **virtual**
 * (`t = inicio + tiempo real × velocidad`). Abreviaturas:
 *   - `speed` 1, 2, 4, 8, 16, 100;
 *   - `play/pause/seek/setSpeed`;
 *   - a velocidades altas, los eventos se agrupan por fotograma: el llamador
 *     recibe un lote y decide si anima o no.
 */
// `replay-view.js` se carga como script clásico (UMD) en `index.html`.
const RV = (typeof window !== 'undefined' && window.VVReplayView) || {};
const initialState = RV.initialState || (() => ({}));
const applyEvent = RV.applyEvent || ((view) => view);
const viewAt = RV.viewAt || (() => ({}));

export const SPEEDS = [1, 2, 4, 8, 16, 100];

function now() {
  return (typeof performance !== 'undefined' ? performance.now() : Date.now());
}

export function isoAt(ms) {
  return new Date(ms).toISOString().replace(/\.\d{3}Z$/, 'Z');
}

export function createReplayEngine(options) {
  const opts = options || {};
  const fetchReplay = opts.fetchReplay;
  const onInitial = opts.onInitial || (() => {});
  const onBatch = opts.onBatch || (() => {});
  const onTick = opts.onTick || (() => {});
  const onEnd = opts.onEnd || (() => {});
  const onError = opts.onError || (() => {});

  let payload = null;
  let stateMap = null;
  let index = 0;
  let fromMs = 0;
  let toMs = 0;
  let wallStart = 0;
  let virtualStart = 0;
  let speed = 8;
  let playing = false;
  let raf = null;

  const eventIndexByRoom = {};

  function rebuildIndex() {
    Object.keys(eventIndexByRoom).forEach((k) => delete eventIndexByRoom[k]);
  }

  function targetMs() {
    const elapsed = now() - wallStart;
    return Math.min(toMs, virtualStart + elapsed * speed);
  }

  async function load(range) {
    playing = false;
    if (raf) cancelAnimationFrame(raf);
    raf = null;
    fromMs = range.from;
    toMs = range.to;
    payload = await fetchReplay({ from: isoAt(fromMs), to: isoAt(toMs) });
    stateMap = initialState(payload.rooms || []);
    index = 0;
    rebuildIndex();
    (payload.events || []).forEach((ev) => {
      (eventIndexByRoom[ev.room_id] = eventIndexByRoom[ev.room_id] || []).push(ev);
    });
    onInitial(payload);
  }

  function step() {
    raf = null;
    if (!playing || !payload) return;
    const target = targetMs();
    const targetIso = isoAt(target);
    const batch = [];
    while (index < payload.events.length && payload.events[index].t <= targetIso) {
      const ev = payload.events[index];
      const view = stateMap[ev.room_id];
      if (view) {
        applyEvent(view, ev);
        batch.push(ev);
      }
      index++;
    }
    if (batch.length) onBatch(batch, stateMap);
    onTick({ clockMs: target, progress: (target - fromMs) / Math.max(1, toMs - fromMs), index });
    if (target >= toMs) {
      playing = false;
      onEnd(payload);
      return;
    }
    raf = requestAnimationFrame(step);
  }

  function play() {
    if (!payload || playing) return;
    playing = true;
    wallStart = now();
    virtualStart = virtualStart && virtualStart < toMs ? virtualStart : fromMs;
    if (speed === 0) speed = 1;
    if (!raf) raf = requestAnimationFrame(step);
  }

  function pause() {
    if (playing) {
      virtualStart = targetMs();
    }
    playing = false;
    if (raf) cancelAnimationFrame(raf);
    raf = null;
  }

  function seek(ms) {
    if (!payload) return;
    const target = Math.max(fromMs, Math.min(toMs, ms));
    stateMap = viewAt(payload.rooms || [], payload.events || [], isoAt(target));
    let i = 0;
    while (i < payload.events.length && payload.events[i].t <= isoAt(target)) i++;
    index = i;
    virtualStart = target;
    wallStart = now();
    onInitial(Object.assign({}, payload, { seekMs: target }), stateMap);
    onTick({ clockMs: target, progress: (target - fromMs) / Math.max(1, toMs - fromMs), index });
  }

  function setSpeed(next) {
    const s = Number(next);
    if (!SPEEDS.includes(s)) return;
    if (playing) {
      virtualStart = targetMs();
      wallStart = now();
    }
    speed = s;
  }

  return {
    load,
    play,
    pause,
    seek,
    setSpeed,
    speed: () => speed,
    playing: () => playing,
    clock: () => (playing ? targetMs() : virtualStart || fromMs),
    range: () => ({ from: fromMs, to: toMs }),
    payload: () => payload,
    stateMap: () => stateMap,
    eventsByRoom: () => eventIndexByRoom,
    position: () => ({ index, total: payload ? payload.events.length : 0 }),
    async catchUp() {
      // Reservado: cargas por bloques si el intervalo crece en el futuro.
      return true;
    },
  };
}

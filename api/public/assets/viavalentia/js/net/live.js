/**
 * live.js — estado en vivo del plano (F149 / RF-576, RF-585).
 *
 * - Un **único SSE** agregado (`/api/v1/map/event-stream`).
 * - Si el servidor responde 503 (límite de streams) o el SSE falla, cae a
 *   consultas periódicas con ETag (sin martillear).
 * - Reconexión con backoff y `Last-Event-ID`.
 * - Pausa con la pestaña oculta (y reanuda al volver).
 */
export function createLiveClient(options) {
  const opts = options || {};
  const layout = opts.layout || 'viavalentia';
  const onSnapshot = opts.onSnapshot || (() => {});
  const onRooms = opts.onRooms || (() => {});
  const onLayout = opts.onLayout || (() => {});
  const onStatus = opts.onStatus || (() => {});
  const pollMs = opts.pollMs || 2500;
  const backoffMs = opts.backoffMs || 5000;

  let source = null;
  let pollTimer = null;
  let backoffTimer = null;
  let etag = '';
  let transport = 'idle';
  let paused = false;
  let closed = false;
  let lastEventId = '';

  function setTransport(next) {
    if (transport !== next) {
      transport = next;
      onStatus({ transport });
    }
  }

  async function pollOnce() {
    try {
      const headers = { Accept: 'application/json' };
      if (etag) headers['If-None-Match'] = etag;
      const res = await fetch('/api/v1/map/state?layout=' + encodeURIComponent(layout), {
        credentials: 'same-origin',
        headers,
        cache: 'no-store',
      });
      if (res.status === 304) return;
      if (!res.ok) throw new Error('poll_' + res.status);
      etag = res.headers.get('ETag') || etag;
      const state = await res.json();
      onSnapshot(state);
    } catch (err) {
      onStatus({ error: String(err) });
    }
  }

  function startPolling() {
    stopStream();
    setTransport('poll');
    if (pollTimer) return;
    pollOnce();
    pollTimer = setInterval(() => {
      if (!paused && !closed) pollOnce();
    }, pollMs);
  }

  function stopPolling() {
    if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
  }

  function stopStream() {
    if (source) {
      source.close();
      source = null;
    }
  }

  function startStream() {
    if (closed || typeof EventSource === 'undefined') {
      startPolling();
      return;
    }
    stopPolling();
    const url = '/api/v1/map/event-stream?layout=' + encodeURIComponent(layout);
    source = new EventSource(url, { withCredentials: true });
    setTransport('sse');

    source.addEventListener('snapshot', (ev) => {
      try {
        onSnapshot(JSON.parse(ev.data));
      } catch (e) { /* ignora */ }
      if (ev.lastEventId) lastEventId = ev.lastEventId;
    });
    source.addEventListener('rooms', (ev) => {
      try {
        onRooms(JSON.parse(ev.data));
      } catch (e) { /* ignora */ }
    });
    source.addEventListener('layout', (ev) => {
      try {
        onLayout(JSON.parse(ev.data));
      } catch (e) { /* ignora */ }
    });
    source.addEventListener('ping', (ev) => {
      try {
        onStatus(Object.assign({ transport: 'sse' }, JSON.parse(ev.data)));
      } catch (e) { /* ignora */ }
    });
    source.onerror = () => {
      stopStream();
      if (!closed) {
        // EventSource reintenta solo; aquí decidimos fallback si es persistente.
        setTransport('retry');
        if (!backoffTimer) {
          backoffTimer = setTimeout(() => {
            backoffTimer = null;
            if (!closed && !paused) startStream();
          }, backoffMs);
        }
      }
    };
  }

  function pause() {
    paused = true;
    stopStream();
    stopPolling();
    setTransport('paused');
  }

  function resume() {
    if (!paused) return;
    paused = false;
    if (closed) return;
    startStream();
  }

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) pause();
    else resume();
  });

  return {
    start() {
      closed = false;
      startStream();
      // Si en 6 s no ha llegado nada, se prueba el sondeo.
      setTimeout(() => {
        if (!closed && !paused && transport === 'retry') startPolling();
      }, 6000);
    },
    stop() {
      closed = true;
      pause();
      setTransport('closed');
    },
    pause,
    resume,
    transport: () => transport,
    etag: () => etag,
    lastEventId: () => lastEventId,
    forcePoll: startPolling,
  };
}

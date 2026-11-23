/**
 * nav-bridge.js — puente con el panel (F149 / RF-583).
 *
 * El panel puede enfocar una sala desde la tabla y el plano avisa de la
 * selección y de su altura. Siempre se valida el origen.
 */
export function createNav(options) {
  const opts = options || {};
  const onFocusRoom = opts.onFocusRoom || (() => {});
  const onPause = opts.onPause || (() => {});
  const onResume = opts.onResume || (() => {});
  const allowedOrigin = opts.allowedOrigin || location.origin;

  let lastHeight = 0;

  function onMessage(event) {
    if (allowedOrigin && event.origin !== allowedOrigin) return;
    const data = event.data || {};
    if (data.type === 'vv:focus-room' && typeof data.code === 'string' && /^[A-Za-z0-9-]{1,32}$/.test(data.code)) {
      onFocusRoom(data.code);
    } else if (data.type === 'vv:pause') {
      onPause();
    } else if (data.type === 'vv:resume') {
      onResume();
    } else if (data.type === 'vv:height-request') {
      postHeight();
    }
  }

  function post(type, payload) {
    if (window.parent === window) return;
    try {
      window.parent.postMessage(Object.assign({ type }, payload || {}), allowedOrigin);
    } catch (e) { /* sin padre accesible */ }
  }

  function postHeight() {
    const height = Math.round(document.documentElement.clientHeight);
    if (height === lastHeight) return;
    lastHeight = height;
    post('vv:height', { height });
  }

  if (window.parent !== window) {
    window.addEventListener('message', onMessage);
    const ro = new ResizeObserver(postHeight);
    ro.observe(document.documentElement);
    postHeight();
  }

  return {
    postHeight,
    post,
    sendSelect: (code) => post('vv:select', { code }),
    sendReady: () => post('vv:ready', {}),
    sendOpenDrawer: (roomId) => post('vv:open-drawer', { roomId }),
    destroy() {
      window.removeEventListener('message', onMessage);
    },
  };
}

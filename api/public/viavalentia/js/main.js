/**
 * main.js — arranque del plano 3D «Vía Valentia» (F149).
 *
 * Fase 5: comprueba el contexto (modo, CSRF y usuario) y deja el esqueleto
 * listo. Las fases 6–10 añaden la maqueta, el estado en vivo y la edición.
 */
const mode = document.querySelector('meta[name="vv-mode"]')?.content || 'standalone';
const csrf = document.querySelector('meta[name="vv-csrf"]')?.content || '';
const status = document.getElementById('vv-status');

async function whoami() {
  try {
    const res = await fetch('/api/v1/map/state?limit=1', {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    });
    if (!res.ok) {
      return { ok: false, status: res.status };
    }
    const data = await res.json();
    return { ok: true, rooms: (data.rooms || []).length, revision: data.revision };
  } catch (err) {
    return { ok: false, status: 0, error: String(err) };
  }
}

async function boot() {
  if (!status) return;
  const session = await whoami();
  if (!session.ok) {
    status.textContent = session.status === 401
      ? 'Sesión del plano no válida. Vuelve a entrar por /viavalentia.'
      : 'No se pudo cargar el estado del plano.';
    return;
  }
  status.textContent = `Plano listo · ${session.rooms} salas · revisión ${session.revision}`;
  window.__vv = { mode, csrf, ready: true, rooms: session.rooms, revision: session.revision };
}

boot();

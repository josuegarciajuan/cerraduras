/**
 * api.js — cliente HTTP del plano (F149 / RF-578, RF-587).
 *
 * Todas las escrituras llevan:
 *   - `X-CSRF` (doble envío, solo en modo standalone con `map_session`),
 *   - `X-Client-Origin: map` (auditoría),
 *   - `Idempotency-Key` cuando la acción lo requiere (abrir cerradura).
 */
export function createApi(options) {
  const opts = options || {};
  const csrf = opts.csrf || '';
  const mode = opts.mode || 'standalone';

  async function request(path, init) {
    const headers = Object.assign(
      { Accept: 'application/json', 'X-Client-Origin': 'map' },
      init && init.headers ? init.headers : {}
    );
    if (mode === 'standalone' && csrf) {
      headers['X-CSRF'] = csrf;
    }
    const res = await fetch(path, Object.assign({ credentials: 'same-origin' }, init, { headers }));
    const text = await res.text();
    let body = null;
    try { body = text ? JSON.parse(text) : null; } catch (e) { body = { raw: text }; }
    if (!res.ok) {
      const err = new Error((body && body.error && body.error.message) || ('HTTP ' + res.status));
      err.status = res.status;
      err.code = body && body.error ? body.error.code : 'http_' + res.status;
      err.body = body;
      throw err;
    }
    return body;
  }

  return {
    mode,
    get(path) {
      return request(path, { method: 'GET' });
    },
    post(path, body, headers) {
      return request(path, {
        method: 'POST',
        headers: Object.assign({ 'Content-Type': 'application/json' }, headers || {}),
        body: body === undefined ? undefined : JSON.stringify(body),
      });
    },
    put(path, body) {
      return request(path, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
      });
    },
    /** Abrir cerradura: idempotencia obligatoria. */
    unlock(roomId) {
      const key = (typeof crypto !== 'undefined' && crypto.randomUUID)
        ? crypto.randomUUID()
        : 'map-' + Date.now() + '-' + Math.random().toString(16).slice(2);
      return this.post(`/api/v1/rooms/${roomId}/unlock`, { reason: 'map' }, { 'Idempotency-Key': key });
    },
    light(roomId, state) {
      return this.post(`/api/v1/rooms/${roomId}/light`, { state });
    },
    status(roomId) {
      return this.get(`/api/v1/rooms/${roomId}/status`);
    },
    occupations(roomId, query) {
      // F149.11: los filtros vacíos no viajan (nada de `&status=`), y sin
      // ningún parámetro la ruta no lleva `?` colgando.
      const params = new URLSearchParams();
      Object.keys(query || {}).forEach((key) => {
        const value = query[key];
        if (value === null || value === undefined || value === '') return;
        params.append(key, String(value));
      });
      const qs = params.toString();
      return this.get(`/api/v1/rooms/${encodeURIComponent(roomId)}/occupations` + (qs ? `?${qs}` : ''));
    },
    occupation(id) {
      return this.get(`/api/v1/room-occupations/${id}`);
    },
    events(roomId, limit) {
      return this.get(`/api/v1/analytics/events?room_id=${roomId}&limit=${limit || 10}`);
    },
    hotelCameras(roomId) {
      return this.get(`/api/v1/rooms/${roomId}/hotel-cameras`);
    },
  };
}

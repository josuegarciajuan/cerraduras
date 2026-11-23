/**
 * demo-actions.js — ejecutor local de la demo (F149.1 / RF-596).
 *
 * Implementa la misma interfaz que `interaction.js` espera de la API
 * (`unlock`, `light`, `status`, `events`, `occupations`, `occupation`) pero
 * **no recibe el cliente HTTP**: no puede hacer fetch aunque alguien lo intente.
 * Todo se resuelve contra la vista demo en memoria.
 */
export function createDemoActions(deps) {
  const opts = deps || {};
  const demo = opts.demoRoom;
  const getView = opts.getView || (() => null);
  const setView = opts.setView || (() => {});
  const onUpdate = opts.onUpdate || (() => {});
  let doorTimer = null;

  function current() {
    return getView();
  }

  function statusOf(view) {
    const v = view || current() || {};
    return {
      room: {
        code: demo.DEMO_ROOM,
        floor: demo.DEMO_FLOOR,
        room_type: 'Habitación estándar',
        pack_name: 'Demostración',
        status: 'OCCUPIED',
      },
      capabilities: v.capabilities || { lock: true, light: true, door: true, presence: true, camera: true },
      light: v.light || { installed: true, state: 'ON', confirmed: true },
      occupancy: v.occupancy || { state: 'OCCUPIED' },
      reservation: v.reservation || { active: true, status: 'DEMO' },
      door: { state: (v.live && v.live.door_state) || 'CLOSED', stale: false },
      lock: { installed: true, online: true, firmware: 'demo' },
      devices: [],
      anomalies: [],
      qr: { status: 'NONE' },
      debt: null,
      demo: v.demo || { enabled: true, label: 'Vista de demostración', realAssignment: true },
    };
  }

  return {
    demo: true,

    unlock() {
      const now = Date.now();
      const opened = demo.applyDoor(current(), true, now);
      setView(opened);
      onUpdate(opened);
      if (doorTimer) clearTimeout(doorTimer);
      doorTimer = setTimeout(() => {
        const closed = demo.applyDoor(getView(), false, Date.now());
        setView(closed);
        onUpdate(closed);
        doorTimer = null;
      }, 1800);
      return Promise.resolve({ ok: true, demo: true, replayed: false });
    },

    light(roomId, state) {
      const next = demo.applyLight(current(), state, Date.now());
      setView(next);
      onUpdate(next);
      return Promise.resolve({
        ok: true,
        demo: true,
        confirmed: true,
        state: next.light.state,
        status: statusOf(next),
      });
    },

    status() {
      return Promise.resolve(statusOf(current()));
    },

    events() {
      return Promise.resolve(demo.events(Date.now()));
    },

    occupations() {
      return Promise.resolve(demo.occupations(Date.now()));
    },

    occupation(id) {
      const list = demo.occupations(Date.now()).items;
      const found = list.find((item) => String(item.id) === String(id)) || list[0] || null;
      return Promise.resolve({
        occupation: found
          ? {
            id: found.id,
            status: found.status,
            events: [
              { type: 'ENTRY', occurred_at: found.opened_at },
              { type: 'LIGHT_ON', occurred_at: found.opened_at },
            ],
            participants: [{ worker_name: 'Demostración' }],
          }
          : null,
      });
    },

    /** Solo para pruebas: confirma que no hay dependencias de red. */
    hasNetwork: () => false,
  };
}

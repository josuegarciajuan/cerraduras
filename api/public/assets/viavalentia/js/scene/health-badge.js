/**
 * health-badge.js — nube de sensores caídos y pila baja (F178).
 *
 * Solo lee lo que ya calcula el backend (`devices[].online`,
 * `battery_pct`). Al pulsar la nube se abre un emergente con la lista de
 * dispositivos caídos; al pulsar la pila, los porcentajes.
 */

function agoText(iso) {
  if (!iso) return '';
  const ms = Date.parse(String(iso).replace(' ', 'T') + (String(iso).endsWith('Z') ? '' : 'Z'));
  if (!isFinite(ms)) return '';
  const min = Math.round((Date.now() - ms) / 60000);
  if (min < 1) return 'hace menos de 1 min';
  if (min < 60) return `hace ${min} min`;
  const h = Math.round(min / 60);
  if (h < 48) return `hace ${h} h`;
  return `hace ${Math.round(h / 24)} días`;
}

export function healthHtml(health) {
  const rows = (health.down || []).map((d) => `
    <li class="vv-health__row">
      <span class="vv-health__name">${escapeHtml(d.name)}${d.label ? ' · ' + escapeHtml(d.label) : ''}</span>
      <span class="vv-health__meta">${escapeHtml(agoText(d.lastSeenAt) || 'sin señal')}</span>
    </li>`).join('');
  const battery = (health.batteryLow || []).map((b) => `
    <li class="vv-health__row">
      <span class="vv-health__name">${escapeHtml(b.name)}${b.label ? ' · ' + escapeHtml(b.label) : ''}</span>
      <span class="vv-health__meta ${b.critical ? 'vv-health__meta--critical' : ''}">${b.pct} %</span>
    </li>`).join('');
  return `
    <h3 class="vv-health__h">Dispositivos caídos</h3>
    ${rows ? `<ul class="vv-health__list">${rows}</ul>` : '<p class="vv-health__empty">Ninguno: todos responden.</p>'}
    <h3 class="vv-health__h">Batería baja</h3>
    ${battery ? `<ul class="vv-health__list">${battery}</ul>` : '<p class="vv-health__empty">Sin baterías bajas.</p>'}`;
}

function escapeHtml(value) {
  return String(value === null || value === undefined ? '' : value)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

export function createHealthBadge(room, options) {
  const opts = options || {};
  const depth = room.depth || 4;
  const alongX = room.door.along === 'x';
  const cx = alongX ? room.door.x : room.door.x - room.door.nx * (depth / 2 + 0.05);
  const cz = alongX ? room.door.z - room.door.nz * (depth / 2 + 0.05) : room.door.z;

  const el = document.createElement('div');
  el.className = 'vv-health-badge';
  el.setAttribute('role', 'button');
  el.setAttribute('aria-label', 'Estado de los dispositivos');
  el.setAttribute('tabindex', '0');
  el.hidden = true;
  el.innerHTML = '<span class="vv-health-badge__cloud" aria-hidden="true">☁<b>?</b></span>'
    + '<span class="vv-health-badge__battery" aria-hidden="true"></span>';


  let health = { down: [], batteryLow: [], hasDown: false, hasBatteryLow: false };

  function render() {
    const cloud = el.querySelector('.vv-health-badge__cloud');
    const battery = el.querySelector('.vv-health-badge__battery');
    const show = health.hasDown || health.hasBatteryLow;
    el.hidden = !show;
    // Con el contenedor oculto hay que ocultar también sus hijos: el marcado
    // inicial trae «☁?» y quedaba visible en los huecos sin habitación.
    cloud.hidden = !show || !health.hasDown;
    battery.hidden = !show || !health.hasBatteryLow;
    if (!show) return;
    cloud.title = health.hasDown ? `${health.down.length} dispositivo(s) caído(s)` : '';
    if (health.hasBatteryLow) {
      const worst = health.batteryLow.reduce((acc, b) => (b.pct < acc.pct ? b : acc), health.batteryLow[0]);
      battery.textContent = `▮${worst.pct}%`;
      battery.classList.toggle('vv-health-badge__battery--critical', Boolean(worst.critical));
      battery.title = 'Batería baja';
    }
  }

  function open(ev) {
    if (ev) {
      ev.preventDefault();
      ev.stopPropagation();
    }
    if (typeof opts.onOpen === 'function') opts.onOpen(healthHtml(health), room.code);
  }

  el.addEventListener('click', open);
  el.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter' || ev.key === ' ') open(ev);
  });
  // El CSS2D está fuera del canvas: evita que el clic abra la ficha de la sala.
  el.addEventListener('pointerdown', (ev) => ev.stopPropagation());

  function update(visual) {
    health = visual.health || health;
    render();
  }

  return { element: el, update, health: () => health };
}

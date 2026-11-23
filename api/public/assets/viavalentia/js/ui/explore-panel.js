/**
 * explore-panel.js — panel lateral «Explorar habitaciones» (F149.1 / RF-589).
 *
 * Solo es el contenedor: cabecera, cierre, foco y apertura/cierre. El contenido
 * (búsqueda, filtros y listado) lo construye `nav-ui.js` dentro de `body`.
 * En escritorio ocupa una columna real; en móvil, una bandeja inferior (CSS).
 */
export function createExplorePanel(deps) {
  const opts = deps || {};
  const root = opts.root;
  const toggle = opts.toggle || null;
  const app = opts.app || document.querySelector('.vv-app');
  const onToggle = opts.onToggle || (() => {});
  if (!root) throw new Error('explore_panel_root_missing');

  root.innerHTML = `
    <div class="vv-explore__head">
      <h2 id="vv-explore-title">Explorar habitaciones</h2>
      <button class="vv-btn vv-btn--icon" data-explore-close aria-label="Cerrar explorador">✕</button>
    </div>
    <div class="vv-explore__body" data-explore-body></div>`;

  const body = root.querySelector('[data-explore-body]');
  let open = false;
  let focusTarget = null;

  function apply() {
    root.hidden = !open;
    if (app) app.dataset.exploreOpen = open ? 'true' : 'false';
    if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    onToggle(open);
  }

  function show() {
    if (open) return;
    open = true;
    apply();
    if (focusTarget) {
      try { focusTarget(); } catch (e) { /* el contenido puede no estar listo */ }
    }
    root.querySelector('[data-explore-close]').focus({ preventScroll: true });
  }

  function hide(returnFocus) {
    if (!open) return;
    open = false;
    apply();
    if (returnFocus !== false && toggle) toggle.focus({ preventScroll: true });
  }

  function togglePanel() {
    if (open) hide();
    else show();
  }

  root.querySelector('[data-explore-close]').addEventListener('click', () => hide());
  if (toggle) toggle.addEventListener('click', togglePanel);

  apply();

  return {
    el: root,
    body,
    open: show,
    close: hide,
    toggle: togglePanel,
    isOpen: () => open,
    setFocusTarget: (fn) => { focusTarget = fn; },
  };
}

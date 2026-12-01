/**
 * room-events.js — diferencias entre dos vistas de una sala (F178).
 *
 * Función **pura** y testeable con node: compara la vista anterior con la nueva
 * (y sus derivados visuales) y devuelve los avisos que deben aparecer sobre la
 * habitación. La primera vista de una sala no genera avisos.
 *
 * UMD: `window.VVRoomEvents` / `module.exports`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory(root);
  } else {
    root.VVRoomEvents = factory(root);
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  function ts(value) {
    if (!value) return null;
    const s = String(value);
    const ms = Date.parse(s.replace(' ', 'T') + (s.endsWith('Z') ? '' : 'Z'));
    return isFinite(ms) ? ms : null;
  }

  function lightLabel(v) {
    if (!v || !v.light) return null;
    if (v.light.unconfirmed) return { type: 'light-pending', icon: '💡', text: 'Luz sin confirmar', tone: 'warn' };
    if (v.light.on) return { type: 'light-on', icon: '💡', text: 'Luz encendida', tone: 'info' };
    if (v.light.installed) return { type: 'light-off', icon: '🌑', text: 'Luz apagada', tone: 'info' };
    return null;
  }

  function figureLabel(v) {
    if (!v || !v.figure) return null;
    if (v.figure.kind === 'INSIDE') return { type: 'figure-inside', icon: '👤', text: 'Huésped dentro', tone: 'ok' };
    if (v.figure.kind === 'THRESHOLD') return { type: 'figure-threshold', icon: '❓', text: 'Huésped en el umbral', tone: 'warn' };
    if (v.figure.kind === 'AT_DOOR') return { type: 'figure-door', icon: '👤', text: 'Huésped en el lector', tone: 'info' };
    return null;
  }

  function presenceLabel(v) {
    if (!v || !v.presence) return null;
    if (v.presence.kind === 'VERIFYING_ENTRY') return { type: 'presence-check-entry', icon: '👁', text: 'Comprobando presencia al entrar', tone: 'warn' };
    if (v.presence.kind === 'VERIFYING_EXIT') return { type: 'presence-check-exit', icon: '👁', text: 'Comprobando si queda alguien', tone: 'warn' };
    if (v.presence.kind === 'LATCHED') return { type: 'presence-on', icon: '👁', text: 'Presencia confirmada', tone: 'warn' };
    return { type: 'presence-off', icon: '👁', text: 'Sin presencia', tone: 'info' };
  }

  function statusText(status) {
    const map = {
      FREE: { type: 'room-free', icon: '🔓', text: 'Habitación libre', tone: 'ok' },
      RESERVED: { type: 'room-reserved', icon: '📩', text: 'Habitación reservada', tone: 'info' },
      OCCUPIED: { type: 'room-occupied', icon: '🔒', text: 'Habitación ocupada', tone: 'ok' },
      OVERSTAY: { type: 'room-overstay', icon: '⏰', text: 'Se ha pasado de hora', tone: 'warn' },
      EXITED: { type: 'room-exited', icon: '🚶', text: 'Salida registrada', tone: 'info' },
      CLEANING: { type: 'room-cleaning', icon: '🧽', text: 'En limpieza', tone: 'info' },
      OUT_OF_SERVICE: { type: 'room-oos', icon: '⛔', text: 'Fuera de servicio', tone: 'danger' },
    };
    return map[status] || null;
  }

  /**
   * @param {{view:object, visual:object}|null} prev
   * @param {{view:object, visual:object}} next
   * @returns {Array<{type:string,icon:string,text:string,tone:string}>}
   */
  function diff(prev, next) {
    if (!prev || !prev.view || !prev.visual) return [];
    const pv = prev.visual;
    const nv = next.visual;
    const pView = prev.view;
    const nView = next.view;
    const out = [];
    const add = (evt) => { if (evt) out.push(evt); };

    // Puerta (solo el sensor, no el pulso visual).
    const pDoor = (pView.live || {}).door_state;
    const nDoor = (nView.live || {}).door_state;
    if (nDoor && nDoor !== pDoor) {
      add(nDoor === 'OPEN'
        ? { type: 'door-open', icon: '🚪', text: 'Puerta abierta', tone: 'info' }
        : { type: 'door-closed', icon: '🚪', text: 'Puerta cerrada', tone: 'info' });
    }

    // Luz.
    const pLight = lightLabel(pv);
    const nLight = lightLabel(nv);
    if (nLight && (!pLight || nLight.type !== pLight.type)) add(nLight);

    // Figura y presencia.
    const pFig = figureLabel(pv);
    const nFig = figureLabel(nv);
    if (nFig && (!pFig || nFig.type !== pFig.type)) add(nFig);
    if (pv.presence && nv.presence && pv.presence.kind !== nv.presence.kind) add(presenceLabel(nv));

    // Estancia / estado de la habitación.
    const pStayStatus = (pView.stay || {}).status || null;
    const nStayStatus = (nView.stay || {}).status || null;
    if (nStayStatus && nStayStatus !== pStayStatus) add(statusText(nStayStatus));
    if (pv.stay && nv.stay && !pv.stay.overstay && nv.stay.overstay) add(statusText('OVERSTAY'));
    if (pView.status !== nView.status) add(statusText(nView.status));

    // QR.
    const pQr = (pView.qr || {}).status;
    const nQr = (nView.qr || {}).status;
    if (nQr && nQr !== pQr) {
      if (nQr === 'REVOKED') add({ type: 'qr-revoked', icon: '📱', text: 'QR revocado', tone: 'danger' });
      if (nQr === 'EXPIRED') add({ type: 'qr-expired', icon: '📱', text: 'QR caducado', tone: 'warn' });
      if (nQr === 'SCANNABLE') add({ type: 'qr-issued', icon: '📱', text: 'QR emitido: pendiente de leer', tone: 'info' });
    }

    // Accesos: se comparan marcas de tiempo (no el objeto entero).
    const pAccess = ts((pView.last_access || {}).occurred_at);
    const nAccess = ts((nView.last_access || {}).occurred_at);
    if (nAccess !== null && nAccess !== pAccess) {
      const access = nView.last_access || {};
      const kind = String(access.kind || '');
      if (access.result === 'OK' && (kind === 'QR_VALIDATE' || kind === 'OPEN')) {
        const credential = (nView.key_episode || {}).credential_type;
        add({
          type: 'access-ok',
          icon: credential === 'NFC' ? '🪪' : '📱',
          text: credential === 'NFC' ? 'Ficha leída' : 'QR escaneado',
          tone: 'ok',
        });
      }
    }
    const pDenied = ts((pView.last_denied || {}).occurred_at);
    const nDenied = ts((nView.last_denied || {}).occurred_at);
    if (nDenied !== null && nDenied !== pDenied && nv.denied) {
      add({
        type: 'access-denied',
        icon: '❌',
        text: 'Acceso denegado · ' + nv.denied.text,
        tone: 'danger',
      });
    }

    // Anomalías.
    const pAnom = (pView.anomalies_open || 0);
    const nAnom = (nView.anomalies_open || 0);
    if (nAnom > pAnom) {
      const last = nv.anomalies && nv.anomalies.length ? nv.anomalies[0].name : 'Anomalía';
      add({ type: 'anomaly', icon: '⚠', text: 'Anomalía: ' + last, tone: 'danger' });
    } else if (nAnom < pAnom) {
      add({ type: 'anomaly-cleared', icon: '✔', text: 'Anomalía resuelta', tone: 'ok' });
    }

    // Dispositivos.
    const pDown = ((pv.health || {}).down || []).length;
    const nDown = ((nv.health || {}).down || []).length;
    if (nDown > pDown) {
      const name = nv.health.down[0] ? nv.health.down[0].name : 'Dispositivo';
      add({ type: 'device-down', icon: '📡', text: name + ' sin señal', tone: 'warn' });
    } else if (nDown < pDown) {
      add({ type: 'device-up', icon: '📡', text: 'Dispositivo recuperado', tone: 'ok' });
    }
    const pBat = ((pv.health || {}).batteryLow || []).length;
    const nBat = ((nv.health || {}).batteryLow || []).length;
    if (nBat > pBat) {
      const b = nv.health.batteryLow[0];
      add({
        type: 'battery-low',
        icon: '🔋',
        text: 'Batería baja' + (b ? ' · ' + b.pct + ' %' : ''),
        tone: 'warn',
      });
    }

    return out;
  }

  return { diff, statusText, lightLabel };
});

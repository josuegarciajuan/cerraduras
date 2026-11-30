/**
 * dashboard-states.js — fuente única de los estados visuales del croquis.
 *
 * F149 / RF-577: el `/dashboard` y el plano 3D «Vía Valentia» comparten esta
 * tabla para que no puedan divergir. Se carga como script clásico (UMD) antes
 * del script del dashboard y como módulo global en el plano.
 *
 * Generado a partir de dashboard.html (fase 7). No editar a mano sin actualizar
 * ambas vistas y `tests/Unit/room-visual.test.js`.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.DashboardStates = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  const MONIGOTE_POS = {
    OUTSIDE:     { tx:158, ty:338 },  // outside, in hallway
    NEAR_QR:     { tx:200, ty:345 },  // approached QR reader — QR created, ready to scan
    AT_QR:       { tx:225, ty:352 },  // right at QR reader — just after scanning
    CROSSING:    { tx:292, ty:310 },
    INSIDE:      { tx:300, ty:200 },
    EXITING:     { tx:292, ty:306 },
    WAITING:     { tx:292, ty:308 }   // at door threshold during verification
  };

  const STATES = {
    LOADING:             { icon:'⏳', desc:'Conectando con la API...',         bg:'rgba(20,20,34,0.6)',     moni:'OUTSIDE', door:'closed', bulb:false, phase:'Inicializando' },
    ESPERANDO:           { icon:'🏨', desc:'Habitación lista. Sin reservas.',  bg:'rgba(20,20,34,0.6)',     moni:'OUTSIDE', door:'closed', bulb:false, phase:'Habitación libre' },
    SIN_CONFIGURAR:      { icon:'❓', desc:'Sensores sin datos. Revisar HW.',  bg:'rgba(120,120,120,0.15)', moni:'OUTSIDE', door:'closed', bulb:false, phase:'Sensores sin configurar' },
    LIMPIEZA:            { icon:'🧹', desc:'Personal de limpieza en curso.',   bg:'rgba(24,255,255,0.08)',  moni:'INSIDE',  door:'closed', bulb:true,  phase:'Limpieza en curso' },
    FUERA_SERVICIO:      { icon:'🚫', desc:'Habitación fuera de servicio.',    bg:'rgba(255,82,82,0.12)',   moni:'OUTSIDE', door:'closed', bulb:false, phase:'Fuera de servicio' },
    ESPERANDO_HUESPED:   { icon:'🛎️', desc:'Reserva activa. QR listo.',        bg:'rgba(68,138,255,0.1)',   moni:'OUTSIDE', door:'closed', bulb:false, phase:'Reserva activa — sin QR aún' },
    QR_DISPONIBLE:       { icon:'📱', desc:'QR escaneable. Acércate al lector.',bg:'rgba(0,230,118,0.12)',  moni:'NEAR_QR', door:'closed', bulb:false, phase:'QR disponible — acércate al lector' },
    QR_OK:               { icon:'✅', desc:'QR validado. Acceso concedido.',   bg:'rgba(0,230,118,0.15)',   moni:'AT_QR',   door:'opening',bulb:false, phase:'QR validado ✓ — pestillo abierto, esperando puerta' },
    QR_ESPERANDO:        { icon:'🚶', desc:'QR validado. Esperando apertura...', bg:'rgba(0,230,118,0.08)', moni:'AT_QR', door:'closed', bulb:false, phase:'QR validado — esperando apertura' },
    QR_RECHAZADO:        { icon:'❌', desc:'QR inválido, expirado o revocado.',bg:'rgba(255,82,82,0.15)',   moni:'OUTSIDE', door:'closed', bulb:false, phase:'QR rechazado ✗' },
    ANOMALIA_RP:         { icon:'⚠️', desc:'Puerta abierta sin huésped activo.',bg:'rgba(255,145,0,0.12)',  moni:'OUTSIDE', door:'open',   bulb:false, phase:'Anomalía: puerta abierta sin huésped' },
    OCUPADA:             { icon:'🟢', desc:'Huésped dentro. Luz encendida.',   bg:'rgba(0,230,118,0.08)',   moni:'INSIDE',  door:'closed', bulb:true,  phase:'Huésped dentro — habitación ocupada' },
    HUESPED_EN_PUERTA:   { icon:'🚶', desc:'Huésped cruzando la puerta.',      bg:'rgba(255,215,64,0.08)',  moni:'CROSSING',door:'open',   bulb:true,  phase:'Huésped cruzando la puerta — entrando' },
    HUESPED_HA_SALIDO:   { icon:'👋', desc:'Huésped fuera. Habitación vacía.', bg:'rgba(255,215,64,0.05)',  moni:'OUTSIDE', door:'closed', bulb:false, phase:'Huésped ha salido' },
    ANTI_REENTRADA:      { icon:'⏳', desc:'Anti-reentrada activa. Espera...',  bg:'rgba(213,0,249,0.1)',    moni:'INSIDE',  door:'closed', bulb:true,  phase:'Anti-reentrada activa' },
    ANOMALIA_PA:         { icon:'⚠️', desc:'Puerta abierta sin presencia.',     bg:'rgba(255,145,0,0.15)',   moni:'INSIDE',  door:'open',   bulb:true,  phase:'Anomalía: puerta abierta sin presencia' },
    SALIDA_DETECTADA:    { icon:'🚪', desc:'Salida detectada. Cerrando...',     bg:'rgba(255,215,64,0.08)',  moni:'OUTSIDE',  door:'open',  bulb:false, phase:'Salida detectada' },
    VERIFICANDO_PRESENCIA:{ icon:'⏳', desc:'Puerta cerrada. Comprobando presencia...', bg:'rgba(255,215,64,0.10)', moni:'WAITING', door:'closed', bulb:true,  phase:'Verificando presencia — cuenta atrás' },
    VERIFICANDO_ENTRADA:{ icon:'❓', desc:'Puerta cerrada. ¿Entró el huésped?', bg:'rgba(255,215,64,0.10)', moni:'WAITING', door:'closed', bulb:false, phase:'Verificando entrada — cuenta atrás' },
    PUERTA_ABIERTA:      { icon:'🚪', desc:'Puerta abierta. ¿Sale el huésped?', bg:'rgba(255,215,64,0.12)',  moni:'WAITING', door:'open',   bulb:true,  phase:'Puerta abierta — posible salida' },
    EXCESO_TIEMPO:       { icon:'⏰', desc:'Tiempo excedido. Posible deuda.',   bg:'rgba(255,82,82,0.18)',   moni:'INSIDE',  door:'closed', bulb:true,  phase:'Exceso de tiempo — deuda' },
    SENSORES_DESCONECTADOS:{ icon:'📡', desc:'Sensores sin respuesta.',         bg:'rgba(120,120,120,0.12)', moni:'OUTSIDE', door:'closed', bulb:false, phase:'Sensores desconectados' },
    // F188: la evidencia no permite afirmar ni negar ocupación. Nunca pinta
    // al huésped dentro; mantiene la protección de luz del motor.
    OCUPACION_SIN_CONFIRMAR:{ icon:'❔', desc:'Ocupación sin confirmar: sin datos recientes.', bg:'rgba(255,209,102,0.10)', moni:'OUTSIDE', door:'closed', bulb:false, phase:'Ocupación sin confirmar' }
  };

  return { MONIGOTE_POS: MONIGOTE_POS, STATES: STATES };
});

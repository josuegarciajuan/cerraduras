#!/usr/bin/env node
'use strict';

/**
 * F184 — presentación del listado de packs.
 *
 * Lógica pura: estados, edades, motivos y resumen de salud. Sin DOM, sin red,
 * sin MQTT y sin BD.
 *
 * Run: node api/tests/Unit/pack-view.test.js
 */

const path = require('path');
const PackView = require(path.join(__dirname, '..', '..', 'public', 'panel', 'assets', 'pack-view.js'));

let passed = 0;
let failed = 0;
function check(name, cond) {
  if (cond) {
    passed++;
    console.log('  \u2705 ' + name);
  } else {
    failed++;
    console.error('  \u274c ' + name);
  }
}

// ─── Edad legible ────────────────────────────────────────────────────────
check('edad en segundos', PackView.humanAge(12) === '12 s');
check('edad en minutos', PackView.humanAge(240) === '4 min');
check('edad en horas', PackView.humanAge(7200) === '2 h');
check('edad en días', PackView.humanAge(3 * 86400) === '3 d');
check('edad vacía sin dato', PackView.humanAge(null) === '');

// ─── Estados ─────────────────────────────────────────────────────────────
check('online → En línea', PackView.stateMeta({ state: 'ok', liveness: 'online' }).label === 'En línea');
check('idle → En espera', PackView.stateMeta({ state: 'ok', liveness: 'idle' }).label === 'En espera');
check('warning → Degradado', PackView.stateMeta({ state: 'warning' }).label === 'Degradado');
check('error → Sin conexión', PackView.stateMeta({ state: 'error' }).label === 'Sin conexión');
check('missing → Sin datos', PackView.stateMeta({ state: 'missing' }).label === 'Sin datos');
check('retirado explícito', PackView.stateMeta({ state: 'missing', reason: 'retired' }).label === 'Retirado');
check('banco explícito', PackView.stateMeta({ state: 'warning', bench: true }).label === 'En banco');
check('sin componente → Sin datos', PackView.stateMeta(null).label === 'Sin datos');

// ─── Motivos ─────────────────────────────────────────────────────────────
check('motivo en español', PackView.reasonText({ reason: 'missing_mapping' }) === 'sin mapeo');
check('motivo heredado', PackView.reasonText({ reason: 'inherited_from_esp' }) === 'heredado del ESP');
check('motivo desconocido pasa tal cual', PackView.reasonText({ reason: 'custom_reason' }) === 'custom_reason');
check('sin motivo', PackView.reasonText(null) === 'Sin estado calculado');

// ─── Texto de edad ───────────────────────────────────────────────────────
check('edge-triggered: sin eventos', PackView.ageText({ liveness: 'idle', age_seconds: 7200 }) === 'sin eventos hace 2 h');
check('online: hace', PackView.ageText({ liveness: 'online', age_seconds: 12 }) === 'hace 12 s');
check('heredado sin edad', PackView.ageText({ liveness: 'unknown', inherited: true }) === 'heredado del ESP');
check('sin edad no pinta nada', PackView.ageText({ liveness: 'unknown' }) === '');

// ─── HTML del chip ───────────────────────────────────────────────────────
const okHtml = PackView.statusHtml({ state: 'ok', liveness: 'online', age_seconds: 5 });
check('clase de estado correcta', okHtml.indexOf('st--ok') !== -1);
check('el texto aparece', okHtml.indexOf('En línea') !== -1);
check('la edad aparece', okHtml.indexOf('hace 5 s') !== -1);
check('el glifo es un elemento', okHtml.indexOf('<i aria-hidden="true"></i>') !== -1);
check('chevron opcional', PackView.statusHtml({ state: 'ok' }, { chevron: true }).indexOf('pdev-chev') !== -1);
check('sin chevron por defecto', PackView.statusHtml({ state: 'ok' }).indexOf('pdev-chev') === -1);

const idleHtml = PackView.statusHtml({ state: 'ok', liveness: 'idle', age_seconds: 86400 });
check('idle usa clase propia', idleHtml.indexOf('st--idle') !== -1);

// El texto del motivo se escapa en el title.
const xss = PackView.statusHtml({ state: 'warning', reason: '<img src=x onerror=alert(1)>' });
check('el motivo se escapa', xss.indexOf('<img') === -1 && xss.indexOf('&lt;img') !== -1);

// ─── Colores por estado ──────────────────────────────────────────────────
check('color ok', PackView.statusColor('ok', 'online') === 'var(--st-ok)');
check('color idle', PackView.statusColor('ok', 'idle') === 'var(--st-idle)');
check('color warning', PackView.statusColor('warning', 'unknown') === 'var(--st-warn)');
check('color error', PackView.statusColor('error', 'offline') === 'var(--st-err)');

// ─── Resumen del pack ────────────────────────────────────────────────────
const pack = {
  health_summary: { ok: 3, warning: 1, error: 0, missing: 0, total: 4, bench: 1 },
  devices: [
    { id: 1, kind: 'RPI', label: 'ESP', component_status: { state: 'ok', liveness: 'online' } },
    { id: 2, kind: 'PROXIMITY', label: 'Puerta', component_status: { state: 'ok', liveness: 'idle' } },
    { id: 3, kind: 'SWITCH', label: 'Luz', component_status: { state: 'warning', liveness: 'unknown' } },
    { id: 4, kind: 'PRESENCE', label: 'Radar', component_status: { state: 'missing', liveness: 'bench', bench: true } }
  ]
};
const health = PackView.healthModel(pack);
check('el resumen usa los totales del servidor', health.total === 4 && health.online === 3);
check('el banco no entra en la barra', health.segments.length === 3);
check('el banco se anota en las alertas', health.alerts.some(a => a.text === '1 en banco'));
check('hay alerta de aviso', health.alerts.some(a => a.kind === 'warning'));
check('texto n/m en línea', health.label === '3/4 en línea');

const empty = PackView.healthModel({ devices: [] });
check('pack vacío: 0/0', empty.label === '0/0 en línea');
check('pack vacío: sin alertas', empty.alerts.length === 0);

// Sin health_summary se deriva de las filas.
const derived = PackView.healthModel({
  devices: [
    { component_status: { state: 'ok' } },
    { component_status: { state: 'error' } },
    { component_status: { state: 'missing', bench: true } }
  ]
});
check('deriva total sin resumen', derived.total === 2);
check('deriva caídos sin resumen', derived.errors === 1);
check('deriva peor estado', derived.worst === 'error');

const html = PackView.healthHtml(pack);
check('la barra pinta un tramo por dispositivo contable', (html.match(/<b style="background:/g) || []).length === 3);
check('la barra lleva título accesible', html.indexOf('title="Puerta: En espera"') !== -1);

console.log('\n' + (failed === 0 ? 'OK' : 'FAILED') + ' — ' + passed + ' passed, ' + failed + ' failed');
process.exit(failed === 0 ? 0 : 1);

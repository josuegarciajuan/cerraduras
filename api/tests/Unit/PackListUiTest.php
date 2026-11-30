<?php
declare(strict_types=1);

/**
 * F184 — UI del listado de packs.
 *
 * Comprobaciones estáticas sobre `public/panel/index.html` y los assets: que
 * el nombre no se trunque, que el estado no dependa solo del color y que el
 * detalle sea accesible. Sin navegador.
 *
 * Run: php tests/Unit/PackListUiTest.php
 */

$passed = 0;
$failed = 0;
function checkPackUi(bool $cond, string $message): void
{
    global $passed, $failed;
    $cond ? $passed++ : $failed++;
    echo ($cond ? 'PASS ' : 'FAIL ') . $message . "\n";
}

$root = dirname(__DIR__, 2);
$html = (string) file_get_contents($root . '/public/panel/index.html');
$css = (string) file_get_contents($root . '/public/panel/assets/panel-v2.css');
$view = (string) file_get_contents($root . '/public/panel/assets/pack-view.js');

// ── Presentación separada y testeable ─────────────────────────────────────
checkPackUi(str_contains($html, '/panel/assets/pack-view.js'), 'el panel carga pack-view.js');
checkPackUi(str_contains($html, 'PackView.statusHtml'), 'el panel delega el estado en PackView');
checkPackUi(str_contains($html, 'PackView.healthHtml'), 'el panel delega el resumen en PackView');
checkPackUi(str_contains($view, 'root.PackView'), 'PackView se expone como módulo UMD');

// ── El nombre no se trunca ────────────────────────────────────────────────
checkPackUi(str_contains($html, 'minmax(380px,1fr)'), 'la rejilla de packs es más ancha');
checkPackUi(!preg_match('/\.pdev-lb\{[^}]*text-overflow\s*:\s*ellipsis/', $html), 'el nombre del componente no usa ellipsis');
checkPackUi(str_contains($html, 'overflow-wrap:anywhere'), 'los textos largos parten de línea');

// ── Chips redundantes fuera de la fila ────────────────────────────────────
checkPackUi(str_contains($html, 'packMetaLine'), 'la segunda línea resume los metadatos');
checkPackUi(!str_contains($html, "this.kindChip(d.kind)+this.transportBadge(d.transport)+this.provBadge(d.integration_status)+this.battHtml"), 'la fila ya no acumula chips de tipo/transporte/provisión');

// ── Estado accesible ──────────────────────────────────────────────────────
checkPackUi(str_contains($html, 'aria-expanded'), 'la fila expone aria-expanded');
checkPackUi(str_contains($html, 'aria-hidden="true"'), 'el glifo de estado es decorativo para lectores');
checkPackUi(str_contains($view, 'title='), 'el estado incluye texto de título con motivo y edad');
checkPackUi(str_contains($html, '.st--idle') && str_contains($view, "'idle'"), 'existe un estado «en espera» distinto de caído');
checkPackUi(str_contains($html, '.st--miss') && str_contains($view, 'Sin datos'), 'existe un estado «sin datos» distinto de caído');

// ── Detalle expandible ────────────────────────────────────────────────────
checkPackUi(str_contains($html, 'pdev-detail'), 'hay un bloque de detalle');
checkPackUi(str_contains($html, 'togglePackDevice'), 'la fila se puede expandir/contraer');
checkPackUi(str_contains($html, 'copyPackId'), 'el identificador completo se puede copiar');
checkPackUi(str_contains($html, 'data-pack-health'), 'el resumen del pack es identificable para el refresco');

// ── Movimiento y tema ─────────────────────────────────────────────────────
checkPackUi(str_contains($html, 'prefers-reduced-motion'), 'se respeta prefers-reduced-motion');
checkPackUi(str_contains($css, '--st-idle'), 'el tema claro redefine los tokens de estado');
checkPackUi(str_contains($html, 'data-pdev-state'), 'el refresco parchea solo la celda de estado');

// ── Sin pollers de sistema ────────────────────────────────────────────────
checkPackUi(!preg_match('/setInterval\([^)]*device-packs[^)]*\)/', $html), 'el refresco no es un poller del backend');
checkPackUi(str_contains($html, 'refreshPackStatus') && str_contains($html, "visibilityState==='visible'"), 'el refresco se pausa con la pestaña oculta');

echo "\n" . ($failed === 0 ? 'OK' : 'FAILED') . " — {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);

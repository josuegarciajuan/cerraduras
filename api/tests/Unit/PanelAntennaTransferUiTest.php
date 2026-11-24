<?php
declare(strict_types=1);

/**
 * F150 — UI del cambio de antena en el panel.
 *
 * Estático: comprueba que el panel muestra la conectividad de cada antena,
 * deshabilita las que no están conectadas, exige confirmar el emparejamiento,
 * enseña el progreso por fases, retoma una transferencia abierta y ofrece un
 * resumen claro al terminar.
 *
 * Run: php tests/Unit/PanelAntennaTransferUiTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

$root = dirname(__DIR__, 2);
$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok  {$label}\n";
        return;
    }
    $fail++;
    echo "  FAIL {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

$js = (string) file_get_contents($root . '/public/panel/assets/panel-v2.js');
$html = (string) file_get_contents($root . '/public/panel/index.html');

// ── Conectividad en el selector ───────────────────────────────────────────
check('consulta la conectividad de antenas', str_contains($js, '/api/v1/zigbee/antennas/connectivity'));
check('botón de comprobar conectividad', str_contains($js, 'refreshAntennaConnectivity'));
check('insignia de conexión por antena', str_contains($js, 'transferConnBadge'));
check('deshabilita antenas no conectadas', str_contains($js, 'var disabled = offline;'));
check('muestra el motivo', str_contains($js, "conn.detail || 'Antena no conectada'"));
check('avisa de cuántas quedan deshabilitadas', str_contains($js, 'antena(s) sin conexión quedan deshabilitadas'));
check('la antena actual se marca para reparar', str_contains($js, 'Antena actual del pack · se puede reparar aquí'));
check('la página de antenas muestra conectividad', str_contains($js, 'that.transferConnBadge(a.connectivity)'));

// ── Requisito previo obligatorio ──────────────────────────────────────────
check('aviso de modo emparejamiento', str_contains($js, 'todos en modo emparejamiento'));
check('lista instrucciones por dispositivo', str_contains($js, 'pairing_instructions'));
check('casilla de confirmación', str_contains($js, 'toggleTransferConfirm'));
check('envía pairing_confirmed', str_contains($js, 'pairing_confirmed: t.confirmed === true'));
check('el botón exige la casilla', str_contains($js, '(!p.requires_confirmation || t.confirmed)'));
check('el botón exige confirmar el cambio seguido', str_contains($js, '(!p.requires_recent_confirmation || t.recentConfirm)'));
check('avisos de cambio reciente', str_contains($js, 'requires_recent_confirmation'));
check('envía confirm_recent', str_contains($js, 'confirm_recent: t.recentConfirm === true'));


// ── F153.2: modo reparar ──────────────────────────────────────────────────
check('retoma transferencias degradadas', str_contains($js, 'F150/F153.2'));

check('la antena actual solo se bloquea si está caída', str_contains($js, 'var disabled = offline;'));
check('banner de modo reparar', str_contains($js, 'Modo reparar.'));
check('muestra la antena pendiente del pack', str_contains($js, 'pack.pending_antenna_name'));
check('aviso de nada que reparar', str_contains($js, 'no hay nada que reparar'));
check('botón reparar los que faltan', str_contains($js, 'Reparar los que faltan'));
check('progreso de reparación en la misma antena', str_contains($js, 'Reparando en la misma antena.'));
check('marca los dispositivos sin antena', str_contains($js, "F.badge('offline', 'sin antena')"));

// ── Progreso ──────────────────────────────────────────────────────────────
check('etiquetas de fase', str_contains($js, 'transferPhaseLabel'));
check('pasos globales', str_contains($js, "'WINDOW_OPENING', 'WAITING_DEVICES', 'ADOPTING', 'VERIFYING', 'SOURCE_CLEANUP', 'WINDOW_CLOSING', 'DONE'"));
check('barra de progreso de la ventana', str_contains($js, 'width:\' + pct + \'%'));
check('cuenta atrás', str_contains($js, 'quedan <b>\' + secs + \' s</b>'));
check('registro de eventos en vivo', str_contains($js, 'Registro de la transferencia'));
check('polling cada segundo', str_contains($js, '}, 1000);'));
check('evita solapar sondeos', str_contains($js, '_transferBusy'));

// ── Retomar y resultado ───────────────────────────────────────────────────
check('retoma la transferencia activa o degradada', str_contains($js, '/antenna-transfer/resumable'));
check('abre directamente en progreso', str_contains($js, "this.transfer.stage = 'progress';"));
check('banner de éxito', str_contains($js, 'Pack vinculado a'));
check('ventana confirmada en el banner', str_contains($js, 'cerrada y confirmada por la antena'));
check('antena anterior en el resumen', str_contains($js, 'Antena anterior:'));
check('aviso de no verificados', str_contains($js, 'sin tráfico confirmado'));
check('banner parcial', str_contains($js, 'el pack queda <b>PARCIAL</b>'));
check('copiar informe', str_contains($js, 'copyTransferReport'));
check('reintentar solo los que faltan', str_contains($js, 'Reintentar los que faltan'));
check('seguir en segundo plano', str_contains($js, 'Seguir en segundo plano'));

// ── Tarjeta del pack ──────────────────────────────────────────────────────
check('muestra VINCULANDO en la tarjeta', str_contains($html, 'VINCULANDO'));
check('muestra el destino pendiente', str_contains($html, 'p.pending_antenna_name'));
check('muestra PARCIAL', str_contains($html, 'PARCIAL'));

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

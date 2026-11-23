<?php
declare(strict_types=1);

/**
 * F147 — comprobaciones estáticas de la UI de antenas y del modal de pack.
 *
 * Run: php tests/Unit/PanelZigbeeAntennaUiTest.php
 */

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
        return;
    }
    $fail++;
    echo "  FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

$root = dirname(__DIR__, 2);
$js = (string) file_get_contents($root . '/public/panel/assets/panel-v2.js');
$html = (string) file_get_contents($root . '/public/panel/index.html');

check('título Servidores Zigbee', str_contains($js, "sv: ['Servidores Zigbee'"));
check('título Antenas Zigbee', str_contains($js, "at: ['Antenas Zigbee'"));
check('nav servidores', str_contains($html, "nav('sv')"));
check('nav antenas', str_contains($html, "nav('at')"));
check('página servidores', str_contains($js, 'serversPageV2'));
check('página antenas', str_contains($js, 'antennasPageV2'));
check('formulario servidor', str_contains($js, 'serverForm.access_command'));
check('formulario antena', str_contains($js, 'antennaForm.pipeline_profile'));
check('contraseña write-only', str_contains($js, 'Dejar en blanco para conservar'));
check('probar antena', str_contains($js, "/probe'"));
check('emparejar antena', str_contains($js, "/pairing'"));
check('aplicar pipeline', str_contains($js, '/pipeline/apply'));
check('ver dispositivos', str_contains($js, '/devices'));

check('botón antena en pack', str_contains($html, 'openAntennaTransfer('));
check('chip antena en pack', str_contains($html, 'Sin antena'));
check('chip parcial', str_contains($html, 'PARCIAL'));
check('modal cambio de antena', str_contains($js, "title: 'Cambiar de antena'"));
check('aviso de emparejamiento', str_contains($js, 'todos en modo emparejamiento'));
check('exige confirmación antes de abrir', str_contains($js, 'toggleTransferConfirm'));
check('selector con antenas conectadas', str_contains($js, 'transferConnBadge'));
check('ventana de 240 s (texto)', str_contains($js, 'La ventana estará abierta'));
check('botón abrir emparejamiento', str_contains($js, 'Abrir emparejamiento y vincular'));
check('reintento solo faltantes', str_contains($js, 'Reintentar los que faltan'));
check('parcial con motivo', str_contains($js, 'siguen en su antena anterior'));
check('progreso con estados', str_contains($js, 'transferStatusLabel'));
check('sin Tuya', stripos($js, 'tuya') === false || substr_count(strtolower($js), 'tuya') === 0);
check('sin dispositivos reales en el modal', str_contains($js, 'device-packs/') && !str_contains($js, '0x983268fffe99107b'));

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

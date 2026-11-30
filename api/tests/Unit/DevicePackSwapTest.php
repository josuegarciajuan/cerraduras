<?php
declare(strict_types=1);

/**
 * F187 — mover e intercambiar el ESP entre packs con una operación real.
 *
 * Comprueba sin BD:
 *   1. la regla de etiqueta (pura): solo se reescribe el código del pack que
 *      aparece en el texto, y nunca se inventa un nombre;
 *   2. que el servicio es el único camino y valida lo que debe (solo RPI,
 *      transpose packs distintos, un ESP por pack, transacción con FOR UPDATE);
 *   3. que el cambio se hace efectivo por código y no con datos fijos;
 *   4. que las rutas y el CLI existen con el alcance y el dry-run correctos;
 *   5. que los listados publican `declared_pack`/`pack_mismatch` y la UI los
 *      pinta también cuando el ESP está caído.
 *
 * Run: php tests/Unit/DevicePackSwapTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Devices\DevicePackSwapService;

$P = 0;
$F = 0;
function chk(string $m, bool $c, string $d = ''): void
{
    global $P, $F;
    $c ? $P++ : $F++;
    echo ($c ? 'PASS ' : 'FAIL ') . $m . ($c || $d === '' ? '' : " — {$d}") . "\n";
}
function same(string $m, mixed $a, mixed $e): void
{
    chk($m, $a === $e, 'expected ' . var_export($e, true) . ', got ' . var_export($a, true));
}

$root = dirname(__DIR__, 3);
$serviceSrc = (string) file_get_contents($root . '/api/src/Domain/Devices/DevicePackSwapService.php');
$deviceSvc  = (string) file_get_contents($root . '/api/src/Domain/Devices/DeviceService.php');
$routes     = (string) file_get_contents($root . '/api/public/index.php');
$controller = (string) file_get_contents($root . '/api/src/Http/Controllers/DeviceController.php');
$components = (string) file_get_contents($root . '/api/src/Domain/Rooms/RoomPackComponents.php');
$panel      = (string) file_get_contents($root . '/api/public/panel/index.html');
$cli        = (string) file_get_contents($root . '/api/bin/device-pack-swap.php');

echo "\n── Etiqueta: solo se reescribe el pack mencionado ───────────────\n";
same('HOTEL1 → HOTEL2 en la etiqueta del lector',
    DevicePackSwapService::retagLabel('Lector QR R35D-B · HOTEL1', 'HOTEL1', 'HOTEL2'),
    'Lector QR R35D-B · HOTEL2');
same('no toca un código que solo comparte prefijo',
    DevicePackSwapService::retagLabel('Lector QR · HOTEL10', 'HOTEL1', 'HOTEL2'),
    'Lector QR · HOTEL10');
same('una etiqueta sin el código se conserva',
    DevicePackSwapService::retagLabel('Lector recepción', 'HOTEL1', 'HOTEL2'),
    'Lector recepción');
same('sin código de origen no se inventa nada',
    DevicePackSwapService::retagLabel('Lector QR', null, 'HOTEL2'),
    'Lector QR');
same('sin código destino no se inventa nada',
    DevicePackSwapService::retagLabel('Lector QR HOTEL1', 'HOTEL1', null),
    'Lector QR HOTEL1');
same('mismo pack no altera la etiqueta',
    DevicePackSwapService::retagLabel('Lector QR · HOTEL1', 'HOTEL1', 'HOTEL1'),
    'Lector QR · HOTEL1');
chk('el servicio no contiene nombres de pack fijos',
    preg_match('/HOTEL\d/', $serviceSrc) !== 1,
    'hay un código de pack hardcodeado');

echo "\n── Reglas del servicio ──────────────────────────────────────────\n";
chk('solo el ESP (RPI) se mueve', str_contains($serviceSrc, "'only_esp_can_move'"));
chk('intercambiar el mismo dispositivo se rechaza', str_contains($serviceSrc, "'device_swap_same_device'"));
chk('un ESP sin pack no se intercambia', str_contains($serviceSrc, "'device_without_pack'"));
chk('el mismo pack se rechaza', str_contains($serviceSrc, "'same_pack'"));
chk('el pack destino con otro ESP responde pack_has_multiple_esp', str_contains($serviceSrc, "'pack_has_multiple_esp'"));
chk('bloquea las filas en transacción', str_contains($serviceSrc, 'beginTransaction') && str_contains($serviceSrc, 'FOR UPDATE'));
chk('deshace si algo falla', str_contains($serviceSrc, 'rollBack'));
chk('deja auditoría', str_contains($serviceSrc, 'INSERT INTO audit_log') && str_contains($serviceSrc, 'device_pack_swap'));
chk('repetir lo ya aplicado queda conciliado', str_contains($serviceSrc, 'device_pack_swap_reconciled') || str_contains($serviceSrc, "_reconciled"));
chk('actualiza pack_id y etiqueta con la misma sentencia', preg_match('/UPDATE devices SET pack_id = :pid, label = :label/', $serviceSrc) === 1);
chk('registra antes/después en el payload', str_contains($serviceSrc, "'from_pack_code'") && str_contains($serviceSrc, "'to_pack_code'"));
chk('la auditoría acepta las filas actualizadas (id) además de los planes (device_id)',
    str_contains($serviceSrc, "? \$r['id']"));
chk('no escribe fuera de la operación (preview sin apply)', str_contains($serviceSrc, 'if ($apply && $updates !== [])'));
chk('puede auditar la disposición actual sin escribir', str_contains($serviceSrc, 'function confirm(') && str_contains($serviceSrc, 'device_pack_swap_confirmed'));

echo "\n── Cualquier UPDATE no puede dejar dos ESP en un pack ───────────\n";
chk('PATCH /devices valida el ESP del pack destino', str_contains($deviceSvc, "'pack_has_multiple_esp'"));
chk('la validación usa el repositorio, no SQL suelto', str_contains($deviceSvc, 'findOneByPackAndKind'));

echo "\n── Rutas y alcance ──────────────────────────────────────────────\n";
chk('/api/v1/devices/pack-swap existe', str_contains($routes, "'/api/v1/devices/pack-swap'"));
chk('/api/v1/devices/pack-move existe', str_contains($routes, "'/api/v1/devices/pack-move'"));
chk('intercambiar exige rooms:write',
    preg_match("/'\/api\/v1\/devices\/pack-swap',[^;]*rooms:write/s", $routes) === 1);
chk('mover exige rooms:write',
    preg_match("/'\/api\/v1\/devices\/pack-move',[^;]*rooms:write/s", $routes) === 1);
chk('sin apply la API no escribe', str_contains($controller, 'return false;') && str_contains($controller, 'wantsApply'));
chk('la respuesta publica applied/changed/already_swapped/plan',
    str_contains($controller, "'applied'") && str_contains($controller, "'already_swapped'") && str_contains($controller, "'plan'"));

echo "\n── CLI ──────────────────────────────────────────────────────────\n";
chk('el CLI existe y usa el servicio', str_contains($cli, 'DevicePackSwapService'));
chk('por defecto es dry-run', str_contains($cli, '$apply = false'));
chk('--apply es explícito', str_contains($cli, "--apply"));
chk('--confirm audita sin tocar datos', str_contains($cli, "--confirm") && str_contains($cli, 'confirm('));
chk('no contiene códigos de pack fijos', preg_match('/HOTEL\d/', $cli) !== 1);

echo "\n── Listados ─────────────────────────────────────────────────────\n";
chk('el componente publica declared_pack', str_contains($components, "'declared_pack'"));
chk('el componente publica pack_code', str_contains($components, "'pack_code'"));
chk('el componente publica pack_mismatch', str_contains($components, "'pack_mismatch'"));
chk('el aviso ya no depende de que el ESP esté en línea',
    str_contains($components, "\$component['pack_mismatch'] = true;"));
chk('el listado de packs pinta la marca de pack grabado', str_contains($panel, 'packDeclaredChip'));
chk('la tarjeta de dispositivos también la pinta', str_contains($panel, 'GRABADO '));
chk('no hay etiquetas de pack fijas en el panel', preg_match("/'(HOTEL\d)'/", $panel) !== 1);

echo "\n─────────────────────────────────────────────────────────────────\n";
echo "{$P} passed, {$F} failed\n";
exit($F === 0 ? 0 : 1);

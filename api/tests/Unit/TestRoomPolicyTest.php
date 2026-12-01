<?php
declare(strict_types=1);

/**
 * F193 — política única de sala de prueba.
 *
 * Solo las salas `TST-*` pueden recibir estancias de un script de prueba,
 * demo o simulador. Las salas reales, las `DEMO-*` y las sintéticas históricas
 * de otros bloques se rechazan con el motivo `not_synthetic_room`.
 *
 * Run: php tests/Unit/TestRoomPolicyTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Stays\TestRoomPolicy;

$passed = 0;
$failed = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  PASS  {$label}\n";
        return;
    }
    $failed++;
    echo "  FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

echo "F193 — política de sala de prueba\n";

foreach (['TST-1', 'TST-QR1-123', 'TST-F126-99', '  TST-X  '] as $code) {
    check("acepta '{$code}'", TestRoomPolicy::isSyntheticCode($code));
    check("safeRoomCode('{$code}') no lanza", TestRoomPolicy::safeRoomCode($code) !== '');
}

$rejected = [
    'DEMO-ALMACEN',
    'DEMO-STANDARD',
    'DEMO-TIMBRADO',
    '101',
    '102',
    'HOTEL1',
    'PROTO2',
    'F38-ROOM-1',
    'F96-ROOM-1',
    'F126-TEST-1',
    'F127-TEST-1',
    'F128-TEST-1',
    '',
    '   ',
];

foreach ($rejected as $code) {
    $label = $code === '' ? '(vacío)' : $code;
    check("rechaza '{$label}'", !TestRoomPolicy::isSyntheticCode($code));

    $motivo = '';
    try {
        TestRoomPolicy::assertSafeRoom($code);
    } catch (\InvalidArgumentException $e) {
        $motivo = $e->getMessage();
    }
    check(
        "assertSafeRoom('{$label}') lanza not_synthetic_room",
        str_starts_with($motivo, TestRoomPolicy::REASON_NOT_SYNTHETIC),
        $motivo
    );
}

check(
    'el prefijo canónico es TST-',
    TestRoomPolicy::SYNTHETIC_PREFIX === 'TST-'
);

echo "\nTotal: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);

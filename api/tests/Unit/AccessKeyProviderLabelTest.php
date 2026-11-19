<?php
declare(strict_types=1);

/**
 * F122/F143 — el proveedor real del cerrojo nunca se etiqueta como SIMULATED.
 *
 * `AccessKeyService::normaliseProvider()` se usa al persistir `access_events`
 * y `key_access_events`. Un LOCAL convertido en SIMULATED hace que las
 * entradas reales (ficha NFC, QR de llave) parezcan pruebas.
 *
 * Run:
 *   php tests/Unit/AccessKeyProviderLabelTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\AccessKeys\AccessKeyService;

$pass = 0;
$fail = 0;

function ok(string $label): void { global $pass; $pass++; echo "  PASS  {$label}\n"; }
function bad(string $label, string $detail = ''): void { global $fail; $fail++; echo "  FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n"; }

$ref = new ReflectionClass(AccessKeyService::class);
$service = $ref->newInstanceWithoutConstructor();
$method = $ref->getMethod('normaliseProvider');
$method->setAccessible(true);

$cases = [
    'LOCAL' => 'LOCAL',
    'local' => 'LOCAL',
    ' ESP32 ' => 'ESP32',
    'SIMULATED' => 'SIMULATED',
    'TUYA' => 'TUYA',
    'ZIGBEE2MQTT' => 'LOCAL',
    '' => 'LOCAL',
];

foreach ($cases as $input => $expected) {
    $got = $method->invoke($service, $input);
    ($got === $expected)
        ? ok("normaliseProvider('{$input}') → {$expected}")
        : bad("normaliseProvider('{$input}')", "expected {$expected}, got {$got}");
}

$total = $pass + $fail;
echo "\n" . ($fail === 0 ? '✅' : '❌') . " AccessKeyProviderLabel: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

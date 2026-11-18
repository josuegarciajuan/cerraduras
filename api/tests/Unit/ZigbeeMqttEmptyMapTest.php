<?php
declare(strict_types=1);

/**
 * F147 — mapa v2 vacío para una antena recién creada.
 *
 * Run: php tests/Unit/ZigbeeMqttEmptyMapTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Infrastructure\Gateways\Sensor\ZigbeeMqttMessageMapper;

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

$v2 = new ZigbeeMqttMessageMapper(['version' => 2, 'devices' => []]);
$res = $v2->mapMessage('zigbee2mqtt/algo', '{"contact":true}');
check('v2 vacío se construye', true);
check('topic desconocido → sin eventos', $res['events'] === []);
check('motivo unknown_topic', $res['discard_reason'] === 'unknown_topic');

$threw = false;
try {
    new ZigbeeMqttMessageMapper(['version' => 1, 'devices' => []]);
} catch (Throwable $e) {
    $threw = true;
}
check('v1 vacío sigue siendo inválido', $threw);

echo "\n" . ($fail === 0 ? 'OK' : 'FAIL') . " — {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

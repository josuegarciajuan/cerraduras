<?php
declare(strict_types=1);

/**
 * F204 — lectura del estado real del bridge de Zigbee2MQTT en el pipeline.
 *
 * Sin red, sin systemd, sin BD. Usa un directorio temporal con los dos JSON
 * (ingress y bridge) y un `unitActive` fijo.
 *
 * Run: php tests/Unit/ZigbeePipelineBridgeTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Infrastructure\Sensors\ZigbeePipelineStatusReader;
use App\Infrastructure\Zigbee\AntennaRuntimeConfig;

$P = 0; $F = 0;
function ok(string $m): void { global $P; $P++; echo "  ✅ {$m}\n"; }
function ko(string $m): void { global $F; $F++; echo "  ❌ {$m}\n"; }
function eq(string $m, mixed $a, mixed $e): void {
    $a === $e ? ok($m) : ko($m . ' — expected ' . var_export($e, true) . ', got ' . var_export($a, true));
}
function check(string $m, bool $c): void { $c ? ok($m) : ko($m); }

echo "Zigbee pipeline bridge status (F204)\n";
echo str_repeat('=', 60) . "\n";

$tmp = sys_get_temp_dir() . '/zigbee-bridge-test-' . getmypid() . '-' . mt_rand(1000, 9999);
@mkdir($tmp . '/run', 0777, true);

$now = gmdate('Y-m-d\TH:i:s\Z');
$ingress = [
    'connected' => true,
    'updated_at' => $now,
    'last_received_at' => $now,
    'counts' => ['incoming' => 0, 'processing' => 0, 'quarantine' => 0],
];
$spool = [
    'updated_at' => $now,
    'last_processed_at' => $now,
    'counts' => ['incoming' => 0, 'processing' => 0, 'quarantine' => 0],
];
$runtime = [
    'version' => 1,
    'antennas' => [
        'prod' => [
            'code' => 'hotel-1',
            'enabled' => true,
            'ingress_status_file' => $tmp . '/run/zigbee-ingress-status.json',
            'spool_status_file' => $tmp . '/run/zigbee-spool-status.json',
            'ingress_unit' => 'cerraduras-zigbee-ingress',
            'spool_unit' => 'cerraduras-zigbee-spool',
        ],
    ],
];
file_put_contents($tmp . '/run/zigbee-ingress-status.json', json_encode($ingress));
file_put_contents($tmp . '/run/zigbee-spool-status.json', json_encode($spool));
file_put_contents($tmp . '/antennas.json', json_encode($runtime));

$reader = static fn (): ZigbeePipelineStatusReader => new ZigbeePipelineStatusReader(
    $tmp,
    static fn (string $unit): ?bool => true,
    null,
    new AntennaRuntimeConfig($tmp . '/antennas.json')
);

// 1. Bridge offline derivado del ingress en runtime.
file_put_contents($tmp . '/run/zigbee-bridge-status.json', json_encode([
    'state' => 'offline',
    'state_at' => '2026-12-09T13:20:56.515Z',
]));
$snap = $reader()->readAll()['prod'] ?? [];
check('snapshot incluye bloque bridge', is_array($snap['bridge'] ?? null));
eq('bridge deriva zigbee-bridge-status.json', $snap['bridge']['state'] ?? null, 'offline');
eq('bridge conserva state_at', $snap['bridge']['state_at'] ?? null, '2026-12-09T13:20:56.515Z');
eq('ingress sigue conectado', $snap['connected'] ?? null, true);

// 2. Bridge ausente → null sin fallar.
@unlink($tmp . '/run/zigbee-bridge-status.json');
$snap = $reader()->readAll()['prod'] ?? [];
check('bridge ausente es null', array_key_exists('bridge', $snap) && $snap['bridge'] === null);

// 3. Bridge corrupto → null sin fallar.
file_put_contents($tmp . '/run/zigbee-bridge-status.json', '{esto no es json');
$snap = $reader()->readAll()['prod'] ?? [];
check('bridge corrupto es null', array_key_exists('bridge', $snap) && $snap['bridge'] === null);

// 4. Ingress inexistente → bridge null aunque el JSON exista.
@unlink($tmp . '/run/zigbee-bridge-status.json');
file_put_contents($tmp . '/run/zigbee-bridge-status.json', json_encode(['state' => 'offline']));
@unlink($tmp . '/run/zigbee-ingress-status.json');
$snap = $reader()->readAll()['prod'] ?? [];
check('sin ingress no se lee el bridge', array_key_exists('bridge', $snap) && $snap['bridge'] === null);

// Limpieza.
array_map('unlink', glob($tmp . '/run/*') ?: []);
@rmdir($tmp . '/run');
@unlink($tmp . '/antennas.json');
@rmdir($tmp);

echo "\nTotal: {$P} passed, {$F} failed\n\n";
exit($F === 0 ? 0 : 1);

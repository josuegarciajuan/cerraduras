<?php
declare(strict_types=1);

/**
 * F183 — RadarComponentStatusProvider.
 *
 * Separa salud, conectividad y presencia del radar. Lee snapshots reales de
 * `RadarStateStore` en un directorio temporal y un pipeline Zigbee simulado con
 * ficheros de estado. Sin BD, sin red y sin MQTT.
 *
 * Run: php tests/Unit/RadarComponentStatusProviderTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarStateStore;
use App\Infrastructure\Sensors\RadarComponentStatusProvider;
use App\Infrastructure\Sensors\ZigbeePipelineStatusReader;
use App\Infrastructure\Sensors\ZigbeePipelineStatusService;
use App\Infrastructure\Zigbee\AntennaRuntimeConfig;

$passed = 0;
$failed = 0;
function checkRadarStatus(bool $cond, string $message): void
{
    global $passed, $failed;
    $cond ? $passed++ : $failed++;
    echo ($cond ? 'PASS ' : 'FAIL ') . $message . "\n";
}

$tmp = sys_get_temp_dir() . '/radar-status-' . bin2hex(random_bytes(4));
mkdir($tmp . '/run', 0775, true);
register_shutdown_function(static function () use ($tmp): void {
    $files = glob($tmp . '/run/{,.}*', GLOB_BRACE) ?: [];
    foreach ($files as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    @rmdir($tmp . '/run');
    @rmdir($tmp);
});

$storeDir = $tmp . '/radar-state';
mkdir($storeDir, 0775, true);
$store = new RadarStateStore($storeDir);

/** @param array<string,mixed> $overrides */
function writePipeline(string $tmp, array $overrides = []): void
{
    $now = gmdate('Y-m-d\TH:i:s\Z');
    $ingress = array_replace([
        'enabled' => true,
        'connected' => true,
        'updated_at' => $now,
        'last_received_at' => $now,
        'last_error' => null,
    ], $overrides['ingress'] ?? []);
    $spool = array_replace([
        'updated_at' => $now,
        'last_processed_at' => $now,
        'counts' => ['incoming' => 0, 'processing' => 0, 'quarantine' => 0],
    ], $overrides['spool'] ?? []);
    file_put_contents($tmp . '/run/zigbee-ingress-status.json', json_encode($ingress));
    file_put_contents($tmp . '/run/zigbee-spool-status.json', json_encode($spool));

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
    file_put_contents($tmp . '/antennas.json', json_encode($runtime));
}

writePipeline($tmp);

/** @param array<string,mixed> $overrides */
function provider(string $tmp, bool $unitsActive = true): RadarComponentStatusProvider
{
    $reader = new ZigbeePipelineStatusReader(
        $tmp,
        static fn(string $unit): ?bool => $unitsActive,
        null,
        new AntennaRuntimeConfig($tmp . '/antennas.json')
    );
    return new RadarComponentStatusProvider(
        new RadarStateStore($tmp . '/radar-state'),
        new ZigbeePipelineStatusService($reader, null, 180)
    );
}

/** @param array<string,mixed> $overrides */
function radarDevice(array $overrides = []): array
{
    return array_replace([
        'id' => 1638,
        'kind' => 'PRESENCE',
        'transport' => 'ZIGBEE2MQTT',
        'last_seen_at' => gmdate('Y-m-d H:i:s', time() - 86400),
        'online_state' => null,
        'online_probed_at' => null,
        'meta' => ['mqtt_profile' => 'prod'],
    ], $overrides);
}

$now = time();
$nowMs = $now * 1000;

/* ── 1. ABSENT reciente: verde y sin presencia ───────────────────────── */
$store->ingest(1001, 10, 'ABSENT', null, $nowMs, $nowMs);
$status = provider($tmp)->forDevice(radarDevice(['id' => 1001]), $now);
checkRadarStatus($status['state'] === 'ok', 'ABSENT reciente es ok');
checkRadarStatus($status['reason'] === null, 'ABSENT reciente no informa motivo');
checkRadarStatus($status['presence'] === 'absent', 'ABSENT reciente informa sin presencia');
checkRadarStatus($status['telemetry_health'] === 'ok', 'la telemetría es ok');
checkRadarStatus($status['source'] === 'radar_frame', 'la fuente es la trama del radar');
checkRadarStatus($status['connectivity'] === 'unknown', 'sin availability la conectividad es desconocida');
checkRadarStatus(is_int($status['age_seconds']) && $status['age_seconds'] <= 1, 'la edad sale de la recepción');

/* ── 2. PRESENT reciente: verde con presencia ───────────────────────── */
$store->ingest(1002, 10, 'PRESENT', null, $nowMs, $nowMs);
$status = provider($tmp)->forDevice(radarDevice(['id' => 1002]), $now);
checkRadarStatus($status['state'] === 'ok', 'PRESENT reciente es ok');
checkRadarStatus($status['presence'] === 'present', 'PRESENT reciente informa presencia');

/* ── 3. last_seen_at antiguo no degrada si hay tramas vivas ─────────── */
$status = provider($tmp)->forDevice(radarDevice([
    'id' => 1001,
    'last_seen_at' => gmdate('Y-m-d H:i:s', $now - 86400),
]), $now);
checkRadarStatus($status['state'] === 'ok', 'last_seen_at antiguo no rompe el radar');
checkRadarStatus($status['age_seconds'] <= 1, 'la edad ignora last_seen_at');

/* ── 4. Telemetría obsoleta: ámbar, nunca rojo ──────────────────────── */
$oldMs = ($now - 7200) * 1000;
$store->ingest(1003, 10, 'ABSENT', null, $oldMs, $oldMs);
$status = provider($tmp)->forDevice(radarDevice(['id' => 1003]), $now);
checkRadarStatus($status['state'] === 'warning', 'telemetría obsoleta es warning');
checkRadarStatus($status['reason'] === 'telemetry_stale', 'telemetría obsoleta informa el motivo');
checkRadarStatus($status['presence'] === 'unknown', 'telemetría obsoleta no inventa presencia');

/* ── 5. Sin snapshot: ámbar ─────────────────────────────────────────── */
$status = provider($tmp)->forDevice(radarDevice(['id' => 9999]), $now);
checkRadarStatus($status['state'] === 'warning', 'sin snapshot es warning');
checkRadarStatus($status['reason'] === 'no_radar_snapshot', 'sin snapshot informa el motivo');
checkRadarStatus($status['source'] === 'none', 'sin snapshot no hay fuente');

/* ── 6. Availability offline fresca: rojo ───────────────────────────── */
$status = provider($tmp)->forDevice(radarDevice([
    'id' => 1001,
    'online_state' => 0,
    'online_probed_at' => gmdate('Y-m-d H:i:s', $now - 5),
]), $now);
checkRadarStatus($status['state'] === 'error', 'availability offline fresca es rojo');
checkRadarStatus($status['reason'] === 'availability_offline', 'rojo informa availability_offline');
checkRadarStatus($status['connectivity'] === 'offline', 'rojo informa conectividad offline');

/* ── 7. Availability offline antigua: no es rojo ────────────────────── */
$status = provider($tmp)->forDevice(radarDevice([
    'id' => 1001,
    'online_state' => 0,
    'online_probed_at' => gmdate('Y-m-d H:i:s', $now - 3600),
]), $now);
checkRadarStatus($status['state'] !== 'error', 'availability offline antigua no pinta rojo');

/* ── 8. Availability online sin telemetría: ámbar explicado ─────────── */
$status = provider($tmp)->forDevice(radarDevice([
    'id' => 1003,
    'online_state' => 1,
    'online_probed_at' => gmdate('Y-m-d H:i:s', $now - 5),
]), $now);
checkRadarStatus($status['state'] === 'warning', 'conectado sin tramas es warning');
checkRadarStatus($status['reason'] === 'online_without_telemetry', 'informa online_without_telemetry');
checkRadarStatus($status['connectivity'] === 'online', 'informa conectividad online');

/* ── 9. Pipeline detenido y sin tramas: pipeline_unavailable ────────── */
$status = provider($tmp, false)->forDevice(radarDevice(['id' => 9999]), $now);
checkRadarStatus($status['state'] === 'warning', 'pipeline detenido es warning');
checkRadarStatus($status['reason'] === 'pipeline_unavailable', 'pipeline detenido informa el motivo');

/* ── 10. El radar vivo manda aunque el pipeline esté detenido ───────── */
$status = provider($tmp, false)->forDevice(radarDevice(['id' => 1001]), $now);
checkRadarStatus($status['state'] === 'ok', 'un radar con tramas vivas sigue verde');

/* ── 11. Sin E/S de red ni MQTT ─────────────────────────────────────── */
$source = (string) file_get_contents(__DIR__ . '/../../src/Infrastructure/Sensors/RadarComponentStatusProvider.php');
checkRadarStatus(!preg_match('/curl_|fsockopen|shell_exec|MQTT|mqtt/i', $source), 'el proveedor no hace E/S de red ni MQTT');
checkRadarStatus(str_contains($source, 'RadarStateStore'), 'el proveedor usa el estado vivo del radar');
checkRadarStatus(str_contains($source, 'last_received_at_ms'), 'la salud sale de la recepción, no de last_seen_at');

$service = (string) file_get_contents(__DIR__ . '/../../src/Domain/Rooms/RoomControlStatusService.php');
checkRadarStatus(str_contains($service, 'RadarComponentStatusProvider'), 'el servicio de salas usa el proveedor F183');
checkRadarStatus(str_contains($service, 'radar_status'), 'el radar viaja con su estado vivo');

echo "\n";
echo ($failed === 0 ? 'OK' : 'FAIL') . " — {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);

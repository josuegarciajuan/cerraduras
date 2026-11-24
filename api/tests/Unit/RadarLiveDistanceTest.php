<?php
declare(strict_types=1);

/**
 * F125.1.6 / F125.1.7 — evidencia DP9 (distancia actual) de Radar Studio.
 *
 * Regresión del incidente HOTEL1 (2026-11-24): el radar publica `PRESENT` con
 * DP9 0,94 m y, al pasar a `ABSENT`, Zigbee2MQTT sigue reenviando
 * `target_distance: 0.94` con el MISMO marcador DP9. El sistema lo presentaba
 * como eco actual porque mezclaba esa distancia con la edad del último DP1.
 *
 * Run: php tests/Unit/RadarLiveDistanceTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Sensors\RadarLiveDistance;

$P = 0; $F = 0;
function ok(string $m): void { global $P; $P++; echo "  ✅ {$m}\n"; }
function ko(string $m): void { global $F; $F++; echo "  ❌ {$m}\n"; }
function same(string $m, mixed $a, mixed $e): void
{
    $a === $e ? ok($m) : ko($m . ' — expected ' . var_export($e, true) . ', got ' . var_export($a, true));
}
function near(string $m, ?float $a, ?float $e, float $tol = 0.001): void
{
    if ($a === null || $e === null) {
        same($m, $a, $e);
        return;
    }
    abs($a - $e) <= $tol ? ok($m) : ko($m . ' — expected ' . $e . ', got ' . $a);
}

$now = '2026-11-24T15:46:00.000Z';
$deviceId = 1339;
$configKey = 'f10e7d8d879295c6204975295a6c0246e34bac324762bc8b5a7282ba64822802';

function report(string $receivedAt, float $distance = 0.94, int $deviceId = 1339, ?string $configKey = 'f10e7d8d879295c6204975295a6c0246e34bac324762bc8b5a7282ba64822802', string $marker = 'v1|mwm4iz83|4706|0.940|push'): array
{
    return [
        'distance_m' => $distance,
        'received_at' => $receivedAt,
        'marker' => $marker,
        'device_id' => $deviceId,
        'config_key' => $configKey,
    ];
}

// ── Caso base ────────────────────────────────────────────────────────────
$fresh = RadarLiveDistance::evidence(
    report('2026-11-24T15:45:56.000Z'),
    30,
    $now,
    $deviceId,
    $configKey
);
near('DP9 fresca: distancia', $fresh['distance_m'], 0.94);
same('DP9 fresca: edad', $fresh['age_seconds'], 4);
same('DP9 fresca: fresca', $fresh['fresh'], true);
same('DP9 fresca: origen', $fresh['source'], RadarLiveDistance::SOURCE_DP9_REPORT);
same('DP9 fresca: marcador', $fresh['marker'], 'v1|mwm4iz83|4706|0.940|push');
same('DP9 fresca: mismo dispositivo', $fresh['same_device'], true);
same('DP9 fresca: misma configuración', $fresh['same_config'], true);

// ── Regresión F125.1.7: eco antiguo con DP1 reciente ─────────────────────
// El DP1 se sigue recibiendo cada pocos segundos, pero el eco de 0,94 m es de
// hace 40 s. Debe caducar aunque existan reportes DP1 nuevos.
$expired = RadarLiveDistance::evidence(
    report('2026-11-24T15:45:20.000Z'),
    30,
    $now,
    $deviceId,
    $configKey
);
same('eco caducado: fresh=false', $expired['fresh'], false);
same('eco caducado: edad real', $expired['age_seconds'], 40);
near('eco caducado: distancia se conserva para diagnóstico', $expired['distance_m'], 0.94);
same('eco caducado: origen se conserva', $expired['source'], RadarLiveDistance::SOURCE_DP9_REPORT);

// ── El radar sustituido no puede aportar evidencia ───────────────────────
$otherDevice = RadarLiveDistance::evidence(
    report('2026-11-24T15:45:58.000Z', 0.94, 1234),
    30,
    $now,
    $deviceId,
    $configKey
);
same('otro dispositivo: se descarta', $otherDevice['distance_m'], null);
same('otro dispositivo: same_device=false', $otherDevice['same_device'], false);
same('otro dispositivo: no fresca', $otherDevice['fresh'], false);

// ── Otra configuración (perfil anterior) tampoco vale ────────────────────
$otherConfig = RadarLiveDistance::evidence(
    report('2026-11-24T15:45:58.000Z', 0.94, $deviceId, 'sha-otra-config'),
    30,
    $now,
    $deviceId,
    $configKey
);
same('otra configuración: se descarta', $otherConfig['distance_m'], null);
same('otra configuración: same_config=false', $otherConfig['same_config'], false);

$nullConfig = RadarLiveDistance::evidence(
    report('2026-11-24T15:45:58.000Z', 0.94, $deviceId, null),
    30,
    $now,
    $deviceId,
    $configKey
);
same('configuración desconocida con huella vigente: se descarta', $nullConfig['distance_m'], null);

// ── Valores imposibles ───────────────────────────────────────────────────
same('distancia cero no es medición', RadarLiveDistance::evidence(
    report('2026-11-24T15:45:58.000Z', 0.0), 30, $now, $deviceId, $configKey
)['distance_m'], null);
same('distancia negativa no es medición', RadarLiveDistance::evidence(
    report('2026-11-24T15:45:58.000Z', -1.0), 30, $now, $deviceId, $configKey
)['distance_m'], null);
same('sin hora propia no hay evidencia', RadarLiveDistance::evidence(
    report('', 0.94), 30, $now, $deviceId, $configKey
)['distance_m'], null);
same('sin reporte no hay evidencia', RadarLiveDistance::evidence(
    null, 30, $now, $deviceId, $configKey
)['distance_m'], null);

// ── Desfase de reloj y umbrales ──────────────────────────────────────────
$future = RadarLiveDistance::evidence(
    report('2026-11-24T15:46:01.000Z'),
    30,
    $now,
    $deviceId,
    $configKey
);
near('desfase de reloj no invalida', $future['distance_m'], 0.94);
same('desfase de reloj: edad 0', $future['age_seconds'], 0);

$clampedMax = RadarLiveDistance::evidence(
    report('2026-11-24T15:38:00.000Z'),
    999,
    $now,
    $deviceId,
    $configKey
);
same('umbral máximo se acota a 5 minutos', $clampedMax['max_age_seconds'], 300);
same('umbral máximo: eco de 8 min descartado', $clampedMax['fresh'], false);

$clampedMin = RadarLiveDistance::evidence(
    report('2026-11-24T15:45:57.000Z'),
    0,
    $now,
    $deviceId,
    $configKey
);
same('umbral mínimo se acota a 5 segundos', $clampedMin['max_age_seconds'], 5);
same('umbral mínimo: eco de 3 s aceptado', $clampedMin['fresh'], true);

// ── Guardia de regresión sobre el servicio en vivo ───────────────────────
$liveSource = file_get_contents(__DIR__ . '/../../src/Infrastructure/Sensors/RadarLiveService.php') ?: '';
same('F125.1.7: /radar/live NO usa settings[target_distance] como evidencia',
    str_contains($liveSource, "settings['target_distance']"), false);
same('F125.1.7: /radar/live consulta la DP9 por dispositivo',
    str_contains($liveSource, 'latestPositiveForDevice'), true);
same('F125.1.7: /radar/live publica distance_evidence',
    str_contains($liveSource, "'distance_evidence' =>"), true);

$repoSource = file_get_contents(__DIR__ . '/../../src/Domain/Sensors/RadarDistanceReportRepository.php') ?: '';
same('F125.1.7: el repositorio filtra por device_id',
    str_contains($repoSource, 'AND device_id = :device_id'), true);

echo "\nTotal: {$P} passed, {$F} failed\n";
exit($F === 0 ? 0 : 1);

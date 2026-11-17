<?php
declare(strict_types=1);

/**
 * F142.1 — contrato de la política de consistencia en la ruta real:
 * store → assessment → buffer → señal de ocupación.
 *
 * Run: php tests/Unit/RadarDistanceConsistencyContractTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarDistanceConsistencyControl as C;
use App\Domain\Radar\RadarOccupancySignal;
use App\Domain\Radar\RadarStateStore;
use App\Domain\Radar\RadarTraits;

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

function env(array $values): void
{
    foreach ($values as $key => $value) {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
            continue;
        }
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

const NOW = 1_700_000_000_000;

$settings = [
    'maximum_range' => 1.5,
    'minimum_range' => 0.6,
    'radar_sensitivity' => 6,
    'detection_delay' => 0.1,
    'fading_time' => 15,
];

function traits(bool $enabled, float $max = 1.5): array
{
    return (new RadarTraits(
        'test-model',
        'sparse',
        0.2,
        30.0,
        true,
        1.5,
        3.0,
        1700,
        30.0,
        [],
        [
            'enabled' => $enabled,
            'window_s' => 15,
            'min_span_s' => 8,
            'min_samples' => 5,
            'outside_fraction' => 0.8,
            'inside_grace_s' => 3,
        ]
    ))->toArray();
}

/**
 * Ingiere un episodio: DP1 PRESENT + N muestras DP9 (2.6–3.4 m) repartidas.
 */
function ingestOutsideEpisode(RadarStateStore $store, array $settings, array $traits, int $deviceId, int $roomId): void
{
    $start = NOW - 12_000;
    $store->ingest(
        $deviceId,
        $roomId,
        'PRESENT',
        [
            'settings' => $settings,
            'traits' => $traits,
            'presence_report' => ['marker' => 'p1|s|1|PRESENT|push'],
            'distance_report' => [
                'marker' => 'v1|s|1|2.600|push',
                'distance_m' => 2.6,
                'config_key' => \App\Domain\Radar\RadarConfigurationFingerprint::fromSettings($settings),
            ],
        ],
        $start,
        $start,
        ['traits' => $traits]
    );
    for ($i = 2; $i <= 9; $i++) {
        $at = NOW - 12_000 + $i * 1_300;
        $distance = 2.6 + $i * 0.1;
        $store->ingest(
            $deviceId,
            $roomId,
            'PRESENT',
            [
                'settings' => $settings,
                'traits' => $traits,
                'presence_report' => ['marker' => 'p1|s|1|PRESENT|push'],
                'distance_report' => [
                    'marker' => 'v1|s|' . $i . '|' . number_format($distance, 3, '.', '') . '|push',
                    'distance_m' => $distance,
                    'config_key' => \App\Domain\Radar\RadarConfigurationFingerprint::fromSettings($settings),
                ],
            ],
            $at,
            $at,
            ['traits' => $traits]
        );
    }
}

function makeStore(): array
{
    $dir = sys_get_temp_dir() . '/radar-consistency-' . bin2hex(random_bytes(5));
    mkdir($dir, 0775, true);

    return [$dir, new RadarStateStore($dir)];
}

// ── Shadow (por defecto) ────────────────────────────────────────────────
env([
    'RADAR_DISTANCE_CONSISTENCY_MODE' => 'shadow',
    'F139_RADAR_AUTHORITY_ENABLED' => 'true',
    'F139_RADAR_AUTHORITY_MODE' => 'enforce',
    'F139_RADAR_AUTHORITY_ROOMS' => '201',
]);

[$dir, $store] = makeStore();
ingestOutsideEpisode($store, $settings, traits(true), 601, 201);
$snapshot = $store->snapshot(601);
$block = $snapshot['assessment']['distance_consistency'] ?? null;
check('store: bloque de consistencia persistido', is_array($block));
check('store: contradicción detectada', ($block['status'] ?? '') === 'contradicted', (string) ($block['status'] ?? '?'));
check('store: shadow effective=PRESENT', ($block['effective_signal'] ?? '') === 'PRESENT');
check('store: shadow would=UNKNOWN', ($block['would_signal'] ?? '') === 'UNKNOWN');
check('store: esquema canónico', ($block['config_scheme'] ?? '') === 'sha256-v1');
check('store: rasgos persistidos', is_array($snapshot['traits'] ?? null));

$signal = RadarOccupancySignal::fromArray($snapshot['assessment']);
check('shadow: la señal operativa no cambia', $signal->signal === 'PRESENT', $signal->signal);

$view = $store->bufferView(601, NOW);
check('bufferView: expone consistency', is_array($view['consistency'] ?? null));
check('bufferView: misma decisión que el assessment', ($view['consistency']['status'] ?? '') === ($block['status'] ?? ''));

// ── Enforce ─────────────────────────────────────────────────────────────
env(['RADAR_DISTANCE_CONSISTENCY_MODE' => 'enforce']);
[$dir2, $store2] = makeStore();
ingestOutsideEpisode($store2, $settings, traits(true), 602, 201);
$snapshot2 = $store2->snapshot(602);
$block2 = $snapshot2['assessment']['distance_consistency'] ?? [];
check('enforce: contradicción', ($block2['status'] ?? '') === 'contradicted');
check('enforce: effective_mode', ($block2['effective_mode'] ?? '') === 'enforce');
check('enforce: effective_signal UNKNOWN', ($block2['effective_signal'] ?? '') === 'UNKNOWN');
$signal2 = RadarOccupancySignal::fromArray($snapshot2['assessment']);
check('enforce: señal UNKNOWN', $signal2->signal === 'UNKNOWN', $signal2->signal);
check('enforce: nunca ABSENT', !$signal2->isAbsent());
check('enforce: motivo distance_contradiction', in_array('distance_contradiction', $signal2->reasons, true));

// ── Sala fuera de allowlist: aunque se pida enforce, no gobierna ────────
[$dir3, $store3] = makeStore();
ingestOutsideEpisode($store3, $settings, traits(true), 603, 14);
$snapshot3 = $store3->snapshot(603);
$block3 = $snapshot3['assessment']['distance_consistency'] ?? [];
check('fuera de allowlist: modo efectivo shadow', ($block3['effective_mode'] ?? '') === 'shadow', (string) ($block3['effective_mode'] ?? '?'));
check('fuera de allowlist: no gobierna', RadarOccupancySignal::fromArray($snapshot3['assessment'])->signal === 'PRESENT');

// ── Rasgo deshabilitado (ZY/legacy) → no se evalúa ──────────────────────
[$dir4, $store4] = makeStore();
ingestOutsideEpisode($store4, $settings, traits(false), 604, 201);
$snapshot4 = $store4->snapshot(604);
$block4 = $snapshot4['assessment']['distance_consistency'] ?? [];
check('rasgo deshabilitado → disabled', ($block4['status'] ?? '') === 'disabled', (string) ($block4['status'] ?? '?'));
check('rasgo deshabilitado no altera la señal', RadarOccupancySignal::fromArray($snapshot4['assessment'])->signal === 'PRESENT');

// ── Presencia interior: coherencia, no contradicción ────────────────────
[$dir5, $store5] = makeStore();
$insideTraits = traits(true);
$store5->ingest(605, 201, 'PRESENT', [
    'settings' => $settings,
    'traits' => $insideTraits,
    'presence_report' => ['marker' => 'p1|i|1|PRESENT|push'],
    'distance_report' => ['marker' => 'v1|i|1|1.000|push', 'distance_m' => 1.0,
        'config_key' => \App\Domain\Radar\RadarConfigurationFingerprint::fromSettings($settings)],
], NOW - 12_000, NOW - 12_000, ['traits' => $insideTraits]);
for ($i = 2; $i <= 9; $i++) {
    $at = NOW - 12_000 + $i * 1_300;
    $store5->ingest(605, 201, 'PRESENT', [
        'settings' => $settings,
        'traits' => $insideTraits,
        'presence_report' => ['marker' => 'p1|i|1|PRESENT|push'],
        'distance_report' => ['marker' => 'v1|i|' . $i . '|1.100|push', 'distance_m' => 1.1,
            'config_key' => \App\Domain\Radar\RadarConfigurationFingerprint::fromSettings($settings)],
    ], $at, $at, ['traits' => $insideTraits]);
}
$inside = $store5->snapshot(605)['assessment']['distance_consistency'] ?? [];
check('presencia interior → coherente', ($inside['status'] ?? '') === 'consistent', (string) ($inside['status'] ?? '?'));
check('presencia interior mantiene PRESENT', RadarOccupancySignal::fromArray($store5->snapshot(605)['assessment'])->signal === 'PRESENT');

// ── Sin DP9: evidencia insuficiente (nunca ausencia) ────────────────────
[$dir6, $store6] = makeStore();
$store6->ingest(606, 201, 'PRESENT', [
    'settings' => $settings,
    'traits' => traits(true),
    'presence_report' => ['marker' => 'p1|d|1|PRESENT|push'],
], NOW - 1_000, NOW - 1_000, ['traits' => traits(true)]);
$noDp9 = $store6->snapshot(606)['assessment']['distance_consistency'] ?? [];
check('sin DP9 → insuficiente', ($noDp9['status'] ?? '') === 'insufficient', (string) ($noDp9['status'] ?? '?'));
check('sin DP9 no degrada la presencia', RadarOccupancySignal::fromArray($store6->snapshot(606)['assessment'])->signal === 'PRESENT');

env([
    'RADAR_DISTANCE_CONSISTENCY_MODE' => null,
    'F139_RADAR_AUTHORITY_ENABLED' => null,
    'F139_RADAR_AUTHORITY_MODE' => null,
    'F139_RADAR_AUTHORITY_ROOMS' => null,
]);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

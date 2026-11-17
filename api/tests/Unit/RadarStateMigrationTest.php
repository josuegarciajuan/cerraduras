<?php
declare(strict_types=1);

/**
 * F142.1 — migración segura del estado de radar (v2 SHA-1 → v3 SHA-256).
 *
 * Run: php tests/Unit/RadarStateMigrationTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarConfigurationFingerprint as F;
use App\Domain\Radar\RadarProfile;
use App\Domain\Radar\RadarStateStore;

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

$settings = [
    'maximum_range' => 1.5,
    'minimum_range' => 0.6,
    'radar_sensitivity' => 6,
    'detection_delay' => 0.1,
    'fading_time' => 15,
];
$canonical = F::fromSettings($settings);
$legacy = substr(sha1('configuracion-antigua'), 0, 32);
$now = 1_700_000_000_000;

function makeStore(): array
{
    $dir = sys_get_temp_dir() . '/radar-mig-' . bin2hex(random_bytes(5));
    mkdir($dir, 0775, true);

    return [$dir, new RadarStateStore($dir)];
}

function writeSnapshot(string $dir, int $deviceId, array $state): string
{
    $file = $dir . '/device-' . $deviceId . '.json';
    file_put_contents($file, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

    return $file;
}

function legacySnapshot(int $deviceId, string $configKey, int $nowMs): array
{
    return [
        'version' => 2,
        'device_id' => $deviceId,
        'room_id' => 201,
        'revision' => 41,
        'last_event_at_ms' => $nowMs,
        'last_received_at_ms' => $nowMs,
        'last_presence_value' => 'PRESENT',
        'last_distance_m' => 2.4,
        'last_distance_at_ms' => $nowMs,
        'markers' => [
            'presence' => 'p1|s|7|PRESENT|push',
            'distance' => 'v1|s|7|2.400|push',
        ],
        'profile' => [
            'maximum_range' => 1.5,
            'minimum_range' => 0.6,
            'tolerance' => 0.2,
            'fading_time' => 15,
            'config_key' => $configKey,
        ],
        'buffer' => [
            'intervals' => [
                ['from' => $nowMs - 60_000, 'to' => null],
            ],
            'distances' => [
                ['at' => $nowMs - 2_000, 'distance' => 2.4, 'zone' => 'outside', 'config_key' => $configKey],
                ['at' => $nowMs - 4_000, 'distance' => 3.1, 'zone' => 'outside', 'config_key' => $configKey],
            ],
            'last_settings_at' => null,
            'last_event_at' => $nowMs,
            'first_event_at' => $nowMs - 60_000,
            'presence_transitions' => 1,
        ],
        'diagnostics' => [
            'ignored_stale_frames' => 0,
            'duplicate_frames' => 0,
            'last_store_reason' => 'applied',
        ],
    ];
}

// ── Migración de una clave SHA-1 ─────────────────────────────────────────
[$dir, $store] = makeStore();
$file = writeSnapshot($dir, 501, legacySnapshot(501, $legacy, $now));
$before = file_get_contents($file);

$snapshot = $store->snapshot(501);
check('snapshot legado legible', is_array($snapshot));
check('versión migrada a v3', (int) ($snapshot['version'] ?? 0) === 3, (string) ($snapshot['version'] ?? '?'));
check('esquema legacy detectado', ($snapshot['config_key_scheme'] ?? '') === F::SCHEME_LEGACY, (string) ($snapshot['config_key_scheme'] ?? ''));
check('clave legada archivada', ($snapshot['diagnostics']['legacy_config_key'] ?? '') === $legacy);
check('migración pendiente de trama nueva', ($snapshot['diagnostics']['config_key_migration'] ?? '') === 'awaiting_fresh_settings');
check('DP1 conservado', ($snapshot['last_presence_value'] ?? '') === 'PRESENT');
check('intervalos DP1 conservados', count((array) ($snapshot['buffer']['intervals'] ?? [])) === 1);
check('DP9 legadas invalidadas', (array) ($snapshot['buffer']['distances'] ?? []) === []);
check('revisión intacta', (int) ($snapshot['revision'] ?? 0) === 41);
check('marcadores intactos', ($snapshot['markers']['distance'] ?? '') === 'v1|s|7|2.400|push');
check('la lectura pura NO reescribe el fichero', file_get_contents($file) === $before);

$assessment = $store->assess(501, $now + 1_000);
check('la evaluación existe tras migrar', $assessment !== null);
check('el assessment no usa la clave legada para decidir', ($assessment->distanceConsistency['config_scheme'] ?? '') === F::SCHEME_NONE
    || ($assessment->distanceConsistency['status'] ?? '') !== 'contradicted');

// Primera trama fresca con ajustes: se adopta la huella canónica.
$ingest = $store->ingest(
    501,
    201,
    'PRESENT',
    [
        'settings' => $settings,
        'presence_report' => ['marker' => 'p1|s|8|PRESENT|push'],
        'distance_report' => [
            'marker' => 'v1|s|8|2.500|push',
            'distance_m' => 2.5,
            'config_key' => $canonical,
        ],
    ],
    $now + 2_000,
    $now + 2_000
);
check('la trama fresca se aplica', $ingest->accepted === true);
$snapshot = $store->snapshot(501);
check('huella canónica adoptada', ($snapshot['profile']['config_key'] ?? '') === $canonical);
check('esquema sha256-v1', ($snapshot['config_key_scheme'] ?? '') === F::SCHEME);
check('migración completada', ($snapshot['diagnostics']['config_key_migration'] ?? '') === 'migrated_on_fresh_frame');
$distances = (array) ($snapshot['buffer']['distances'] ?? []);
check('la DP9 de la nueva configuración sobrevive', count($distances) === 1, json_encode($distances));
check('la DP9 nueva lleva la huella canónica', ($distances[0]['config_key'] ?? '') === $canonical);

// ── Snapshot ya canónico: no se toca ─────────────────────────────────────
[$dir2, $store2] = makeStore();
$ok = legacySnapshot(502, $canonical, $now);
writeSnapshot($dir2, 502, $ok);
$snapshot2 = $store2->snapshot(502);
check('clave canónica se conserva', ($snapshot2['profile']['config_key'] ?? '') === $canonical);
check('sus DP9 se conservan', count((array) ($snapshot2['buffer']['distances'] ?? [])) === 2);
check('esquema canónico', ($snapshot2['config_key_scheme'] ?? '') === F::SCHEME);

// ── Snapshot corrupto / versión futura: nunca inventa ausencia ───────────
[$dir3, $store3] = makeStore();
writeSnapshot($dir3, 503, ['version' => 99, 'device_id' => 503, 'room_id' => 201, 'revision' => 3]);
$future = $store3->assess(503, $now);
check('versión futura no produce ausencia', $future === null || !$future->isPresent());

[$dir4, $store4] = makeStore();
file_put_contents($dir4 . '/device-504.json', "{esto no es json");
check('json corrupto se ignora', $store4->snapshot(504) === null);

// ── Perfil sin clave: la política no puede decidir ───────────────────────
$profile = RadarProfile::fromSettings(['maximum_range' => 1.5]);
check('perfil parcial produce una clave (no vacía)', is_string($profile->configKey) && $profile->configKey !== '');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

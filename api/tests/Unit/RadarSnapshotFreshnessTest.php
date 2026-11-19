<?php
declare(strict_types=1);

/**
 * F139.1/F125.1.4 — la frescura del radar no puede depender de la allowlist de
 * autoridad.
 *
 * F139 solo persiste transiciones: una sala estable en ABSENT deja
 * `last_presence_event_at` congelado. El estado real está en RadarStateStore.
 * `RadarSnapshotProjector::forRoom($room, false)` debe proyectarlo para
 * cualquier sala con radar, sin conceder autoridad de ocupación.
 *
 * Run:
 *   php tests/Unit/RadarSnapshotFreshnessTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Radar\RadarAssessmentProviderInterface;
use App\Infrastructure\Sensors\RadarSnapshotProjector;

$pass = 0;
$fail = 0;

function ok(string $label): void { global $pass; $pass++; echo "  PASS  {$label}\n"; }
function bad(string $label, string $detail = ''): void { global $fail; $fail++; echo "  FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n"; }

final class FakeRadarAssessmentProvider implements RadarAssessmentProviderInterface
{
    public ?array $assessment;

    public function __construct(?array $assessment)
    {
        $this->assessment = $assessment;
    }

    public function forRoom(int $roomId): ?array
    {
        return $this->assessment;
    }
}

function projectorWith(RadarAssessmentProviderInterface $provider, int $nowMs): RadarSnapshotProjector
{
    $ref = new ReflectionClass(RadarSnapshotProjector::class);
    $projector = $ref->newInstanceWithoutConstructor();
    $providerProp = $ref->getProperty('provider');
    $providerProp->setAccessible(true);
    $providerProp->setValue($projector, $provider);
    $nowProp = $ref->getProperty('nowMs');
    $nowProp->setAccessible(true);
    $nowProp->setValue($projector, $nowMs);
    return $projector;
}

// Sin autoridad F139.1: la proyección antigua devuelve null; la de frescura no.
putenv('F139_RADAR_AUTHORITY_ENABLED=false');
putenv('F139_RADAR_AUTHORITY_ROOMS=');

$nowMs = 1_700_000_000_000;
$fresh = [
    'device_id' => 438,
    'level' => 'none',
    'health' => 'ok',
    'zone' => 'inside',
    'revision' => 7,
    'last_frame_age_seconds' => 0,
    'presence_fraction' => 0.0,
    'config_key' => 'cfg-1',
    'reasons' => [],
    'distance_consistency' => null,
];
$projector = projectorWith(new FakeRadarAssessmentProvider($fresh), $nowMs);

($projector->forRoom(12) === null)
    ? ok('sin autoridad y por defecto → null (comportamiento previo)')
    : bad('sin autoridad y por defecto', json_encode($projector->forRoom(12)));

$block = $projector->forRoom(12, false);
if (is_array($block) && ($block['stale'] ?? null) === false
    && ($block['level'] ?? null) === 'none'
    && ($block['last_frame_age_seconds'] ?? null) === 0
    && ($block['signal'] ?? null) === 'ABSENT') {
    ok('sin autoridad y requireAuthority=false → bloque fresco ABSENT');
} else {
    bad('proyección de frescura sin autoridad', json_encode($block));
}

// Sin dispositivo PRESENCE: no se inventa un bloque de radar.
$empty = projectorWith(new FakeRadarAssessmentProvider(null), $nowMs);
($empty->forRoom(12, false) === null)
    ? ok('sin radar registrado → null (fallback al evento)')
    : bad('sin radar registrado', json_encode($empty->forRoom(12, false)));

// Sala con autoridad: se conserva el bloque unavailable si no hay snapshot.
putenv('F139_RADAR_AUTHORITY_ENABLED=true');
putenv('F139_RADAR_AUTHORITY_MODE=shadow');
putenv('F139_RADAR_AUTHORITY_ROOMS=12');
$authority = projectorWith(new FakeRadarAssessmentProvider(null), $nowMs);
$unavailable = $authority->forRoom(12);
if (is_array($unavailable) && ($unavailable['health'] ?? null) === 'unavailable'
    && ($unavailable['stale'] ?? null) === true) {
    ok('con autoridad y sin snapshot → unavailable (comportamiento previo)');
} else {
    bad('con autoridad y sin snapshot', json_encode($unavailable));
}

putenv('F139_RADAR_AUTHORITY_ENABLED=false');
putenv('F139_RADAR_AUTHORITY_ROOMS=');

$total = $pass + $fail;
echo "\n" . ($fail === 0 ? '✅' : '❌') . " RadarSnapshotFreshness: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);

/**
 * F181 — dos radares por sala STANDARD.
 *
 * Cubre la fusión pura, el estado por radar en la sesión y la resolución única.
 *
 * Run: php tests/Unit/RoomRadarFusionTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';
require __DIR__ . '/../../src/Domain/Radar/RadarAssessment.php';
require __DIR__ . '/../../src/Domain/Radar/StandardRadarHealth.php';
require __DIR__ . '/../../src/Domain/Radar/RadarOccupancySignalResult.php';
require __DIR__ . '/../../src/Domain/Radar/RadarOccupancySignal.php';
require __DIR__ . '/../../src/Domain/Radar/RoomRadarFusion.php';
require __DIR__ . '/../../src/Domain/Radar/RadarDeviceState.php';

use App\Domain\Radar\RadarDeviceState;
use App\Domain\Radar\RoomRadarFusion;
use App\Domain\Radar\StandardRadarHealth;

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

/**
 * @return array<string,mixed>
 */
function assessment(string $level, string $health, array $reasons = [], ?int $age = 1): array
{
    return [
        'level' => $level,
        'health' => $health,
        'zone' => 'inside',
        'presence_fraction' => $level === 'confirmed' ? 1.0 : 0.0,
        'reasons' => $reasons,
        'revision' => 5,
        'last_frame_age_seconds' => $age,
        'last_presence_value' => $level === 'none' ? 'ABSENT' : 'PRESENT',
    ];
}

echo "F181 · RoomRadarFusion\n";

// 1. Un solo radar: comportamiento idéntico al actual.
$one = RoomRadarFusion::fuse([
    ['device_id' => 10, 'label' => 'Radar 1', 'assessment' => assessment('confirmed', 'ok')],
]);
check('un radar PRESENT → PRESENT', $one['signal'] === 'PRESENT');
check('un radar PRESENT → salud ok', $one['health'] === 'ok');
check('un radar PRESENT → decide ese radar', $one['deciding_device_id'] === 10);

$oneAbsent = RoomRadarFusion::fuse([
    ['device_id' => 10, 'assessment' => assessment('none', 'ok')],
]);
check('un radar ABSENT → ABSENT', $oneAbsent['signal'] === 'ABSENT');
check('un radar ABSENT → motivo all_absent', in_array('all_absent', $oneAbsent['reasons'], true));

// 2. Dos radares: basta uno para ocupar.
$anyPresent = RoomRadarFusion::fuse([
    ['device_id' => 10, 'assessment' => assessment('none', 'ok')],
    ['device_id' => 11, 'assessment' => assessment('probable', 'ok')],
]);
check('A ausente + B presente → PRESENT', $anyPresent['signal'] === 'PRESENT');
check('decide el radar que detecta', $anyPresent['deciding_device_id'] === 11);
check('motivo any_present', in_array('any_present', $anyPresent['reasons'], true));

// 3. Dos radares: vaciar exige los dos.
$bothAbsent = RoomRadarFusion::fuse([
    ['device_id' => 10, 'assessment' => assessment('none', 'ok')],
    ['device_id' => 11, 'assessment' => assessment('none', 'ok')],
]);
check('A ausente + B ausente → ABSENT', $bothAbsent['signal'] === 'ABSENT');

// 4. Uno sin datos: nunca vacía.
$oneUnknown = RoomRadarFusion::fuse([
    ['device_id' => 10, 'assessment' => assessment('none', 'ok')],
    ['device_id' => 11, 'assessment' => null],
]);
check('A ausente + B sin datos → UNKNOWN', $oneUnknown['signal'] === 'UNKNOWN');
check('salud agregada no es ok', $oneUnknown['health'] !== 'ok');
check('motivo one_unreliable', in_array('one_unreliable', $oneUnknown['reasons'], true));

// 5. Uno caído (stale) con el otro ausente: protección.
$oneStale = RoomRadarFusion::fuse([
    ['device_id' => 10, 'assessment' => assessment('none', 'ok')],
    ['device_id' => 11, 'assessment' => assessment('unknown', StandardRadarHealth::STALE, [], 400)],
]);
check('A ausente + B stale → UNKNOWN', $oneStale['signal'] === 'UNKNOWN');
check('salud agregada stale', $oneStale['health'] === StandardRadarHealth::STALE);

// 6. Los dos caídos.
$bothStale = RoomRadarFusion::fuse([
    ['device_id' => 10, 'assessment' => assessment('unknown', StandardRadarHealth::STALE)],
    ['device_id' => 11, 'assessment' => assessment('unknown', StandardRadarHealth::UNAVAILABLE)],
]);
check('ambos sin datos → UNKNOWN', $bothStale['signal'] === 'UNKNOWN');
check('salud agregada unavailable', $bothStale['health'] === StandardRadarHealth::UNAVAILABLE);

// 7. Sin dispositivos.
$none = RoomRadarFusion::fuse([]);
check('sin radares → UNKNOWN', $none['signal'] === 'UNKNOWN');
check('sin radares → motivo no_devices', $none['reasons'] === ['no_devices']);

// 8. Vista pública por dispositivo.
$view = RoomRadarFusion::devicesView($bothAbsent['devices']);
check('devicesView conserva dos entradas', count($view) === 2);
check('devicesView expone la señal', $view[0]['signal'] === 'ABSENT');
check('devicesView expone la etiqueta', $view[0]['label'] === 'Radar 10');

echo "\nF181 · RadarDeviceState\n";

$blocks = [];
$blocks = RadarDeviceState::put($blocks, 10, [
    'signal' => 'PRESENT',
    'health' => 'ok',
    'marker' => 'm-10',
    'episode' => ['marker' => 'm-10', 'session' => 's1'],
    'assessment' => assessment('confirmed', 'ok'),
]);
$blocks = RadarDeviceState::put($blocks, 11, [
    'signal' => 'ABSENT',
    'health' => 'ok',
    'marker' => 'm-11',
    'assessment' => assessment('none', 'ok'),
]);
check('dos bloques persistidos', count($blocks) === 2);
check('el episodio de A se conserva', RadarDeviceState::get($blocks, 10)['episode']['marker'] === 'm-10');
check('el marcador de B es suyo', RadarDeviceState::get($blocks, 11)['marker'] === 'm-11');

$fusedSession = RadarDeviceState::fuse($blocks, [10, 11]);
check('sesión: A presente + B ausente → PRESENT', $fusedSession['signal'] === 'PRESENT');

$blocks = RadarDeviceState::put($blocks, 10, [
    'signal' => 'ABSENT',
    'health' => 'ok',
    'assessment' => assessment('none', 'ok'),
]);
$fusedAbsent = RadarDeviceState::fuse($blocks, [10, 11]);
check('sesión: los dos ausentes → ABSENT', $fusedAbsent['signal'] === 'ABSENT');

$fusedMissing = RadarDeviceState::fuse(RadarDeviceState::without($blocks, 11), [10, 11]);
check('sesión: falta un radar → UNKNOWN', $fusedMissing['signal'] === 'UNKNOWN');

// Normalización de JSON (claves como texto).
$raw = [
    '10' => ['device_id' => 10, 'signal' => 'present', 'health' => 'OK'],
];
$normalized = RadarDeviceState::all($raw);
check('all() normaliza claves numéricas', isset($normalized[10]));
check('normalizeBlock sube la señal', $normalized[10]['signal'] === 'PRESENT');
check('normalizeBlock normaliza la salud', $normalized[10]['health'] === 'ok');

echo "\nF181 · Ámbito\n";
check('el dominio no menciona modelos de radar', strpos(
    file_get_contents(__DIR__ . '/../../src/Domain/Radar/RoomRadarFusion.php'),
    'wz-m100'
) === false);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

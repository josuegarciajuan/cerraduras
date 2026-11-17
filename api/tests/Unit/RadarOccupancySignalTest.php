<?php
declare(strict_types=1);

/**
 * F139.1 — adaptador único radar→ocupación.
 *
 * Run: php tests/Unit/RadarOccupancySignalTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';
require __DIR__ . '/../../src/Domain/Radar/RadarAssessment.php';
require __DIR__ . '/../../src/Domain/Radar/StandardRadarHealth.php';
require __DIR__ . '/../../src/Domain/Radar/RadarOccupancySignalResult.php';
require __DIR__ . '/../../src/Domain/Radar/RadarOccupancySignal.php';

use App\Domain\Radar\RadarAssessment;
use App\Domain\Radar\RadarOccupancySignal;
use App\Domain\Radar\RadarOccupancySignalResult as S;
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

function assessment(string $level, string $health, string $zone = 'unknown', array $reasons = [], int $revision = 7): RadarAssessment
{
    return new RadarAssessment(
        $level,
        $zone,
        0.5,
        1,
        0,
        1,
        null,
        $health,
        null,
        'cfg',
        1,
        $reasons,
        [],
        $revision
    );
}

// Confirmed y probable protegen.
foreach (['confirmed', 'probable'] as $level) {
    $signal = RadarOccupancySignal::fromAssessment(assessment($level, StandardRadarHealth::OK));
    check("{$level} → PRESENT", $signal->signal === S::SIGNAL_PRESENT, $signal->signal);
    check("{$level} marca actividad", $signal->activity === true);
}
check('sentidos invariantes: revision propagada', RadarOccupancySignal::fromAssessment(assessment('confirmed', 'ok'))->revision === 7);

// Weak no protege como ocupado, pero tampoco vacía.
$weak = RadarOccupancySignal::fromAssessment(assessment('weak', StandardRadarHealth::OK));
check('weak → UNKNOWN', $weak->signal === S::SIGNAL_UNKNOWN, $weak->signal);
check('weak no es ABSENT', !$weak->isAbsent());

// None con salud sana sí puede cerrar una salida.
$none = RadarOccupancySignal::fromAssessment(assessment('none', StandardRadarHealth::OK));
check('none + ok → ABSENT', $none->signal === S::SIGNAL_ABSENT, $none->signal);

// Sin datos nunca es ausencia.
$unknown = RadarOccupancySignal::fromAssessment(assessment('unknown', StandardRadarHealth::STALE));
check('unknown/stale → UNKNOWN', $unknown->signal === S::SIGNAL_UNKNOWN);
check('unknown incluye motivo', in_array('radar_not_reliable', $unknown->reasons, true));

foreach ([StandardRadarHealth::STALE, StandardRadarHealth::GAP, StandardRadarHealth::UNAVAILABLE] as $health) {
    $s = RadarOccupancySignal::fromAssessment(assessment('none', $health));
    check("none + {$health} no vacía", $s->signal === S::SIGNAL_UNKNOWN, $s->signal);
}

// DP9 exterior: la zona se conserva como diagnóstico y no cambia el signo.
$outside = RadarOccupancySignal::fromAssessment(assessment('probable', 'ok', 'outside', ['distance_outside']));
check('zona outside no altera el signo', $outside->signal === S::SIGNAL_PRESENT);
check('zona outside se expone', $outside->zone === 'outside');
check('motivo distance_outside se conserva', in_array('distance_outside', $outside->reasons, true));

// Equivalencia array/objeto (el motor usa el array del evento).
$fromArray = RadarOccupancySignal::fromArray([
    'level' => 'confirmed',
    'health' => 'ok',
    'zone' => 'inside',
    'revision' => 12,
    'reasons' => ['sustained'],
]);
check('fromArray confirmed → PRESENT', $fromArray->signal === S::SIGNAL_PRESENT);
check('fromArray conserva revisión', $fromArray->revision === 12);
$staleArray = RadarOccupancySignal::fromArray(['level' => 'none', 'health' => 'stale']);
check('fromArray stale no vacía', $staleArray->signal === S::SIGNAL_UNKNOWN);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

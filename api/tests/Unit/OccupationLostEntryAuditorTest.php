<?php
declare(strict_types=1);

/**
 * F201 — auditor de accesos partidos.
 *
 * Run: php tests/Unit/OccupationLostEntryAuditorTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationEventType;
use App\Domain\RoomOccupations\OccupationLostEntryAuditor as A;
use App\Domain\RoomOccupations\OccupationStatus;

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

function candidate(array $overrides = []): array
{
    return array_merge([
        'source_status' => OccupationStatus::ENTRY_NOT_CONFIRMED,
        'target_status' => OccupationStatus::OCCUPIED,
        'gap_seconds' => 38,
        'presence_applied' => true,
        'close_at' => '2026-12-01 19:54:11.944',
        'target_opened_at' => '2026-12-01 19:54:11.944',
        'close_matches_target' => true,
        'extra_open' => false,
        'target_first_event' => OccupationEventType::PRESENCE_CONFIRMED,
    ], $overrides);
}

$openCap = 600;
$closeGuard = 60;

echo "OccupationLostEntryAuditor (F201)\n";
echo str_repeat('=', 60) . "\n\n";

// 1. Caso real 680 → 681.
$e = A::evaluate(candidate(), $openCap, $closeGuard);
check('caso real: alta confianza', $e['confidence'] === A::CONFIDENCE_HIGH, $e['confidence']);
check('caso real: se une', $e['action'] === A::ACTION_MERGE, $e['action']);

// 2. Los 19 casos observados en los últimos 30 días.
$observed = [
    [184, 185, 26], [186, 187, 214], [278, 279, 119], [363, 364, 23],
    [375, 376, 136], [415, 416, 24], [418, 419, 88], [423, 424, 172],
    [425, 426, 236], [429, 430, 136], [431, 432, 87], [461, 462, 417],
    [469, 470, 105], [474, 476, 224], [475, 476, 200], [485, 486, 27],
    [499, 500, 152], [506, 507, 86], [680, 681, 38],
];
$allHigh = true;
foreach ($observed as [$source, $target, $gap]) {
    $r = A::evaluate(candidate(['gap_seconds' => $gap]), $openCap, $closeGuard);
    if ($r['confidence'] !== A::CONFIDENCE_HIGH) {
        $allHigh = false;
        echo "    {$source}→{$target} gap={$gap}: {$r['confidence']} " . implode(',', $r['reasons']) . "\n";
    }
}
check('los 19 casos observados son de alta confianza', $allHigh);

// 3. Sin cierre correlacionado: media, no automática.
$e = A::evaluate(candidate(['close_matches_target' => false]), $openCap, $closeGuard);
check('sin cierre correlacionado: media', $e['confidence'] === A::CONFIDENCE_MEDIUM, $e['confidence']);
check('sin cierre correlacionado: revisar', $e['action'] === A::ACTION_REVIEW, $e['action']);

// 4. Sin presencia: se rechaza.
$e = A::evaluate(candidate(['presence_applied' => false]), $openCap, $closeGuard);
check('sin presencia: rechazado', $e['confidence'] === A::CONFIDENCE_REJECT, $e['confidence']);
check('sin presencia: motivo', in_array('no_presence_evidence', $e['reasons'], true));

// 5. Una apertura intermedia: no se une.
$e = A::evaluate(candidate(['extra_open' => true]), $openCap, $closeGuard);
check('apertura intermedia: rechazado', $e['confidence'] === A::CONFIDENCE_REJECT, $e['confidence']);
check('apertura intermedia: motivo', in_array('intervening_door_open', $e['reasons'], true));

// 6. El destino empieza con una credencial nueva: es otro acceso.
$e = A::evaluate(
    candidate(['target_first_event' => OccupationEventType::CREDENTIAL_ACCEPTED]),
    $openCap,
    $closeGuard
);
check('credencial nueva en destino: rechazado', $e['confidence'] === A::CONFIDENCE_REJECT, $e['confidence']);
check('credencial nueva en destino: motivo', in_array('target_has_new_credential', $e['reasons'], true));

// 7. Fuera del tope: no se une.
$e = A::evaluate(candidate(['gap_seconds' => 5000]), $openCap, $closeGuard);
check('fuera del tope: rechazado', $e['confidence'] === A::CONFIDENCE_REJECT, $e['confidence']);
check('fuera del tope: motivo', in_array('gap_exceeds_open_cap', $e['reasons'], true));

// 8. Destino cerrado a mano o pendiente: no se toca.
foreach ([OccupationStatus::MANUALLY_CLOSED, OccupationStatus::ENTRY_NOT_CONFIRMED] as $status) {
    $e = A::evaluate(candidate(['target_status' => $status]), $openCap, $closeGuard);
    check("destino {$status}: rechazado", $e['confidence'] === A::CONFIDENCE_REJECT, $e['confidence']);
}

// 9. Origen que ya no está pendiente: rechazado.
$e = A::evaluate(candidate(['source_status' => OccupationStatus::OCCUPIED]), $openCap, $closeGuard);
check('origen no pendiente: rechazado', $e['confidence'] === A::CONFIDENCE_REJECT, $e['confidence']);

echo "\nResultado: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

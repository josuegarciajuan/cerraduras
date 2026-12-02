<?php
declare(strict_types=1);

/**
 * F201 — planificador de uniones.
 *
 * Run: php tests/Unit/OccupationMergePlannerTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationLostEntryAuditor as A;
use App\Domain\RoomOccupations\OccupationMergePlanner;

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

function item(int $sourceId, string $sourceOpened, string $sourceOrigin, int $targetId, string $targetOpened): array
{
    return [
        'source' => [
            'id' => $sourceId,
            'opened_at' => $sourceOpened,
            'origin' => $sourceOrigin,
            'status' => 'ENTRY_NOT_CONFIRMED',
        ],
        'target' => [
            'id' => $targetId,
            'opened_at' => $targetOpened,
            'origin' => 'SENSORS',
            'status' => 'OCCUPIED',
        ],
        'evaluation' => [
            'confidence' => A::CONFIDENCE_HIGH,
            'action' => A::ACTION_MERGE,
            'reasons' => ['presence_seen', 'close_matches_target'],
        ],
    ];
}

echo "OccupationMergePlanner (F201)\n";
echo str_repeat('=', 60) . "\n\n";

// 1. Dos intentos previos del mismo episodio → una operación.
$operations = OccupationMergePlanner::plan([
    item(475, '2026-11-27 20:01:29.465', 'SENSORS', 476, '2026-11-27 20:04:49.092'),
    item(474, '2026-11-27 20:01:05.778', 'CREDENTIAL', 476, '2026-11-27 20:04:49.092'),
]);
check('una sola operación', count($operations) === 1, (string) count($operations));
check('destino 476', ($operations[0]['target_id'] ?? 0) === 476);
check('dos orígenes ordenados', ($operations[0]['source_ids'] ?? []) === [474, 475], json_encode($operations[0]['source_ids'] ?? []));
check('conserva el inicio más antiguo', ($operations[0]['opened_at'] ?? '') === '2026-11-27 20:01:05.778', (string) ($operations[0]['opened_at'] ?? ''));
check('conserva el origen más antiguo', ($operations[0]['origin'] ?? '') === 'CREDENTIAL', (string) ($operations[0]['origin'] ?? ''));

// 2. Un caso medio no se planifica.
$medium = item(397, '2026-11-26 14:45:37.696', 'CREDENTIAL', 398, '2026-11-26 14:46:04.447');
$medium['evaluation']['confidence'] = A::CONFIDENCE_MEDIUM;
$medium['evaluation']['action'] = A::ACTION_REVIEW;
check('un caso medio no genera operación', OccupationMergePlanner::plan([$medium]) === []);

// 3. Varios destinos se ordenan por inicio.
$operations = OccupationMergePlanner::plan([
    item(680, '2026-12-01 19:53:33.972', 'SENSORS', 681, '2026-12-01 19:54:11.944'),
    item(363, '2026-11-25 15:07:35.756', 'SENSORS', 364, '2026-11-25 15:07:58.808'),
]);
check('dos operaciones', count($operations) === 2, (string) count($operations));
check('ordenadas por inicio', ($operations[0]['target_id'] ?? 0) === 364 && ($operations[1]['target_id'] ?? 0) === 681);

// 4. Un origen repetido no se duplica.
$operations = OccupationMergePlanner::plan([
    item(680, '2026-12-01 19:53:33.972', 'SENSORS', 681, '2026-12-01 19:54:11.944'),
    item(680, '2026-12-01 19:53:33.972', 'SENSORS', 681, '2026-12-01 19:54:11.944'),
]);
check('origen repetido una sola vez', ($operations[0]['source_ids'] ?? []) === [680], json_encode($operations[0]['source_ids'] ?? []));

echo "\nResultado: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

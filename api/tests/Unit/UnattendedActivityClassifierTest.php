<?php
declare(strict_types=1);

/**
 * F203 — clasificación de actividad física sin estancia.
 *
 * Run: php tests/Unit/UnattendedActivityClassifierTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\RoomOccupations\UnattendedActivityClassifier as C;

$passed = 0;
$failed = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  PASS  {$label}\n";
        return;
    }
    $failed++;
    echo "  FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function row(array $over = []): array
{
    return $over + [
        'id' => 1,
        'room_id' => 12,
        'room_code' => 'PROTO2',
        'occurred_at' => '2026-12-02 19:20:51.360',
        'closed_at' => '2026-12-02 19:21:10.000',
        'seconds_open' => 19,
        'left_open' => false,
        'repeated' => false,
        'previous_value' => 'CLOSED',
        'presence_count' => 3,
        'presence_seconds' => 240,
        'credentials' => 0,
        'occupation_id' => null,
        'stay_id' => null,
    ];
}

echo "F203 — actividad sin estancia\n";

// 1. Una estancia vigente justifica la actividad: no aparece.
$out = C::classify([row(['stay_id' => 77])]);
check('con estancia vigente se descarta', $out === []);

// 2. Ciclo cerrado con presencia sostenida → informativo.
$out = C::classify([row()]);
check('ciclo sin estancia se conserva', count($out) === 1);
check('ciclo se marca without_stay', $out[0]['without_stay'] === true);
check('ciclo queda en nivel info', $out[0]['level'] === C::LEVEL_INFO, (string) ($out[0]['level'] ?? ''));
check('motivo cycle_without_stay', $out[0]['reason'] === C::REASON_CYCLE_WITHOUT_STAY);
check('sin revisión obligatoria', $out[0]['requires_review'] === false);

// 3. Apertura sin cierre → revisar.
$out = C::classify([row(['closed_at' => null, 'left_open' => true, 'seconds_open' => null])]);
check('sin cierre pide revisión', $out[0]['level'] === C::LEVEL_REVIEW);
check('motivo no_close', $out[0]['reason'] === C::REASON_NO_CLOSE);
check('marca requires_review', $out[0]['requires_review'] === true);

// 4. Repetición sobre puerta ya abierta gana a no_close.
$out = C::classify([row(['repeated' => true, 'left_open' => true])]);
check('repetición se revisa', $out[0]['level'] === C::LEVEL_REVIEW);
check('motivo repeat_open', $out[0]['reason'] === C::REASON_REPEAT_OPEN);

// 5. Ciclo cerrado sin presencia → revisar.
$out = C::classify([row(['presence_count' => 0, 'presence_seconds' => 0])]);
check('sin presencia se revisa', $out[0]['level'] === C::LEVEL_REVIEW);
check('motivo no_presence', $out[0]['reason'] === C::REASON_NO_PRESENCE);

// 6. Presencia breve (<60 s) → revisar.
$out = C::classify([row(['presence_seconds' => 12])]);
check('presencia breve se revisa', $out[0]['level'] === C::LEVEL_REVIEW);
check('motivo presence_brief', $out[0]['reason'] === C::REASON_PRESENCE_BRIEF);

// 7. Presencia de exactamente 60 s ya es informativa.
$out = C::classify([row(['presence_seconds' => 60])]);
check('60 s es informativo', $out[0]['level'] === C::LEVEL_INFO);

// 8. Credencial cerca y ciclo cerrado → informativo con motivo propio.
$out = C::classify([row(['credentials' => 1])]);
check('con credencial es informativo', $out[0]['level'] === C::LEVEL_INFO);
check('motivo closed_with_credential', $out[0]['reason'] === C::REASON_CLOSED_WITH_CREDENTIAL);

// 9. La ocupación física abierta es contexto, no excluye.
$out = C::classify([row(['occupation_id' => 681])]);
check('la ocupación no descarta la actividad', count($out) === 1);

// 10. Resumen.
$out = C::classify([
    row(['id' => 1]),
    row(['id' => 2, 'left_open' => true]),
    row(['id' => 3, 'repeated' => true]),
    row(['id' => 4, 'presence_count' => 0, 'presence_seconds' => 0]),
]);
$sum = C::summarize($out);
check('resumen total', $sum['total'] === 4);
check('resumen revisión', $sum['review'] === 3, (string) $sum['review']);
check('resumen informativos', $sum['info'] === 1);
check('resumen última marca', $sum['latest_at'] === '2026-12-02 19:20:51.360');

// 11. Lista vacía.
check('lista vacía', C::classify([]) === []);
$empty = C::summarize([]);
check('resumen vacío', $empty['total'] === 0 && $empty['latest_at'] === null);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);

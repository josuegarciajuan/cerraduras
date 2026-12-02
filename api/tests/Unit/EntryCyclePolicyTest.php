<?php
declare(strict_types=1);

/**
 * F201 — política pura del ciclo de entrada.
 *
 * Run: php tests/Unit/EntryCyclePolicyTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\RoomOccupations\EntryCyclePolicy as P;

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

function at(string $base, int $seconds): string
{
    return (new DateTimeImmutable($base, new DateTimeZone('UTC')))
        ->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds')
        ->format('Y-m-d H:i:s.v');
}

$t0 = '2026-12-01 19:53:33.972';

echo "EntryCyclePolicy (F201)\n";
echo str_repeat('=', 60) . "\n\n";

// 1. Credencial: espera acotada, no 20-40 s.
$c = P::initialForCredential($t0, 600);
check('credencial empieza en AWAITING_DOOR', $c['state'] === P::STATE_AWAITING_DOOR);
check('credencial espera 600 s', $c['deadline_at'] === at($t0, 600), $c['deadline_at']);
check('el inicio es la credencial', $c['started_at'] === $t0);

// 2. Apertura real: tope absoluto desde la apertura.
$o = P::initialForDoorOpen($t0, 600);
check('apertura empieza en OPEN', $o['state'] === P::STATE_OPEN);
check('apertura caduca a los 600 s', $o['deadline_at'] === at($t0, 600), $o['deadline_at']);

// 3. La apertura de una credencial reutiliza la misma ocupación.
$open = P::onDoorOpen(P::STATE_AWAITING_DOOR, $t0, at($t0, 10), 600);
check('credencial + apertura pasa a OPEN', $open['state'] === P::STATE_OPEN);
check('el ciclo empieza en la apertura', $open['started_at'] === at($t0, 10));
check('el tope se cuenta desde la apertura', $open['deadline_at'] === at($t0, 610), $open['deadline_at']);

// 4. Un OPEN repetido no amplía el plazo.
$repeat = P::onDoorOpen(P::STATE_OPEN, $t0, at($t0, 200), 600);
check('OPEN repetido conserva el inicio', $repeat['started_at'] === $t0, $repeat['started_at']);
check('OPEN repetido no amplía el tope', $repeat['deadline_at'] === at($t0, 600), $repeat['deadline_at']);

// 5. El cierre cambia a la guarda corta.
$close = P::onDoorClose(at($t0, 38), 60);
check('cierre pasa a CLOSED', $close['state'] === P::STATE_CLOSED);
check('cierre da 60 s de guarda', $close['deadline_at'] === at($t0, 98), $close['deadline_at']);

// 6. La confirmación del motor deja de caducar.
$confirmed = P::onConfirmed();
check('confirmación pasa a CONFIRMED', $confirmed['state'] === P::STATE_CONFIRMED);
check('confirmación sin plazo', $confirmed['deadline_at'] === null);

// 7. Motivos por estado.
check('motivo de credencial no usada', P::expirationReason(P::STATE_AWAITING_DOOR) === P::REASON_CREDENTIAL_NOT_USED);
check('motivo de ciclo abierto vencido', P::expirationReason(P::STATE_OPEN) === P::REASON_OPEN_CYCLE_EXPIRED);
check('motivo de cierre sin confirmar', P::expirationReason(P::STATE_CLOSED) === P::REASON_CLOSED_NOT_CONFIRMED);
check('motivo heredado sin ciclo', P::expirationReason(null) === P::REASON_ENTRY_TIMEOUT);

// 8. El caso real: a los 20 s sigue pendiente; al cerrar se confirma la misma.
$realOpen = P::initialForDoorOpen('2026-12-01 19:53:33.972', 600);
check(
    'a los 20 s la ocupación sigue viva',
    $realOpen['deadline_at'] > '2026-12-01 19:53:53.972'
);
$realClose = P::onDoorClose('2026-12-01 19:54:11.944', 60);
check(
    'el cierre de 20:54:11 da guarda hasta 20:55:11',
    $realClose['deadline_at'] === '2026-12-01 19:55:11.944',
    $realClose['deadline_at']
);

echo "\nResultado: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

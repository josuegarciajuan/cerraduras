<?php
declare(strict_types=1);

/**
 * F139 — ingreso selectivo de presence_events.
 *
 * Run: php tests/Unit/PresenceEventIngestPolicyTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\PresenceEvent;
use App\Domain\Presence\PresenceEventIngestPolicy as P;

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

function meta(string $marker, ?float $distance = null): array
{
    $meta = ['presence_report' => ['marker' => $marker]];
    if ($distance !== null) {
        $meta['distance_report'] = ['marker' => 'v1|x|1|' . $distance . '|push', 'distance_m' => $distance];
    }
    return $meta;
}

$sensor = PresenceEvent::SENSOR_PRESENCE;

// 1. Primera trama de una sala: se guarda.
$r = P::decide($sensor, 'ABSENT', meta('p1|s|1|ABSENT|push'), null, null, false);
check('primera trama → store', $r['store'] === true && $r['reason'] === P::REASON_TRANSITION);

// 2. Mismo valor y mismo marcador: república cacheada, no se guarda.
$r = P::decide($sensor, 'ABSENT', meta('p1|s|1|ABSENT|push'), 'p1|s|1|ABSENT|push', 'ABSENT', false);
check('marcador idéntico → cached', $r['store'] === false && $r['reason'] === P::REASON_CACHED);

// 3. Mismo valor con marcador nuevo (latido del sensor): se guarda.
$r = P::decide($sensor, 'ABSENT', meta('p1|s|2|ABSENT|push'), 'p1|s|1|ABSENT|push', 'ABSENT', false);
check('marcador nuevo → store', $r['store'] === true && $r['reason'] === P::REASON_NEW_MARKER);

// 4. Cambio de valor: transición, se guarda aunque falte marcador.
$r = P::decide($sensor, 'PRESENT', null, 'p1|s|2|ABSENT|push', 'ABSENT', false);
check('cambio de valor → store', $r['store'] === true && $r['reason'] === P::REASON_TRANSITION);

// 5. Sin marcador y mismo valor: cacheada.
$r = P::decide($sensor, 'ABSENT', null, 'p1|s|1|ABSENT|push', 'ABSENT', false);
check('sin marcador y mismo valor → cached', $r['store'] === false);

// 6. Ventana de captura: se guarda todo.
$r = P::decide($sensor, 'ABSENT', meta('p1|s|1|ABSENT|push'), 'p1|s|1|ABSENT|push', 'ABSENT', true);
check('captura activa → store', $r['store'] === true && $r['reason'] === P::REASON_CAPTURE);

// 7. La puerta siempre se audita (bajo volumen y edge-triggered).
$r = P::decide(PresenceEvent::SENSOR_PROXIMITY, 'CLOSED', null, 'x', 'CLOSED', false);
check('puerta → store', $r['store'] === true);

// 8. Una distancia nueva no fuerza fila: DP1 manda en el ingreso.
$r = P::decide($sensor, 'ABSENT', meta('p1|s|1|ABSENT|push', 2.5), 'p1|s|1|ABSENT|push', 'ABSENT', false);
check('distancia nueva con DP1 cacheado → cached', $r['store'] === false);

// 9. El marcador se extrae solo si es un texto no vacío.
check('marker válido', P::presenceMarker(meta('p1|s|1|PRESENT|push')) === 'p1|s|1|PRESENT|push');
check('sin presence_report → null', P::presenceMarker(['a' => 1]) === null);
check('marcador vacío → null', P::presenceMarker(['presence_report' => ['marker' => '']]) === null);
check('meta null → null', P::presenceMarker(null) === null);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);

/**
 * F190 — auditor de episodios físicos de una ocupación.
 *
 * Run: php tests/Unit/OccupationEpisodeAuditorTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationEpisodeAuditor as A;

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

$base = '2026-11-28 18:34:21.917';

echo "OccupationEpisodeAuditor (F190)\n";

// 1. Un hueco de 10 minutos con credencial de reentrada: corte de alta confianza.
$audit = A::audit($base, at($base, 3600), [
    ['at' => at($base, 0), 'kind' => A::KIND_ENTRY],
    ['at' => at($base, 2), 'kind' => A::KIND_DOOR_OPEN],
    ['at' => at($base, 10), 'kind' => A::KIND_PRESENCE_PRESENT],
    ['at' => at($base, 11), 'kind' => A::KIND_DOOR_CLOSED],
    ['at' => at($base, 30), 'kind' => A::KIND_PRESENCE_ABSENT],
    ['at' => at($base, 600), 'kind' => A::KIND_ENTRY],
    ['at' => at($base, 602), 'kind' => A::KIND_DOOR_OPEN],
    ['at' => at($base, 610), 'kind' => A::KIND_PRESENCE_PRESENT],
], 180);
check('detecta un corte', count($audit['cuts']) === 1, (string) count($audit['cuts']));
check('hueco de 570 s', (int) ($audit['cuts'][0]['gap_seconds'] ?? 0) === 570, (string) ($audit['cuts'][0]['gap_seconds'] ?? ''));
check('confianza alta (credencial)', ($audit['cuts'][0]['confidence'] ?? '') === A::CONFIDENCE_HIGH, (string) ($audit['cuts'][0]['confidence'] ?? ''));
$cutAt = (new DateTimeImmutable((string) $audit['cuts'][0]['cut_at'], new DateTimeZone('UTC')));
$triggerAt = new DateTimeImmutable(at($base, 600), new DateTimeZone('UTC'));
check('corte 1 ms antes del disparo', $triggerAt->getTimestamp() - $cutAt->getTimestamp() === 0 && $cutAt < $triggerAt);

// 2. Hueco corto: no se propone corte.
$audit = A::audit($base, at($base, 3600), [
    ['at' => at($base, 0), 'kind' => A::KIND_PRESENCE_PRESENT],
    ['at' => at($base, 11), 'kind' => A::KIND_DOOR_CLOSED],
    ['at' => at($base, 30), 'kind' => A::KIND_PRESENCE_ABSENT],
    ['at' => at($base, 90), 'kind' => A::KIND_ENTRY],
], 180);
check('hueco corto no genera corte', $audit['cuts'] === []);

// 3. Apertura de puerta tras un hueco largo: entrada nueva de alta confianza.
$audit = A::audit($base, at($base, 3600), [
    ['at' => at($base, 0), 'kind' => A::KIND_PRESENCE_PRESENT],
    ['at' => at($base, 11), 'kind' => A::KIND_DOOR_CLOSED],
    ['at' => at($base, 30), 'kind' => A::KIND_PRESENCE_ABSENT],
    ['at' => at($base, 600), 'kind' => A::KIND_DOOR_OPEN],
    ['at' => at($base, 610), 'kind' => A::KIND_PRESENCE_PRESENT],
], 180);
check('puerta tras 570 s: confianza alta', ($audit['cuts'][0]['confidence'] ?? '') === A::CONFIDENCE_HIGH, (string) ($audit['cuts'][0]['confidence'] ?? ''));

// 3b. Apertura de puerta con hueco corto: media (no automática).
$audit = A::audit($base, at($base, 3600), [
    ['at' => at($base, 0), 'kind' => A::KIND_PRESENCE_PRESENT],
    ['at' => at($base, 11), 'kind' => A::KIND_DOOR_CLOSED],
    ['at' => at($base, 30), 'kind' => A::KIND_PRESENCE_ABSENT],
    ['at' => at($base, 250), 'kind' => A::KIND_DOOR_OPEN],
    ['at' => at($base, 260), 'kind' => A::KIND_PRESENCE_PRESENT],
], 180);
check('puerta tras 220 s: confianza media', ($audit['cuts'][0]['confidence'] ?? '') === A::CONFIDENCE_MEDIUM, (string) ($audit['cuts'][0]['confidence'] ?? ''));

// 3c. Presencia sin puerta ni credencial: media (nunca automática).
$audit = A::audit($base, at($base, 3600), [
    ['at' => at($base, 0), 'kind' => A::KIND_PRESENCE_PRESENT],
    ['at' => at($base, 11), 'kind' => A::KIND_DOOR_CLOSED],
    ['at' => at($base, 30), 'kind' => A::KIND_PRESENCE_ABSENT],
    ['at' => at($base, 900), 'kind' => A::KIND_PRESENCE_PRESENT],
], 180);
check('presencia sin puerta: confianza media', ($audit['cuts'][0]['confidence'] ?? '') === A::CONFIDENCE_MEDIUM, (string) ($audit['cuts'][0]['confidence'] ?? ''));

// 4. Sin presencia previa no se inventa un episodio.
$audit = A::audit($base, at($base, 3600), [
    ['at' => at($base, 0), 'kind' => A::KIND_DOOR_CLOSED],
    ['at' => at($base, 30), 'kind' => A::KIND_PRESENCE_ABSENT],
    ['at' => at($base, 600), 'kind' => A::KIND_ENTRY],
], 180);
check('sin presencia previa no hay corte', $audit['cuts'] === []);

// 5. Varios huecos: varios cortes ordenados.
$audit = A::audit($base, at($base, 5000), [
    ['at' => at($base, 0), 'kind' => A::KIND_PRESENCE_PRESENT],
    ['at' => at($base, 10), 'kind' => A::KIND_DOOR_CLOSED],
    ['at' => at($base, 20), 'kind' => A::KIND_PRESENCE_ABSENT],
    ['at' => at($base, 500), 'kind' => A::KIND_ENTRY],
    ['at' => at($base, 520), 'kind' => A::KIND_PRESENCE_PRESENT],
    ['at' => at($base, 530), 'kind' => A::KIND_DOOR_CLOSED],
    ['at' => at($base, 540), 'kind' => A::KIND_PRESENCE_ABSENT],
    ['at' => at($base, 1200), 'kind' => A::KIND_ENTRY],
    ['at' => at($base, 1210), 'kind' => A::KIND_PRESENCE_PRESENT],
], 180);
check('detecta dos cortes', count($audit['cuts']) === 2, (string) count($audit['cuts']));
check('cortes estrictamente crecientes', ($audit['cuts'][0]['cut_at'] ?? '') < ($audit['cuts'][1]['cut_at'] ?? ''));

// 6. `cutTimestamps` devuelve solo las marcas.
$ts = A::cutTimestamps($audit);
check('cutTimestamps devuelve 2', count($ts) === 2);
check('cutTimestamps son cadenas', is_string($ts[0]) && is_string($ts[1]));

// 7. Solo se consideran eventos dentro de la ventana de la ocupación.
$audit = A::audit($base, at($base, 100), [
    ['at' => at($base, -600), 'kind' => A::KIND_PRESENCE_PRESENT],
    ['at' => at($base, -300), 'kind' => A::KIND_ENTRY],
    ['at' => at($base, 10), 'kind' => A::KIND_PRESENCE_PRESENT],
], 180);
check('eventos previos al inicio se ignoran', $audit['event_count'] === 1, (string) $audit['event_count']);
check('sin corte', $audit['cuts'] === []);

echo "\nResultado: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

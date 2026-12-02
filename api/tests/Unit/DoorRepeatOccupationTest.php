<?php
declare(strict_types=1);

/**
 * F191 — un `OPEN` repetido del contacto no crea ocupación ni clip.
 *
 * Casos:
 *   1. Repetición (`lastDoorValue=OPEN`) → `door_repeat=true` y no se registra
 *      movimiento (F143) ni evidencia de cámara (F141).
 *   2. `OPEN` tras `CLOSED` → `door_repeat=false` y sí se registra.
 *   3. Sesión sembrada por bootstrap (`lastDoorValue=null`, `door_state=OPEN`)
 *      con un `OPEN` nuevo → `door_repeat=true` y no crea ocupación.
 *   4. La luz sigue sin reenviarse en la repetición (no regresión F124/F180).
 *
 * No usa BD: verifica el predicado puro y el motor, y comprueba de forma
 * estática que el único punto que escribe ocupaciones/clips de puerta está
 * protegido por `door_repeat`.
 *
 * Run: php tests/Unit/DoorRepeatOccupationTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\IotSession;
use App\Domain\Presence\IotSessionService;
use App\Domain\Presence\PresenceEvent;
use App\Domain\Presence\StandardOccupancyEngine;
use App\Domain\Presence\StandardOccupancyPolicy;
use App\Domain\Rooms\RoomType;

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

function f191Session(string $doorState, ?string $lastDoorValue): IotSession
{
    return new IotSession(
        1,
        12,
        null,
        $doorState,
        IotSession::PRESENCE_ABSENT,
        null,
        null,
        null,
        null,
        '2026-12-01 06:00:00.000',
        '2026-12-01 06:00:00.000',
        null,
        $lastDoorValue
    );
}

function f191Event(string $value, string $at): array
{
    return [
        'room_id' => 12,
        'sensor' => PresenceEvent::SENSOR_PROXIMITY,
        'value' => $value,
        'provider' => PresenceEvent::PROVIDER_ZIGBEE2MQTT,
        'occurred_at' => $at,
        'source_event_id' => 'f191-' . $value . '-' . $at,
        'meta' => [],
    ];
}

$rt = new RoomType(1, 'STANDARD', 'Standard', 30, 15, 20, 30, 20);

echo "F191 — Repetición del contacto y ocupaciones\n";

// ─── 1. Segundo OPEN con el mismo valor ya vigente = repetición ─────────────
$repeatAt = '2026-12-01T06:52:17Z';
$s1 = f191Session(IotSession::DOOR_OPEN, PresenceEvent::VALUE_OPEN);
$r1 = StandardOccupancyEngine::apply(
    $s1,
    f191Event(PresenceEvent::VALUE_OPEN, $repeatAt),
    null,
    $rt,
    new DateTimeImmutable($repeatAt, new DateTimeZone('UTC'))
);
check('1. OPEN repetido → door_repeat=true', ($r1['door_repeat'] ?? false) === true);
check(
    '1. repetido: no se registra movimiento de ocupación',
    IotSessionService::shouldRecordDoorMovement(false, 'PROXIMITY', 'OPEN', true, true) === false
);
check(
    '1. repetido: no se pide evidencia de cámara',
    IotSessionService::shouldRecordDoorMovement(false, 'PROXIMITY', 'OPEN', (bool) ($r1['door_repeat'] ?? false), true) === false
);

// ─── 2. Primer OPEN tras un CLOSED = apertura real ─────────────────────────
$openAt = '2026-12-01T06:51:41Z';
$s2 = f191Session(IotSession::DOOR_CLOSED, PresenceEvent::VALUE_CLOSED);
$r2 = StandardOccupancyEngine::apply(
    $s2,
    f191Event(PresenceEvent::VALUE_OPEN, $openAt),
    null,
    $rt,
    new DateTimeImmutable($openAt, new DateTimeZone('UTC'))
);
check('2. CLOSED→OPEN → door_repeat=false', ($r2['door_repeat'] ?? true) === false);
check(
    '2. transición real: sí se registra el movimiento',
    IotSessionService::shouldRecordDoorMovement(false, 'PROXIMITY', 'OPEN', (bool) ($r2['door_repeat'] ?? true), true) === true
);

// ─── 3. Sesión sembrada por bootstrap (sin lastDoorValue) ──────────────────
$bootAt = '2026-12-01T07:52:07Z';
$s3 = f191Session(IotSession::DOOR_OPEN, null);
$r3 = StandardOccupancyEngine::apply(
    $s3,
    f191Event(PresenceEvent::VALUE_OPEN, $bootAt),
    null,
    $rt,
    new DateTimeImmutable($bootAt, new DateTimeZone('UTC'))
);
check('3. bootstrap OPEN sin lastDoorValue → door_repeat=true', ($r3['door_repeat'] ?? false) === true);
check(
    '3. bootstrap: no se crea ocupación por un reporte no transicional',
    IotSessionService::shouldRecordDoorMovement(false, 'PROXIMITY', 'OPEN', (bool) ($r3['door_repeat'] ?? false), true) === false
);

// Un CLOSED posterior sí es transición y vuelve a habilitar el registro.
$s3b = f191Session(IotSession::DOOR_OPEN, null);
$closedAt = '2026-12-01T07:53:00Z';
$r3b = StandardOccupancyEngine::apply(
    $s3b,
    f191Event(PresenceEvent::VALUE_CLOSED, $closedAt),
    null,
    $rt,
    new DateTimeImmutable($closedAt, new DateTimeZone('UTC'))
);
check('3b. CLOSED explícito → door_repeat=false', ($r3b['door_repeat'] ?? true) === false);

// ─── 4. La luz no se reenvía en la repetición (F124/F180) ──────────────────
check(
    '4. repetición: el motor no pide encender la luz',
    ($r1['light'] ?? StandardOccupancyEngine::LIGHT_ON) !== StandardOccupancyEngine::LIGHT_ON,
    'light=' . (string) ($r1['light'] ?? 'null')
);
check(
    '4. transición real: el motor sí puede pedir encender la luz',
    in_array($r2['light'] ?? null, [StandardOccupancyEngine::LIGHT_ON, StandardOccupancyPolicy::LIGHT_CANCEL_OFF], true),
    'light=' . (string) ($r2['light'] ?? 'null')
);

// ─── Estático: el único punto que crea ocupaciones/clips de puerta queda
// protegido por `door_repeat` y ambos efectos están dentro del mismo `if`.
$src = (string) file_get_contents(__DIR__ . '/../../src/Domain/Presence/IotSessionService.php');
check(
    '5. postStandardCommit usa el predicado F191',
    str_contains($src, 'self::shouldRecordDoorMovement($simulated, $sensor, $value, $doorRepeat, $rawEvent !== null)')
);
$guardPos = strpos($src, 'if (self::shouldRecordDoorMovement(');
$movementPos = strpos($src, 'RoomOccupationService::doorMovementSafe(', $guardPos !== false ? $guardPos : 0);
$cameraPos = strpos($src, 'HotelCameraRecordingService::movementSafe(', $guardPos !== false ? $guardPos : 0);
check('5. doorMovementSafe queda dentro del guard', $guardPos !== false && $movementPos !== false && $movementPos > $guardPos);
check('5. movementSafe de cámara queda dentro del guard', $guardPos !== false && $cameraPos !== false && $cameraPos > $guardPos);
check(
    '5. la luz sigue protegida por door_repeat',
    str_contains($src, '&& !$doorRepeat')
);

// ─── Estático: no hay otro llamador que esquive la protección ──────────────
$dir = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../src'));
$callers = [];
foreach ($dir as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $text = (string) file_get_contents($file->getPathname());
    if (str_contains($text, '::doorMovementSafe(')
        || str_contains($text, '::doorStateSafe(')
        || str_contains($text, 'HotelCameraRecordingService::movementSafe(')
    ) {
        $callers[] = $file->getPathname();
    }
}
check(
    '5. doorMovementSafe/doorStateSafe/movementSafe solo se llaman desde IotSessionService',
    count($callers) === 1 && str_ends_with($callers[0], 'Domain/Presence/IotSessionService.php'),
    implode(', ', array_map('basename', $callers))
);

echo "\n" . str_repeat('=', 60) . "\n";
echo "passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);

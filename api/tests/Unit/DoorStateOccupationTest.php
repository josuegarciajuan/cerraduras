<?php
declare(strict_types=1);

/**
 * F199 — el evento de puerta dice si se abrió o se cerró.
 *
 * Antes la cronología de ocupaciones mostraba «Dirección desconocida» en cada
 * movimiento de puerta: el dominio guardaba `DIRECTION_UNKNOWN` y el panel
 * rellenaba el hueco con ese texto. El sensor sí conoce el estado físico, así
 * que las aperturas se guardan como `DOOR_OPENED` y los cierres como
 * `DOOR_CLOSED`.
 *
 * Casos:
 *   1. Predicado único de transición (`shouldRecordDoorState`).
 *   2. Un cierre nunca abre una ocupación nueva.
 *   3. Vocabulario: `DOOR_OPENED`/`DOOR_CLOSED` en el dominio.
 *   4. Panel y plano pintan «Puerta abierta»/«Puerta cerrada» y han dejado de
 *      rellenar con «Dirección desconocida».
 *
 * No usa BD: verifica el predicado puro y el contrato estático.
 *
 * Run: php tests/Unit/DoorStateOccupationTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\IotSessionService;
use App\Domain\Presence\PresenceEvent;
use App\Domain\RoomOccupations\OccupationDoorStatePlanner;
use App\Domain\RoomOccupations\OccupationEventType;
use App\Domain\RoomOccupations\RoomOccupationService;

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

function srcOf(string $rel): string
{
    $path = __DIR__ . '/../../' . $rel;
    return is_file($path) ? (string) file_get_contents($path) : '';
}

echo "Estado de puerta en las ocupaciones (F199)\n";
echo str_repeat('=', 60) . "\n\n";

// ─── 1. Predicado de transición ────────────────────────────────────────────
echo "1. Predicado de transición\n";
$prox = PresenceEvent::SENSOR_PROXIMITY;
$open = PresenceEvent::VALUE_OPEN;
$closed = PresenceEvent::VALUE_CLOSED;

check(
    'una apertura real se registra',
    IotSessionService::shouldRecordDoorState(false, $prox, $open, false, true, $open)
);
check(
    'un cierre real se registra',
    IotSessionService::shouldRecordDoorState(false, $prox, $closed, false, true, $closed)
);
check(
    'un cierre no se registra como apertura',
    !IotSessionService::shouldRecordDoorState(false, $prox, $closed, false, true, $open)
);
check(
    'una repetición cacheada del contacto no se registra',
    !IotSessionService::shouldRecordDoorState(false, $prox, $closed, true, true, $closed)
);
check(
    'un evento SIMULATED no se registra',
    !IotSessionService::shouldRecordDoorState(true, $prox, $closed, false, true, $closed)
);
check(
    'sin evento persistido no se registra',
    !IotSessionService::shouldRecordDoorState(false, $prox, $closed, false, false, $closed)
);
check(
    'el radar no se registra como puerta',
    !IotSessionService::shouldRecordDoorState(false, PresenceEvent::SENSOR_PRESENCE, $closed, false, true, $closed)
);
check(
    'shouldRecordDoorMovement sigue equivaliendo a la apertura',
    IotSessionService::shouldRecordDoorMovement(false, $prox, $open, false, true)
        && !IotSessionService::shouldRecordDoorMovement(false, $prox, $closed, false, true)
);
check(
    'shouldRecordDoorClose equivale al cierre',
    IotSessionService::shouldRecordDoorClose(false, $prox, $closed, false, true)
        && !IotSessionService::shouldRecordDoorClose(false, $prox, $open, false, true)
);

// ─── 2. Un cierre no inventa ocupación ─────────────────────────────────────
echo "\n2. Un cierre no abre ocupación\n";
$service = srcOf('src/Domain/RoomOccupations/RoomOccupationService.php');
check('existe recordDoorState', str_contains($service, 'function recordDoorState'));
check('existe doorStateSafe', str_contains($service, 'function doorStateSafe'));
$statePos = strpos($service, 'function recordDoorState');
$closedGuardPos = strpos($service, 'if ($closed) {', $statePos !== false ? $statePos : 0);
$insertPos = strpos($service, '$this->insertOccupation(', $statePos !== false ? $statePos : 0);
check(
    'el cierre sale antes de insertar una ocupación',
    $statePos !== false && $closedGuardPos !== false && $insertPos !== false && $closedGuardPos < $insertPos
);
check(
    'solo las aperturas cuentan como movimiento',
    str_contains($service, 'event_type IN (:move, :opened)')
);

// ─── 3. Vocabulario del dominio ────────────────────────────────────────────
echo "\n3. Vocabulario del dominio\n";
check('DOOR_OPENED declarado', OccupationEventType::DOOR_OPENED === 'DOOR_OPENED');
check('DOOR_CLOSED declarado', OccupationEventType::DOOR_CLOSED === 'DOOR_CLOSED');
check('DOOR_MOVEMENT se conserva para el histórico', OccupationEventType::DOOR_MOVEMENT === 'DOOR_MOVEMENT');
$iot = srcOf('src/Domain/Presence/IotSessionService.php');
check('el motor registra el cierre', str_contains($iot, 'shouldRecordDoorClose('));
check('el motor usa doorStateSafe', str_contains($iot, 'RoomOccupationService::doorStateSafe('));
$audit = srcOf('bin/occupation-door-repeat-audit.php');
check('la auditoría reconoce DOOR_OPENED', str_contains($audit, "'DOOR_OPENED'"));

// ─── 4. Panel y plano ──────────────────────────────────────────────────────
echo "\n4. Panel y plano\n";
$panel = srcOf('public/panel/assets/panel-v2.js');
check('el panel etiqueta la apertura', str_contains($panel, "DOOR_OPENED: 'Puerta abierta'"));
check('el panel etiqueta el cierre', str_contains($panel, "DOOR_CLOSED: 'Puerta cerrada'"));
check('el panel ya no inventa la dirección', !str_contains($panel, 'Dirección desconocida'));
check('el panel recibe el evento completo', str_contains($panel, 'this.occupationEventLabel(ev)'));
$plan = srcOf('public/assets/viavalentia/js/model/occupation-list.js');
check('el plano etiqueta la apertura', str_contains($plan, "DOOR_OPENED: 'Puerta abierta'"));
check('el plano etiqueta el cierre', str_contains($plan, "DOOR_CLOSED: 'Puerta cerrada'"));
check('el plano usa door_state en filas históricas', str_contains($plan, 'event.door_state'));

// ─── 5. Estado físico de una fila histórica ────────────────────────────────
echo "\n5. Estado físico de una fila histórica\n";
check(
    'DOOR_OPENED declara apertura',
    RoomOccupationService::doorStateOf('DOOR_OPENED', null, null) === 'OPEN'
);
check(
    'DOOR_CLOSED declara cierre',
    RoomOccupationService::doorStateOf('DOOR_CLOSED', null, null) === 'CLOSED'
);
check(
    'un DOOR_MOVEMENT con presencia OPEN es apertura',
    RoomOccupationService::doorStateOf('DOOR_MOVEMENT', 'PROXIMITY', 'OPEN') === 'OPEN'
);
check(
    'un DOOR_MOVEMENT con presencia CLOSED es cierre',
    RoomOccupationService::doorStateOf('DOOR_MOVEMENT', 'PROXIMITY', 'CLOSED') === 'CLOSED'
);
check(
    'sin evidencia de presencia no se inventa el estado',
    RoomOccupationService::doorStateOf('DOOR_MOVEMENT', null, null) === null
        && RoomOccupationService::doorStateOf('DOOR_MOVEMENT', 'PRESENCE', 'PRESENT') === null
);
check(
    'un evento que no es de puerta no declara estado',
    RoomOccupationService::doorStateOf('PRESENCE_CONFIRMED', 'PROXIMITY', 'OPEN') === null
);

// ─── 6. Planificador del relleno histórico ─────────────────────────────────
echo "\n6. Planificador del relleno histórico\n";
check('sin evidencia no se planifica', OccupationDoorStatePlanner::targetFor('PRESENCE', 'PRESENT') === null);
check('OPEN planifica apertura', OccupationDoorStatePlanner::targetFor('PROXIMITY', 'OPEN') === 'DOOR_OPENED');
check('CLOSED planifica cierre', OccupationDoorStatePlanner::targetFor('PROXIMITY', 'CLOSED') === 'DOOR_CLOSED');
$planned = OccupationDoorStatePlanner::plan([
    ['id' => 1, 'event_type' => 'DOOR_MOVEMENT', 'presence_sensor' => 'PROXIMITY', 'presence_value' => 'OPEN'],
    ['id' => 2, 'event_type' => 'DOOR_MOVEMENT', 'presence_sensor' => 'PROXIMITY', 'presence_value' => 'CLOSED'],
    ['id' => 3, 'event_type' => 'DOOR_MOVEMENT', 'presence_sensor' => null, 'presence_value' => null],
    ['id' => 4, 'event_type' => 'DOOR_OPENED', 'presence_sensor' => 'PROXIMITY', 'presence_value' => 'OPEN'],
]);
$summary = OccupationDoorStatePlanner::summary($planned);
check(
    'el plan solo toca DOOR_MOVEMENT con evidencia',
    count($planned) === 2 && $planned[0]['to'] === 'DOOR_OPENED' && $planned[1]['to'] === 'DOOR_CLOSED'
);
check(
    'el resumen separa aperturas y cierres',
    $summary['total'] === 2 && $summary['opened'] === 1 && $summary['closed'] === 1
);

echo "\n" . str_repeat('=', 60) . "\n";
echo "passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);

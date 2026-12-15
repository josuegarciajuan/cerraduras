<?php
declare(strict_types=1);

/**
 * F206 — RoomAvailabilityState (pure) + wiring checks.
 *
 * Run: php tests/Unit/RoomAvailabilityStateTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Rooms\Room;
use App\Domain\Rooms\RoomAvailabilityState as S;

$passed = 0;
$failed = 0;
function checkAvail(bool $cond, string $message): void
{
    global $passed, $failed;
    $cond ? $passed++ : $failed++;
    echo ($cond ? 'PASS ' : 'FAIL ') . $message . "\n";
}

// --- Precedencia ------------------------------------------------------------
checkAvail(S::classify(['status' => Room::STATUS_FREE]) === S::FREE, 'FREE sin estancia ni presencia');
checkAvail(S::classify(['status' => Room::STATUS_RESERVED, 'stay_status' => Room::STATUS_RESERVED]) === S::RESERVED,
    'RESERVED con estancia RESERVED');
checkAvail(S::classify(['status' => Room::STATUS_OCCUPIED, 'stay_status' => Room::STATUS_OCCUPIED]) === S::OCCUPIED,
    'OCCUPIED con estancia OCCUPIED');
checkAvail(S::classify(['status' => Room::STATUS_OCCUPIED, 'stay_status' => Room::STATUS_OVERSTAY]) === S::OCCUPIED,
    'OVERSTAY cuenta como OCCUPIED');
checkAvail(S::classify(['status' => Room::STATUS_FREE, 'stay_status' => Room::STATUS_RESERVED, 'guest_inside' => true]) === S::OCCUPIED,
    'huésped dentro gana a RESERVED');
checkAvail(S::classify(['status' => Room::STATUS_FREE, 'stay_status' => Room::STATUS_RESERVED, 'workers_inside' => 1]) === S::OCCUPIED,
    'trabajador dentro gana a RESERVED');
checkAvail(S::classify(['status' => Room::STATUS_FREE, 'guest_inside' => true]) === S::OCCUPIED,
    'presencia sin estancia es OCCUPIED');
checkAvail(S::classify(['status' => Room::STATUS_OCCUPIED, 'stay_status' => Room::STATUS_OCCUPIED, 'guest_inside' => false]) === S::OCCUPIED,
    'ocupación sin confirmar sigue OCCUPIED');

// --- Mantenimiento ----------------------------------------------------------
foreach ([Room::STATUS_CLEANING, Room::STATUS_OUT_OF_SERVICE] as $st) {
    checkAvail(S::classify(['status' => $st]) === S::UNAVAILABLE, "$st es UNAVAILABLE");
    checkAvail(
        S::classify(['status' => $st, 'stay_status' => Room::STATUS_OCCUPIED, 'guest_inside' => true, 'workers_inside' => 2]) === S::UNAVAILABLE,
        "$st gana a ocupado/reservado"
    );
}
checkAvail(S::classify(['status' => Room::STATUS_EXITED]) === S::FREE, 'EXITED es FREE');
checkAvail(S::classify(['status' => Room::STATUS_CLEANING, 'stay_status' => Room::STATUS_RESERVED]) === S::UNAVAILABLE,
    'CLEANING con reserva es UNAVAILABLE');

// --- Tipo de sala y defaults ------------------------------------------------
checkAvail(S::classify([]) === S::FREE, 'array vacío es FREE (sin estado)');

// --- guestInside ------------------------------------------------------------
$now = 1_800_000_000;
checkAvail(S::guestInside('PRESENT', gmdate('Y-m-d H:i:s', $now - 10), null, $now, 180) === true,
    'presencia PRESENT fresca es dentro');
checkAvail(S::guestInside('PRESENT', gmdate('Y-m-d H:i:s', $now - 181), null, $now, 180) === false,
    'presencia PRESENT caducada no es dentro');
checkAvail(S::guestInside('PRESENT', null, null, $now, 180) === false,
    'PRESENT sin hora no es dentro');
checkAvail(S::guestInside('ABSENT', gmdate('Y-m-d H:i:s', $now - 1), null, $now, 180) === false,
    'ABSENT no es dentro');
checkAvail(S::guestInside('ABSENT', null, '2026-12-15 10:00:00', $now, 180) === true,
    'entrada confirmada es dentro aunque la presencia esté ABSENT');
checkAvail(S::guestInside(null, null, '2026-12-15 10:00:00', $now, 180) === true,
    'entrada confirmada sin sesión IoT es dentro');
checkAvail(S::guestInside('PRESENT', 'basura', null, $now, 180) === false,
    'fecha inválida no cuenta como dentro');
checkAvail(S::guestInside('present', gmdate('Y-m-d H:i:s', $now), null, $now, 180) === true,
    'estado en minúsculas se normaliza');

// --- Wiring estático --------------------------------------------------------
$root = dirname(__DIR__, 3);
$routes = (string) file_get_contents($root . '/api/public/index.php');
$service = (string) file_get_contents($root . '/api/src/Domain/Rooms/RoomAvailabilityService.php');
$controller = (string) file_get_contents($root . '/api/src/Http/Controllers/RoomAvailabilityController.php');
checkAvail(str_contains($routes, "'/api/v1/rooms/availability'"), 'ruta registrada');
checkAvail(str_contains($routes, "RoomAvailabilityController") && str_contains($routes, "['rooms:read']"),
    'ruta con controlador y scope rooms:read');
$posLight = strpos($routes, "'/api/v1/rooms/light-states'");
$posAvail = strpos($routes, "'/api/v1/rooms/availability'");
$posId = strpos($routes, "'/api/v1/rooms/{id}/status'");
checkAvail($posAvail !== false && $posId !== false && $posAvail < $posId, 'ruta estática antes de /rooms/{id}');
checkAvail(str_contains($service, "rt.code = 'STANDARD'"), 'solo salas STANDARD');
checkAvail(substr_count($service, 'SELECT') === 1 || !str_contains($service, ')->query(') , 'una sola consulta en el servicio');
checkAvail(str_contains($service, "'room_id'") && str_contains($service, "'code'") && str_contains($service, "'state'"),
    'forma room_id/code/state');
checkAvail(!preg_match('/tuya/i', $service . $controller), 'sin Tuya');
checkAvail(!str_contains($service . $controller, 'setInterval') && !str_contains($service . $controller, 'cron'), 'sin pollers');
checkAvail(str_contains($controller, 'RoomAvailabilityService') && str_contains($controller, 'Response::json(200'),
    'controlador 200 JSON');

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);

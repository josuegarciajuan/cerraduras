<?php
declare(strict_types=1);

/**
 * F201 — integración del ciclo de entrada y de la unión de ocupaciones.
 *
 * Crea salas TST-* propias, ejecuta el servicio real y las borra al terminar.
 * No toca salas reales ni crea estancias.
 *
 * Run: php tests/Integration/F201RoomOccupationCycleTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationMergeService;
use App\Domain\RoomOccupations\RoomOccupationService;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Clock;
use App\Support\Config;

Config::load(__DIR__ . '/../../.env');

$pdo = PdoFactory::make();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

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

$typeId = (int) $pdo->query("SELECT id FROM room_types WHERE code = 'STANDARD' LIMIT 1")->fetchColumn();
if ($typeId <= 0) {
    $typeId = (int) $pdo->query('SELECT id FROM room_types ORDER BY id ASC LIMIT 1')->fetchColumn();
}

$createdRooms = [];
$makeRoom = static function (PDO $pdo, int $typeId, string $suffix) use (&$createdRooms): int {
    $slug = substr(preg_replace('/[^A-Za-z0-9]/', '', $suffix) ?? 'room', 0, 6);
    $code = 'TST-F201-' . $slug . '-' . substr(sha1((string) getmypid() . microtime(true)), 0, 8);
    $stmt = $pdo->prepare("INSERT INTO rooms (code, room_type_id, status) VALUES (:code, :type, 'FREE')");
    $stmt->execute([':code' => $code, ':type' => $typeId]);
    $id = (int) $pdo->lastInsertId();
    $createdRooms[] = $id;
    return $id;
};

$dropRoom = static function (PDO $pdo, int $roomId): void {
    $ids = $pdo->prepare('SELECT id FROM room_occupations WHERE room_id = :room');
    $ids->execute([':room' => $roomId]);
    $occ = array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN) ?: []);
    if ($occ !== []) {
        $in = implode(',', $occ);
        $pdo->exec('DELETE FROM hotel_camera_events WHERE occupation_id IN (' . $in . ')');
        $pdo->exec('DELETE FROM room_occupation_events WHERE occupation_id IN (' . $in . ')');
        $pdo->exec('DELETE FROM room_occupation_participants WHERE occupation_id IN (' . $in . ')');
        $pdo->exec('DELETE FROM room_occupations WHERE id IN (' . $in . ')');
    }
    $pdo->prepare('DELETE FROM rooms WHERE id = :id')->execute([':id' => $roomId]);
};

$service = new RoomOccupationService($pdo);
$merge = new OccupationMergeService($pdo);
$snapshotDir = '/tmp/opencode/f201-snapshots';
if (!is_dir($snapshotDir)) {
    @mkdir($snapshotDir, 0775, true);
}

try {
    echo "F201 — ciclo de entrada y unión\n";
    echo str_repeat('=', 60) . "\n\n";

    // 1. Caso real SENSORS: apertura 20:53:33, presencia, cierre 20:54:11.
    echo "1. SENSORS: apertura, presencia y cierre\n";
    $room1 = $makeRoom($pdo, $typeId, 'sensors');
    $openAt = '2026-12-01 19:53:33.972';
    $closeAt = '2026-12-01 19:54:11.944';
    $service->recordDoorState($room1, $openAt, 'OPEN', 'f201-sensors-open', null);
    $service->recordDoorState($room1, $closeAt, 'CLOSED', 'f201-sensors-close', null);
    $service->recordOccupancyConfirmed($room1, $closeAt, 'f201-sensors-confirm');

    $rows = $pdo->prepare('SELECT * FROM room_occupations WHERE room_id = :room ORDER BY id');
    $rows->execute([':room' => $room1]);
    $occupations = $rows->fetchAll();
    check('una sola ocupación', count($occupations) === 1, (string) count($occupations));
    $occ = $occupations[0] ?? [];
    check('estado OCCUPIED', ($occ['status'] ?? '') === 'OCCUPIED', (string) ($occ['status'] ?? ''));
    check('inicio en la apertura', ($occ['opened_at'] ?? '') === $openAt, (string) ($occ['opened_at'] ?? ''));
    check('confirmación en el cierre', ($occ['confirmed_at'] ?? '') === $closeAt, (string) ($occ['confirmed_at'] ?? ''));
    check('ciclo confirmado', ($occ['entry_cycle_state'] ?? '') === 'CONFIRMED', (string) ($occ['entry_cycle_state'] ?? ''));
    check('sin plazo pendiente', ($occ['entry_deadline_at'] ?? null) === null);

    $ev = $pdo->prepare('SELECT event_type, COUNT(*) n FROM room_occupation_events WHERE occupation_id = :id GROUP BY event_type');
    $ev->execute([':id' => (int) ($occ['id'] ?? 0)]);
    $counts = [];
    foreach ($ev->fetchAll() as $row) {
        $counts[$row['event_type']] = (int) $row['n'];
    }
    check('evento DOOR_OPENED', ($counts['DOOR_OPENED'] ?? 0) === 1, json_encode($counts));
    check('evento DOOR_CLOSED', ($counts['DOOR_CLOSED'] ?? 0) === 1, json_encode($counts));
    check('evento PRESENCE_CONFIRMED', ($counts['PRESENCE_CONFIRMED'] ?? 0) === 1, json_encode($counts));

    // 2. Caso CREDENTIAL: credencial 23:34:18, apertura 1,5 s después, cierre 27 s después.
    echo "\n2. CREDENTIAL: espera, apertura y cierre\n";
    $room2 = $makeRoom($pdo, $typeId, 'credential');
    $credAt = '2026-11-27 23:34:18.326';
    $open2 = '2026-11-27 23:34:19.803';
    $close2 = '2026-11-27 23:34:45.331';
    Clock::freeze(new DateTimeImmutable($credAt, new DateTimeZone('UTC')));
    try {
        $service->recordCredentialAccepted($room2, 'NFC', 'f201-cred-accepted', []);
    } finally {
        Clock::unfreeze();
    }
    $service->recordDoorState($room2, $open2, 'OPEN', 'f201-cred-open', null);
    $service->recordDoorState($room2, $close2, 'CLOSED', 'f201-cred-close', null);
    $service->recordOccupancyConfirmed($room2, $close2, 'f201-cred-confirm');

    $rows->execute([':room' => $room2]);
    $occupations = $rows->fetchAll();
    check('credencial: una sola ocupación', count($occupations) === 1, (string) count($occupations));
    $occ2 = $occupations[0] ?? [];
    check('credencial: inicio en la credencial', ($occ2['opened_at'] ?? '') === $credAt, (string) ($occ2['opened_at'] ?? ''));
    check('credencial: confirmación en el cierre', ($occ2['confirmed_at'] ?? '') === $close2, (string) ($occ2['confirmed_at'] ?? ''));
    check('credencial: origen CREDENTIAL', ($occ2['origin'] ?? '') === 'CREDENTIAL', (string) ($occ2['origin'] ?? ''));

    // 3. Ciclo abierto que vence: se cierra con motivo explícito.
    echo "\n3. Ciclo abierto vencido\n";
    $room3 = $makeRoom($pdo, $typeId, 'expire');
    $service->recordDoorState($room3, '2026-12-01 10:00:00.000', 'OPEN', 'f201-expire-open', null);
    $pdo->prepare('UPDATE room_occupations SET entry_deadline_at = :at WHERE room_id = :room')
        ->execute([':at' => '2026-12-01 09:59:00.000', ':room' => $room3]);
    $service->expirePending(10);
    $rows->execute([':room' => $room3]);
    $occ3 = $rows->fetchAll()[0] ?? [];
    check('ciclo vencido: ENTRY_NOT_CONFIRMED', ($occ3['status'] ?? '') === 'ENTRY_NOT_CONFIRMED', (string) ($occ3['status'] ?? ''));
    check('ciclo vencido: motivo open_cycle_expired', ($occ3['close_reason'] ?? '') === 'open_cycle_expired', (string) ($occ3['close_reason'] ?? ''));
    check('ciclo vencido: estado EXPIRED', ($occ3['entry_cycle_state'] ?? '') === 'EXPIRED', (string) ($occ3['entry_cycle_state'] ?? ''));

    // 4. Credencial no usada: motivo credential_not_used.
    echo "\n4. Credencial no usada\n";
    $room4 = $makeRoom($pdo, $typeId, 'cred-expire');
    $service->recordCredentialAccepted($room4, 'NFC', 'f201-cred-expire', []);
    $pdo->prepare('UPDATE room_occupations SET entry_deadline_at = :at WHERE room_id = :room')
        ->execute([':at' => '2026-12-01 09:59:00.000', ':room' => $room4]);
    $service->expirePending(10);
    $rows->execute([':room' => $room4]);
    $occ4 = $rows->fetchAll()[0] ?? [];
    check('credencial vencida: motivo credential_not_used', ($occ4['close_reason'] ?? '') === 'credential_not_used', (string) ($occ4['close_reason'] ?? ''));

    // 5. Cierre sin confirmar: motivo entry_not_confirmed_after_close.
    echo "\n5. Cierre sin confirmar\n";
    $room5 = $makeRoom($pdo, $typeId, 'close-expire');
    $service->recordDoorState($room5, '2026-12-01 10:00:00.000', 'OPEN', 'f201-close-expire-open', null);
    $service->recordDoorState($room5, '2026-12-01 10:00:10.000', 'CLOSED', 'f201-close-expire-close', null);
    $pdo->prepare('UPDATE room_occupations SET entry_deadline_at = :at WHERE room_id = :room')
        ->execute([':at' => '2026-12-01 09:59:00.000', ':room' => $room5]);
    $service->expirePending(10);
    $rows->execute([':room' => $room5]);
    $occ5 = $rows->fetchAll()[0] ?? [];
    check('cierre vencido: motivo entry_not_confirmed_after_close', ($occ5['close_reason'] ?? '') === 'entry_not_confirmed_after_close', (string) ($occ5['close_reason'] ?? ''));

    // 6. Unión y rollback de una pareja sintética.
    echo "\n6. Unión y rollback\n";
    $room6 = $makeRoom($pdo, $typeId, 'merge');
    $sourceOpen = '2026-12-01 20:00:00.000';
    $targetAt = '2026-12-01 20:00:38.000';
    $service->recordDoorState($room6, $sourceOpen, 'OPEN', 'f201-merge-open', null);
    $pdo->prepare('UPDATE room_occupations SET entry_deadline_at = :at WHERE room_id = :room')
        ->execute([':at' => '2026-12-01 19:59:00.000', ':room' => $room6]);
    $service->expirePending(10);
    $rows->execute([':room' => $room6]);
    $source = $rows->fetchAll()[0] ?? [];
    $service->recordOccupancyConfirmed($room6, $targetAt, 'f201-merge-confirm');
    $rows->execute([':room' => $room6]);
    $all = $rows->fetchAll();
    $target = null;
    foreach ($all as $row) {
        if ((string) $row['status'] === 'OCCUPIED') {
            $target = $row;
        }
    }
    check('pareja sintética creada', $source !== [] && $target !== null);
    $sourceId = (int) ($source['id'] ?? 0);
    $targetId = (int) ($target['id'] ?? 0);
    $targetOpened = (string) ($target['opened_at'] ?? '');

    $result = $merge->merge([
        'target_id' => $targetId,
        'source_ids' => [$sourceId],
        'opened_at' => $sourceOpen,
        'origin' => 'SENSORS',
    ], true, $snapshotDir, 'test');
    check('unión aplicada', ($result['applied'] ?? false) === true);
    check('snapshot escrito', is_string($result['snapshot_path'] ?? null) && is_file((string) $result['snapshot_path']));
    $left = $pdo->prepare('SELECT COUNT(*) FROM room_occupations WHERE id = :id');
    $left->execute([':id' => $sourceId]);
    check('origen eliminado', (int) $left->fetchColumn() === 0);
    $targetRow = $pdo->prepare('SELECT * FROM room_occupations WHERE id = :id');
    $targetRow->execute([':id' => $targetId]);
    $merged = $targetRow->fetch();
    check('destino conserva el inicio más antiguo', ($merged['opened_at'] ?? '') === $sourceOpen, (string) ($merged['opened_at'] ?? ''));
    $ev->execute([':id' => $targetId]);
    $counts = [];
    foreach ($ev->fetchAll() as $row) {
        $counts[$row['event_type']] = (int) $row['n'];
    }
    check('evento de apertura movido', ($counts['DOOR_OPENED'] ?? 0) === 1, json_encode($counts));
    check('ENTRY_TIMEOUT eliminado', ($counts['ENTRY_TIMEOUT'] ?? 0) === 0, json_encode($counts));
    check('presencia conservada', ($counts['PRESENCE_CONFIRMED'] ?? 0) === 1, json_encode($counts));

    $rollback = $merge->rollback((string) $result['snapshot_path']);
    check('rollback aplicado', ($rollback['restored'] ?? false) === true);
    $targetRow->execute([':id' => $targetId]);
    $restored = $targetRow->fetch();
    check('destino restaurado', ($restored['opened_at'] ?? '') === $targetOpened, (string) ($restored['opened_at'] ?? ''));
    $left->execute([':id' => $sourceId]);
    check('origen restaurado', (int) $left->fetchColumn() === 1);
    $ev->execute([':id' => $sourceId]);
    $counts = [];
    foreach ($ev->fetchAll() as $row) {
        $counts[$row['event_type']] = (int) $row['n'];
    }
    check('ENTRY_TIMEOUT restaurado', ($counts['ENTRY_TIMEOUT'] ?? 0) === 1, json_encode($counts));
} finally {
    foreach (array_reverse($createdRooms) as $roomId) {
        $dropRoom($pdo, $roomId);
    }
}

echo "\nResultado: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

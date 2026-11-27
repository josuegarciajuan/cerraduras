<?php
declare(strict_types=1);

/**
 * bin/room-pack-provision.php — alta de un pack y su habitación.
 *
 * Crea (o reutiliza) un `device_packs` vinculado a una antena Zigbee y una
 * `rooms` del tipo indicado, enlazada a ese pack. Idempotente y con dry-run
 * por defecto.
 *
 * Qué NO hace: no crea dispositivos, no mueve sensores, no aplica mapas, no
 * reinicia servicios y no toca packs/salas ajenos.
 *
 * Uso:
 *   php bin/room-pack-provision.php --pack=radar-doble --room=Hab-radar-doble \
 *       --antenna=oficina-2 --dry-run
 *   php bin/room-pack-provision.php --pack=radar-doble --room=Hab-radar-doble \
 *       --antenna=oficina-2 --apply
 *
 * Opciones:
 *   --pack=<code>        código del pack (obligatorio)
 *   --pack-name=<texto>  nombre visible del pack (defecto: el código)
 *   --room=<code>        código de la sala (obligatorio)
 *   --antenna=<code>     antena Zigbee destino (obligatorio en el alta)
 *   --type=<code>        tipo de sala (defecto STANDARD)
 *   --floor=<n>          planta (defecto 0)
 *   --apply              escribe (sin él, dry-run)
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = [
    'pack' => null,
    'pack-name' => null,
    'room' => null,
    'antenna' => null,
    'type' => 'STANDARD',
    'floor' => '0',
    'apply' => false,
];

foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(pack|pack-name|room|antenna|type|floor)=(.+)$/', $arg, $m) === 1) {
        $opts[$m[1]] = $m[2];
    } elseif ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '--dry-run') {
        $opts['apply'] = false;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/room-pack-provision.php --pack=<code> --room=<code> --antenna=<code> [--apply]\n";
        exit(0);
    } else {
        fwrite(STDERR, "[room-pack-provision] argumento desconocido: {$arg}\n");
        exit(2);
    }
}

$log = static function (string $msg): void {
    echo "[room-pack-provision] {$msg}\n";
};
$fail = static function (string $msg, int $code = 1) use ($log): void {
    $log('ERROR: ' . $msg);
    exit($code);
};

$packCode = trim((string) $opts['pack']);
$roomCode = trim((string) $opts['room']);
$antennaCode = trim((string) $opts['antenna']);
$typeCode = trim((string) $opts['type']);
$packName = trim((string) ($opts['pack-name'] ?? '')) !== '' ? trim((string) $opts['pack-name']) : $packCode;
$floor = (int) $opts['floor'];
$apply = (bool) $opts['apply'];

if ($packCode === '' || mb_strlen($packCode) > 32) {
    $fail('--pack=<code> obligatorio (máx. 32)');
}
if ($roomCode === '' || mb_strlen($roomCode) > 32) {
    $fail('--room=<code> obligatorio (máx. 32)');
}
if ($antennaCode === '') {
    $fail('--antenna=<code> obligatorio');
}
if ($floor < 0 || $floor > 99) {
    $fail('--floor debe estar entre 0 y 99');
}

$pdo = PdoFactory::make();

$stmt = $pdo->prepare('SELECT id, code, name, antenna_id FROM device_packs WHERE code = :c LIMIT 1');
$stmt->execute([':c' => $packCode]);
$pack = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

$stmt = $pdo->prepare('SELECT id, code, external_name, enabled FROM zigbee_antennas WHERE code = :c LIMIT 1');
$stmt->execute([':c' => $antennaCode]);
$antenna = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if ($antenna === null) {
    $fail('antena no encontrada: ' . $antennaCode);
}
if ((int) $antenna['enabled'] !== 1) {
    $fail('la antena ' . $antennaCode . ' está deshabilitada');
}
$antennaId = (int) $antenna['id'];
$log('antena: ' . $antennaCode . ' (id ' . $antennaId . ')');

$stmt = $pdo->prepare('SELECT id, code FROM room_types WHERE code = :c LIMIT 1');
$stmt->execute([':c' => $typeCode]);
$roomType = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
if ($roomType === null) {
    $fail('tipo de sala no encontrado: ' . $typeCode);
}
$roomTypeId = (int) $roomType['id'];

$stmt = $pdo->prepare('SELECT id, code, pack_id FROM rooms WHERE code = :c LIMIT 1');
$stmt->execute([':c' => $roomCode]);
$room = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

// --- Pack ---------------------------------------------------------------
if ($pack === null) {
    $log('pack: crear ' . $packCode . ' («' . $packName . '») en antena ' . $antennaCode);
} else {
    if ((string) $pack['name'] !== $packName) {
        $log('pack: existe id ' . (int) $pack['id'] . '; se conserva su nombre «' . $pack['name'] . '»');
    } else {
        $log('pack: existe id ' . (int) $pack['id'] . ' («' . $pack['name'] . '»)');
    }
    if ($pack['antenna_id'] !== null && (int) $pack['antenna_id'] !== $antennaId) {
        $fail('el pack ' . $packCode . ' ya está vinculado a la antena id ' . (int) $pack['antenna_id']
            . '; cambia la antena del pack antes de crearlo en ' . $antennaCode);
    }
    if ($pack['antenna_id'] === null) {
        $log('pack: se vincula a la antena ' . $antennaCode);
    }
}

// --- Sala ---------------------------------------------------------------
if ($room !== null) {
    $log('sala: existe id ' . (int) $room['id'] . ' (' . $room['code'] . ')');
    if ($pack !== null && (int) ($room['pack_id'] ?? 0) === (int) $pack['id']) {
        $log('sala: ya está vinculada al pack ' . $packCode);
    } elseif ($room['pack_id'] !== null) {
        $fail('la sala ' . $roomCode . ' ya pertenece al pack id ' . (int) $room['pack_id']);
    } else {
        $log('sala: se vincula al pack ' . $packCode);
    }
} else {
    $log('sala: crear ' . $roomCode . ' tipo ' . $typeCode . ' (planta ' . $floor . ') vinculada al pack ' . $packCode);
}

if (!$apply) {
    $log('--dry-run: no se escribe nada. Usa --apply para provisionar.');
    exit(0);
}

$pdo->beginTransaction();
try {
    if ($pack === null) {
        $stmt = $pdo->prepare(
            'INSERT INTO device_packs (code, name, antenna_id, antenna_state, created_at, updated_at)
             VALUES (:c, :n, :a, \'STABLE\', UTC_TIMESTAMP(3), UTC_TIMESTAMP(3))'
        );
        $stmt->execute([':c' => $packCode, ':n' => $packName, ':a' => $antennaId]);
        $packId = (int) $pdo->lastInsertId();
    } else {
        $packId = (int) $pack['id'];
        if ($pack['antenna_id'] === null) {
            $stmt = $pdo->prepare('UPDATE device_packs SET antenna_id = :a, updated_at = UTC_TIMESTAMP(3) WHERE id = :id');
            $stmt->execute([':a' => $antennaId, ':id' => $packId]);
        }
    }

    if ($room === null) {
        $stmt = $pdo->prepare(
            "INSERT INTO rooms (code, room_type_id, pack_id, simulated_override, status, notes, floor)
             VALUES (:c, :rt, :pk, NULL, 'FREE', :notes, :floor)"
        );
        $stmt->execute([
            ':c' => $roomCode,
            ':rt' => $roomTypeId,
            ':pk' => $packId,
            ':notes' => 'Alta con room-pack-provision.php',
            ':floor' => $floor,
        ]);
        $roomId = (int) $pdo->lastInsertId();
    } else {
        $roomId = (int) $room['id'];
        if ($room['pack_id'] === null) {
            $stmt = $pdo->prepare('UPDATE rooms SET pack_id = :pk WHERE id = :id');
            $stmt->execute([':pk' => $packId, ':id' => $roomId]);
        }
    }
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $fail('no se pudo provisionar: ' . $e->getMessage());
}

$log('OK: pack ' . $packCode . ' (id ' . $packId . ') · sala ' . $roomCode . ' (id ' . $roomId . ')');
$log('Siguiente: dar de alta los dispositivos del pack (radar-provision.php / provision-door.php).');
exit(0);

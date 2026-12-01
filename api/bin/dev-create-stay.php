<?php
declare(strict_types=1);

/**
 * bin/dev-create-stay.php
 *
 * Dev helper: inserts a RESERVED stay directly in the DB so we can exercise
 * /stays endpoints before QR issuance is wired (TSK-061 onwards).
 *
 * F194: solo se permite la sala sintética `TST-*`. Una sala real o DEMO se
 * rechaza sin escribir.
 *
 * Usage:
 *   php bin/dev-create-stay.php <room_id> [duracion_minutos=60] [codtic=0]
 *
 * Prints the created stay id.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Stays\TestRoomPolicy;
use App\Support\Config;
use App\Infrastructure\Db\PdoFactory;
use App\Domain\Stays\StayRepository;

Config::load(__DIR__ . '/../.env');

$argv = $_SERVER['argv'] ?? [];
$args = array_slice($argv, 1);
$positional = [];
foreach ($args as $arg) {
    if ($arg === '--allow-real') {
        fwrite(STDERR, "refusing --allow-real (F194): solo salas TST-*\n");
        exit(2);
    }
    $positional[] = $arg;
}
$roomId = isset($positional[0]) ? (int) $positional[0] : 0;
$dur    = isset($positional[1]) ? (int) $positional[1] : 60;
$codtic = isset($positional[2]) ? (int) $positional[2] : 0;

if ($roomId <= 0) {
    fwrite(STDERR, "usage: php bin/dev-create-stay.php <room_id> [dur=60] [codtic=0]\n");
    exit(2);
}

$pdo = PdoFactory::make();

// F194: helper de desarrollo. No debe dejar estancias en salas reales ni DEMO.
$codeStmt = $pdo->prepare('SELECT code FROM rooms WHERE id = :id LIMIT 1');
$codeStmt->execute([':id' => $roomId]);
$roomCode = (string) ($codeStmt->fetchColumn() ?: '');
if ($roomCode === '') {
    fwrite(STDERR, "room {$roomId} not found\n");
    exit(2);
}
try {
    TestRoomPolicy::assertSafeRoom($roomCode);
} catch (\InvalidArgumentException $e) {
    fwrite(STDERR, "refusing to create a stay in non-synthetic room '{$roomCode}' (TST-* only): " . $e->getMessage() . "\n");
    exit(2);
}

$repo = new StayRepository($pdo);
$refs = $codtic > 0 ? ['codtic' => $codtic, 'temporada' => date('Y')] : [];
$id = $repo->insertReserved($roomId, $dur, $refs);

echo "created stay id={$id} room_id={$roomId} code={$roomCode} dur={$dur} codtic={$codtic}\n";

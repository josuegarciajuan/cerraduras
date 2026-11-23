<?php
declare(strict_types=1);

/**
 * bin/zigbee-pack-transfer.php — F147
 *
 * Mismo motor que el modal del panel, para operar por SSH:
 *
 *   php bin/zigbee-pack-transfer.php --pack=HOTEL1 --to=hotel-1            # preview
 *   php bin/zigbee-pack-transfer.php --pack=HOTEL1 --to=hotel-1 --apply    # abre ventana
 *   php bin/zigbee-pack-transfer.php --pack=HOTEL1 --to=hotel-1 --apply --wait=240
 *   php bin/zigbee-pack-transfer.php --status=12
 *   php bin/zigbee-pack-transfer.php --retry=12
 *   php bin/zigbee-pack-transfer.php --finish=12
 *   php bin/zigbee-pack-transfer.php --cancel=12
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntennaRepository;
use App\Domain\Zigbee\ZigbeePackTransferService;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$opts = [
    'pack' => null,
    'to' => null,
    'status' => null,
    'retry' => null,
    'finish' => null,
    'cancel' => null,
    'wait' => 0,
    'apply' => false,
];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(pack|to|status|retry|finish|cancel|wait)=(.+)$/', $arg, $m) === 1) {
        $opts[$m[1]] = $m[2];
    } elseif ($arg === '--apply') {
        $opts['apply'] = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uso: php bin/zigbee-pack-transfer.php --pack=<code> --to=<antena> [--apply] [--wait=240]\n";
        echo "     php bin/zigbee-pack-transfer.php --status|--retry|--finish|--cancel=<id>\n";
        exit(0);
    }
}

$print = static function (array $payload): void {
    print(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
};

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    fwrite(STDERR, "[zigbee-pack-transfer] ERROR BD: " . $e->getMessage() . "\n");
    exit(1);
}

$service = new ZigbeePackTransferService($pdo);

try {
    foreach (['status', 'retry', 'finish', 'cancel'] as $action) {
        if ($opts[$action] !== null && $opts[$action] !== '') {
            $id = (int) $opts[$action];
            $result = match ($action) {
                'status' => $service->status($id),
                'retry' => $service->retry($id),
                'finish' => $service->finish($id),
                'cancel' => $service->cancel($id),
            };
            $print($result);
            exit(in_array($result['transfer']['status'] ?? '', ['COMPLETED'], true) ? 0 : 2);
        }
    }

    if ($opts['pack'] === null || $opts['to'] === null) {
        fwrite(STDERR, "Indica --pack=<code> --to=<antena>\n");
        exit(2);
    }

    $packStmt = $pdo->prepare('SELECT id, code FROM device_packs WHERE code = :c LIMIT 1');
    $packStmt->execute([':c' => $opts['pack']]);
    $pack = $packStmt->fetch(PDO::FETCH_ASSOC);
    if ($pack === false) {
        fwrite(STDERR, "Pack no encontrado: {$opts['pack']}\n");
        exit(2);
    }
    $antenna = (new ZigbeeAntennaRepository($pdo))->findByCode((string) $opts['to']);
    if ($antenna === null) {
        fwrite(STDERR, "Antena no encontrada: {$opts['to']}\n");
        exit(2);
    }

    if (!$opts['apply']) {
        $print($service->preview((int) $pack['id'], $antenna->id));
        exit(0);
    }

    $started = $service->start((int) $pack['id'], $antenna->id, 'cli', true);
    $print($started);
    $transferId = (int) ($started['transfer']['id'] ?? 0);
    $wait = max(0, (int) $opts['wait']);
    if ($transferId === 0 || $wait === 0) {
        exit(0);
    }

    $deadline = time() + $wait;
    while (time() < $deadline) {
        sleep(3);
        // F150: el CLI avanza el motor igual que el worker, para que `--wait`
        // funcione aunque la unidad systemd no esté activa.
        try {
            $service->advanceById($transferId);
        } catch (Throwable) {
            // El lock lo puede tener el worker: se reintenta en el siguiente tick.
        }
        $status = $service->status($transferId);
        print(json_encode([
            'transfer' => $status['transfer']['status'],
            'summary' => $status['summary'],
            'devices' => array_map(static fn (array $d): array => [
                'kind' => $d['kind'],
                'ieee' => $d['ieee'],
                'status' => $d['status'],
                'error' => $d['error_message'],
            ], $status['transfer']['devices']),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
        if (in_array($status['transfer']['status'], ['COMPLETED', 'PARTIAL', 'FAILED', 'CANCELLED'], true)) {
            exit($status['transfer']['status'] === 'COMPLETED' ? 0 : 2);
        }
    }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '[zigbee-pack-transfer] ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}

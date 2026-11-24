<?php
declare(strict_types=1);

/**
 * bin/zigbee-transfer-worker.php — F150.
 *
 * Una pasada del motor de cambio de antena de packs. Lo invoca
 * `cerraduras-worker@zigbee-transfers` cada 2 s (worker-loop.sh). Así la
 * transferencia avanza aunque el panel esté cerrado: abrir ventana, detectar,
 * entrevistar, renombrar, adoptar, verificar, limpiar el origen y cerrar.
 *
 * Sin transferencias activas solo hace un SELECT y termina; no sondea MQTT ni
 * Tuya y no escribe nada.
 *
 * Uso:
 *   php bin/zigbee-transfer-worker.php
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Zigbee\ZigbeeAntennaConsistency;
use App\Domain\Zigbee\ZigbeePackTransferService;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

try {
    $pdo = PdoFactory::make();
} catch (Throwable $e) {
    fwrite(STDERR, '[zigbee-transfer-worker] ERROR BD: ' . $e->getMessage() . "\n");
    exit(1);
}

try {
    $service = new ZigbeePackTransferService($pdo);
    $report = $service->tick();
    // F153: mantiene fresca la comprobación de coherencia BD ↔ antena. Un
    // proceso Node por antena cada 60 s, nunca por petición del panel.
    try {
        $report['consistency'] = (new ZigbeeAntennaConsistency($pdo))->refreshCache(60);
    } catch (Throwable $e) {
        $report['consistency_error'] = mb_substr($e->getMessage(), 0, 160);
    }
    if (($report['transfers'] ?? 0) > 0 || ($report['cleanups'] ?? 0) > 0 || ($report['errors'] ?? 0) > 0
        || ($report['rechecks'] ?? 0) > 0
    ) {
        echo gmdate('c') . ' ' . json_encode($report, JSON_UNESCAPED_UNICODE) . "\n";
    }
    exit(($report['errors'] ?? 0) > 0 ? 2 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, '[zigbee-transfer-worker] ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}

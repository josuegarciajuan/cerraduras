#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * device-pack-swap.php — F187.
 *
 * Punto único para hacer efectivo el cambio del ESP entre dos packs. Sustituye
 * el `UPDATE devices SET pack_id` manual: valida, bloquea filas, reescribe la
 * etiqueta solo cuando menciona el pack de origen y deja auditoría.
 *
 * Uso:
 *   php bin/device-pack-swap.php --a=<chip> --b=<chip>            # dry-run
 *   php bin/device-pack-swap.php --a=<chip> --b=<chip> --apply    # intercambia
 *   php bin/device-pack-swap.php --chip=<chip> --pack=<id|código> --apply
 *
 * Repetir la operación ya aplicada no cambia nada: deja una fila
 * `device_pack_swap_reconciled` en `audit_log` y lo informa.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Devices\DevicePackSwapService;
use App\Infrastructure\Db\PdoFactory;
use App\Support\Config;

Config::load(__DIR__ . '/../.env');

$apply = false;
$confirm = false;
$chipA = null;
$chipB = null;
$chip = null;
$pack = null;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif ($arg === '--confirm') {
        $confirm = true;
    } elseif (preg_match('/^--a=(.+)$/', $arg, $m)) {
        $chipA = trim($m[1]);
    } elseif (preg_match('/^--b=(.+)$/', $arg, $m)) {
        $chipB = trim($m[1]);
    } elseif (preg_match('/^--chip=(.+)$/', $arg, $m)) {
        $chip = trim($m[1]);
    } elseif (preg_match('/^--pack=(.+)$/', $arg, $m)) {
        $pack = trim($m[1]);
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT,
            "Uso: php bin/device-pack-swap.php --a=<chip> --b=<chip> [--apply]\n"
            . "     php bin/device-pack-swap.php --a=<chip> --b=<chip> --confirm   (audita la disposición actual, sin escribir)\n"
            . "     php bin/device-pack-swap.php --chip=<chip> --pack=<id|código> [--apply]\n");
        exit(0);
    } else {
        fwrite(STDERR, "[device-pack-swap] argumento no reconocido: {$arg}\n");
        exit(2);
    }
}

$pdo = PdoFactory::make();
$service = new DevicePackSwapService($pdo);

$line = static function (string $text): void {
    fwrite(STDOUT, $text . "\n");
};

/**
 * @param list<array<string,mixed>> $plan
 */
$printPlan = static function (array $plan) use ($line): void {
    foreach ($plan as $row) {
        $line(sprintf(
            '  ESP %s  %s → %s   etiqueta: %s → %s   declarado: %s',
            (string) $row['external_id'],
            $row['from_pack_code'] ?? '—',
            $row['to_pack_code'] ?? '—',
            (string) ($row['label_before'] ?? ''),
            (string) ($row['label_after'] ?? ''),
            $row['declared_pack'] ?? '—'
        ));
    }
};

try {
    if ($chipA !== null || $chipB !== null) {
        if ($chipA === null || $chipB === null) {
            fwrite(STDERR, "[device-pack-swap] el intercambio necesita --a y --b\n");
            exit(2);
        }
        if ($confirm && $apply) {
            fwrite(STDERR, "[device-pack-swap] --confirm no modifica datos; no lo combines con --apply\n");
            exit(2);
        }
        $result = $confirm
            ? $service->confirm($chipA, $chipB)
            : $service->swap($chipA, $chipB, $apply);
    } elseif ($chip !== null || $pack !== null) {
        if ($chip === null || $pack === null) {
            fwrite(STDERR, "[device-pack-swap] mover necesita --chip y --pack\n");
            exit(2);
        }
        $packId = ctype_digit($pack)
            ? (int) $pack
            : (static function (PDO $pdo, string $code): int {
                $stmt = $pdo->prepare('SELECT id FROM device_packs WHERE code = :c');
                $stmt->execute([':c' => $code]);
                $id = $stmt->fetchColumn();
                if ($id === false) {
                    throw new RuntimeException("No existe el pack «{$code}»");
                }
                return (int) $id;
            })($pdo, strtoupper($pack));
        $result = $service->move($chip, $packId, $apply);
    } else {
        fwrite(STDERR, "[device-pack-swap] indica --a/--b o --chip/--pack (--help)\n");
        exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, '[device-pack-swap] ' . $e->getMessage() . "\n");
    exit(1);
}

$line($confirm ? 'Disposición actual (auditada, sin cambios):' : ($apply ? 'Aplicado:' : 'Simulación (sin cambios; añade --apply):'));
$printPlan($result['plan']);

if (!$confirm && $chipA !== null) {
    // Un intercambio es una involución: aplicarlo otra vez devuelve los ESP a
    // su pack anterior. Se avisa para que nadie lo repita «por si acaso».
    $line('Aviso: intercambiar los mismos dos ESP otra vez los devuelve a su pack anterior.');
}

if ($result['changed']) {
    $line($apply ? 'Estado actualizado y auditado.' : 'Se actualizarían ' . count($result['plan']) . ' dispositivos.');
    exit(0);
}

if ($confirm) {
    $line('Auditoría registrada (device_pack_swap_confirmed); no se modificó ningún dispositivo.');
} else {
    $line($apply
        ? 'Sin cambios: la base ya tenía ese estado; queda constancia en audit_log.'
        : 'Sin cambios pendientes: la base ya tiene ese estado.');
}
exit(0);

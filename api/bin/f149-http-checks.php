<?php
declare(strict_types=1);

/**
 * f149-http-checks.php — comprobaciones HTTP de las fases de F149.
 *
 * Es la única implementación de estas pruebas: la usan el runner
 * (`BLOCK 112x`) y `api/bin/verify-f149.sh`, para que no puedan divergir.
 *
 * Uso:
 *   php bin/f149-http-checks.php --phase=1
 *
 * Salida: una línea `PASS <mensaje>` o `FAIL <mensaje>` por comprobación.
 * Código de salida 0 solo si no hay ningún FAIL.
 *
 * Requisitos: API en marcha (API_BASE, por defecto http://127.0.0.1:8080) y
 * claves en seeds/dev_api_keys.txt.
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Support\Config;
use App\Infrastructure\Db\PdoFactory;

Config::load(__DIR__ . '/../.env');

$phase = 1;
foreach ($argv as $arg) {
    if (preg_match('/^--phase=(\d+)$/', $arg, $m)) {
        $phase = (int) $m[1];
    }
}
$apiBase = rtrim(getenv('API_BASE') ?: 'http://127.0.0.1:8080', '/');

$passed = 0;
$failed = 0;

function p(string $msg): void
{
    global $passed;
    $passed++;
    echo 'PASS ' . $msg . "\n";
}

function f(string $msg, string $detail = ''): void
{
    global $failed;
    $failed++;
    echo 'FAIL ' . $msg . ($detail !== '' ? ' — ' . $detail : '') . "\n";
}

function check(bool $cond, string $msg, string $detail = ''): void
{
    $cond ? p($msg) : f($msg, $detail);
}

/** Lee una clave del fichero de seeds (nunca la imprime). */
function apiKey(string $code): string
{
    $file = __DIR__ . '/../seeds/dev_api_keys.txt';
    if (!is_file($file)) {
        return '';
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^' . preg_quote($code, '/') . '\s+(\S+)/', trim($line), $m)) {
            return $m[1] === 'EXISTING' ? '' : $m[1];
        }
    }
    return '';
}

/**
 * @param array{key?:string,body?:array|null,headers?:list<string>} $opts
 * @return array{code:int,body:string,json:mixed}
 */
function http(string $method, string $path, array $opts = []): array
{
    global $apiBase;
    $ch = curl_init($apiBase . $path);
    $headers = $opts['headers'] ?? [];
    if (!empty($opts['key'])) {
        $headers[] = 'X-API-Key: ' . $opts['key'];
    }
    $body = null;
    if (array_key_exists('body', $opts)) {
        $body = $opts['body'] === null ? 'null' : json_encode($opts['body'], JSON_UNESCAPED_UNICODE);
        $headers[] = 'Content-Type: application/json';
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 15,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode($raw, true);
    return ['code' => $code, 'body' => $raw, 'json' => $json];
}

function db(): ?PDO
{
    try {
        return PdoFactory::make();
    } catch (\Throwable $e) {
        return null;
    }
}

$admin = apiKey('ADMIN-CLI');

// ─────────────────────────────────────────────────────────────────────
// Fase 1 — planta de la habitación y KPIs
// ─────────────────────────────────────────────────────────────────────
function phase1(string $admin): void
{
    if ($admin === '') {
        f('F149: ADMIN-CLI no disponible en el fichero de seeds');
        return;
    }
    $pdo = db();
    $typeId = 1;
    if ($pdo !== null) {
        $stmt = $pdo->query("SELECT id FROM room_types WHERE code = 'STANDARD' LIMIT 1");
        $v = $stmt ? $stmt->fetchColumn() : false;
        if ($v !== false && $v !== null) {
            $typeId = (int) $v;
        }
    }

    // Sala sintética: alta con planta.
    $res = http('POST', '/api/v1/rooms', ['key' => $admin, 'body' => ['code' => 'T149-A', 'room_type_id' => $typeId, 'floor' => 7]]);
    check($res['code'] === 201, 'F149: alta de sala con planta (201)', 'HTTP ' . $res['code'] . ' ' . substr($res['body'], 0, 200));
    $roomId = is_array($res['json']) ? (int) ($res['json']['id'] ?? 0) : 0;
    if ($roomId === 0) {
        // Puede existir de una corrida previa sin limpiar: la reutilizamos.
        $lookup = http('GET', '/api/v1/rooms?limit=200', ['key' => $admin]);
        foreach (($lookup['json']['items'] ?? []) as $item) {
            if (($item['code'] ?? '') === 'T149-A') {
                $roomId = (int) $item['id'];
            }
        }
    }
    check($roomId > 0, 'F149: sala sintética disponible', 'no se pudo crear ni localizar T149-A');
    if ($roomId === 0) {
        return;
    }

    $patch = http('PATCH', '/api/v1/rooms/' . $roomId, ['key' => $admin, 'body' => ['floor' => 8]]);
    check($patch['code'] === 200 && (int) ($patch['json']['floor'] ?? -1) === 8, 'F149: PATCH cambia la planta a 8', 'HTTP ' . $patch['code']);

    $list = http('GET', '/api/v1/rooms?floor=8&limit=200', ['key' => $admin]);
    $items = $list['json']['items'] ?? [];
    $codes = array_map(static fn($x) => $x['code'] ?? '', $items);
    $allEight = $items !== [] && count(array_filter($items, static fn($x) => (int) ($x['floor'] ?? 0) === 8)) === count($items);
    check($list['code'] === 200 && in_array('T149-A', $codes, true) && $allEight, 'F149: /rooms?floor=8 devuelve solo esa planta');

    $neg = http('POST', '/api/v1/rooms', ['key' => $admin, 'body' => ['code' => 'T149-NEG', 'room_type_id' => $typeId, 'floor' => -1]]);
    check($neg['code'] === 422 && str_contains($neg['body'], 'invalid_floor'), 'F149: planta negativa → 422 invalid_floor', 'HTTP ' . $neg['code']);

    $txt = http('POST', '/api/v1/rooms', ['key' => $admin, 'body' => ['code' => 'T149-TXT', 'room_type_id' => $typeId, 'floor' => 'planta']]);
    check($txt['code'] === 422 && str_contains($txt['body'], 'invalid_floor'), 'F149: planta no numérica → 422 invalid_floor', 'HTTP ' . $txt['code']);

    // KPIs sin dispositivos.
    $live = http('GET', '/api/v1/analytics/live', ['key' => $admin]);
    $counts = $live['json']['counts'] ?? [];
    check(array_key_exists('rooms_no_devices', $counts), 'F149: analytics/live expone rooms_no_devices');
    check(array_key_exists('rooms_kpi', $counts), 'F149: analytics/live expone rooms_kpi');
    check((int) ($counts['rooms_no_devices'] ?? 0) >= 1, 'F149: hay al menos una sala sin dispositivos');

    $roomRow = null;
    foreach (($live['json']['rooms'] ?? []) as $r) {
        if (($r['code'] ?? '') === 'T149-A') {
            $roomRow = $r;
        }
    }
    check($roomRow !== null, 'F149: T149-A aparece en analytics/live');
    if ($roomRow !== null) {
        check(($roomRow['device_state'] ?? '') === 'NO_DEVICES', 'F149: sala sin pack → device_state NO_DEVICES', (string) ($roomRow['device_state'] ?? 'null'));
        check(($roomRow['kpi_eligible'] ?? null) === false, 'F149: sala sin pack fuera de KPIs');
        check((int) ($roomRow['floor'] ?? 0) === 8, 'F149: analytics/live devuelve la planta');
    }

    $ar = http('GET', '/api/v1/analytics/rooms?days=7&floor=8', ['key' => $admin]);
    $rooms = $ar['json']['items'] ?? [];
    $onlyEight = $rooms !== [] && count(array_filter($rooms, static fn($x) => (int) ($x['floor'] ?? 0) === 8)) === count($rooms);
    $marked = false;
    foreach ($rooms as $r) {
        if (($r['code'] ?? '') === 'T149-A' && ($r['kpi_eligible'] ?? null) === false) {
            $marked = true;
        }
    }
    check($ar['code'] === 200 && $onlyEight, 'F149: analytics/rooms filtra por planta');
    check($marked, 'F149: analytics/rooms marca kpi_eligible=false');

    $ov = http('GET', '/api/v1/analytics/overview?days=7', ['key' => $admin]);
    $oc = $ov['json']['kpis'] ?? [];
    check(array_key_exists('rooms_no_devices', $oc) && (int) $oc['rooms_no_devices'] >= 1, 'F149: overview cuenta las salas sin dispositivos');
    check(isset($oc['rooms_total']), 'F149: overview mantiene rooms_total');

    // Panel: campo de planta y KPI propio.
    $root = dirname(__DIR__); // api/
    $panelIndex = (string) file_get_contents($root . '/public/panel/index.html');
    $panelJs = (string) file_get_contents($root . '/public/panel/assets/panel-v2.js');
    check(str_contains($panelIndex, 'id="rmf_floor"'), 'F149: el formulario de sala tiene «Planta»');
    check(str_contains($panelJs, "v2Kpi('Sin dispositivos'"), 'F149: el panel muestra el KPI «Sin dispositivos»');
    check(str_contains($panelJs, 'roomFloorFilter'), 'F149: el panel filtra por planta');

    // Limpieza de la sala sintética (mismo orden FK-safe que purge_synthetic_room).
    if ($pdo !== null) {
        $pdo->beginTransaction();
        foreach ([
            'hotel_camera_event_targets', 'hotel_camera_events', 'room_occupation_events',
            'room_occupation_participants', 'room_occupations', 'worker_sessions',
            'access_events', 'key_access_events', 'presence_events', 'iot_sessions',
            'stays', 'qr_credentials', 'anomalies', 'debts', 'camera_recordings',
            'warehouse_visits', 'warehouse_state', 'timbre_movements', 'timbre_state',
            'room_sensor_state', 'hotel_camera_rooms',
        ] as $table) {
            try {
                if ($table === 'hotel_camera_event_targets') {
                    $pdo->prepare("DELETE FROM hotel_camera_event_targets WHERE event_id IN (SELECT id FROM hotel_camera_events WHERE room_id = :id)")->execute([':id' => $roomId]);
                } else {
                    $pdo->prepare("DELETE FROM {$table} WHERE room_id = :id")->execute([':id' => $roomId]);
                }
            } catch (\Throwable $e) {
                // Tabla sin room_id o inexistente: se ignora.
            }
        }
        $pdo->prepare('DELETE FROM rooms WHERE id = :id')->execute([':id' => $roomId]);
        $pdo->commit();
        // Cualquier residuo de corridas previas (incluidas salas que sí se crearon).
        foreach (['T149-A', 'T149-NEG', 'T149-TXT'] as $code) {
            $stmt = $pdo->prepare('SELECT id FROM rooms WHERE code = :c');
            $stmt->execute([':c' => $code]);
            $rid = (int) ($stmt->fetchColumn() ?: 0);
            if ($rid > 0) {
                try { $pdo->prepare('DELETE FROM rooms WHERE id = :id')->execute([':id' => $rid]); } catch (\Throwable $e) {}
            }
        }
        $left = (int) $pdo->query('SELECT COUNT(*) FROM rooms WHERE code IN ("T149-A","T149-NEG","T149-TXT")')->fetchColumn();
        check($left === 0, 'F149: sala sintética purgada', 'quedan ' . $left);
    }
}

// ─────────────────────────────────────────────────────────────────────
switch ($phase) {
    case 1:
        phase1($admin);
        break;
    default:
        f('F149: fase HTTP ' . $phase . ' no implementada todavía');
        break;
}

echo "\n";
echo "Resultados F149 HTTP (fase {$phase}): {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

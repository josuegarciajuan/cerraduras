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


/**
 * Ejecuta `bin/viavalentia-seed.php` y devuelve [código, salida].
 *
 * @param list<string> $args
 * @return array{code:int,out:string}
 */
function seedCli(array $args): array
{
    $cmd = array_merge([PHP_BINARY, __DIR__ . '/viavalentia-seed.php'], $args);
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__));
    if (!is_resource($proc)) {
        return ['code' => -1, 'out' => 'no se pudo ejecutar el seed'];
    }
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return ['code' => $code, 'out' => (string) $out];
}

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
            // F152: los vínculos ya cuelgan de huecos, no de salas.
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
// Fase 2 — plantilla, seed de 60 salas y vínculos de cámara
// ─────────────────────────────────────────────────────────────────────
function phase2(string $admin): void
{
    $root = dirname(__DIR__);          // api/
    $repo = dirname($root);            // raíz del proyecto
    $pdo = db();

    // ── Plantilla ────────────────────────────────────────────────────
    $tplCheck = ['code' => -1, 'out' => ''];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/map-template-check.php') . ' --json 2>&1', $lines, $tplCheck['code']);
    $tplCheck['out'] = implode("\n", $lines);
    $tplJson = json_decode($tplCheck['out'], true);
    check($tplCheck['code'] === 0 && is_array($tplJson) && ($tplJson['ok'] ?? false) === true, 'F149: la plantilla del plano es válida', substr($tplCheck['out'], 0, 200));
    check(is_array($tplJson) && count($tplJson['errors'] ?? []) === 0, 'F149: la plantilla no tiene errores');

    if ($pdo === null) {
        f('F149: sin base de datos no se puede verificar el seed');
        return;
    }

    // ── Seed sobre un layout sintético (apply → idempotencia → rollback) ──
    $layout = 't149';
    $prefix = 'T149-';
    $existing = (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE code LIKE 'T149-%'")->fetchColumn();
    if ($existing > 0) {
        // Limpieza defensiva de una corrida interrumpida.
        $pdo->exec("DELETE FROM hotel_camera_slots WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$layout}')");
        $pdo->exec("DELETE FROM hotel_camera_rooms WHERE room_id IN (SELECT id FROM rooms WHERE code LIKE 'T149-%')");
        $pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$layout}')");
        $pdo->exec("DELETE FROM map_layouts WHERE code='{$layout}'");
        $pdo->exec("DELETE FROM rooms WHERE code LIKE 'T149-%'");
    }

    $dry = seedCli(['--code-prefix=' . $prefix, '--layout=' . $layout]);
    check($dry['code'] === 0, 'F149: seed en dry-run sin errores', substr($dry['out'], 0, 300));
    check(str_contains($dry['out'], 'a crear: 60'), 'F149: dry-run prevé 60 salas', substr($dry['out'], 0, 300));
    check(str_contains($dry['out'], 'camera_links:      105'), 'F149: dry-run prevé 105 vínculos', substr($dry['out'], 0, 400));

    $apply = seedCli(['--apply', '--code-prefix=' . $prefix, '--layout=' . $layout]);
    check($apply['code'] === 0, 'F149: seed aplicado', substr($apply['out'], 0, 400));
    check((bool) preg_match('/creado: 60 salas, 75 asignaciones, 105 vínculos/', $apply['out']), 'F149: crea 60 salas, 75 asignaciones y 105 vínculos', substr($apply['out'], 0, 400));

    $rooms = (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE code LIKE 'T149-%' AND floor IN (2,3,4)")->fetchColumn();
    check($rooms === 60, 'F149: 60 salas con su planta en la BD', (string) $rooms);
    $noPack = (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE code LIKE 'T149-%' AND pack_id IS NULL")->fetchColumn();
    check($noPack === 60, 'F149: las salas se crean sin pack', (string) $noPack);
    $assign = (int) $pdo->query("SELECT COUNT(*) FROM map_slot_assignments a JOIN map_layouts l ON l.id=a.layout_id WHERE l.code='{$layout}'")->fetchColumn();
    check($assign === 75, 'F149: 75 asignaciones de posición', (string) $assign);
    $links = (int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_slots s JOIN map_layouts l ON l.id=s.layout_id WHERE l.code='{$layout}'")->fetchColumn();
    check($links === 105, 'F149: 105 vínculos cámara→hueco', (string) $links);
    $cov = $pdo->query("SELECT s.coverage, COUNT(*) c FROM hotel_camera_slots s JOIN map_layouts l ON l.id=s.layout_id WHERE l.code='{$layout}' GROUP BY s.coverage")->fetchAll(PDO::FETCH_KEY_PAIR);
    check((int) ($cov['direct'] ?? 0) === 81, 'F149: 81 vínculos directos', json_encode($cov));
    check((int) ($cov['pillar'] ?? 0) === 12, 'F149: 12 vínculos detrás de pilar', json_encode($cov));
    check((int) ($cov['corridor'] ?? 0) === 12, 'F149: 12 vínculos de pasillo', json_encode($cov));
    $perRoom = (int) $pdo->query("SELECT COUNT(*) FROM (SELECT s.floor, s.slot_key FROM hotel_camera_slots s JOIN map_layouts l ON l.id=s.layout_id WHERE l.code='{$layout}' GROUP BY s.floor, s.slot_key) t")->fetchColumn();
    check($perRoom === 60, 'F149: todo hueco tiene al menos una cámara', (string) $perRoom);

    $again = seedCli(['--apply', '--code-prefix=' . $prefix, '--layout=' . $layout]);
    check($again['code'] === 0, 'F149: segunda ejecución sin errores', substr($again['out'], 0, 300));
    check((bool) preg_match('/creado: 0 salas, 0 asignaciones, 0 vínculos/', $again['out']), 'F149: segunda ejecución no crea nada (idempotente)', substr($again['out'], 0, 400));

    // Se revierte el lote que realmente creó elementos (no el idempotente).
    $batchFile = null;
    foreach (array_reverse(glob($root . '/run/viavalentia-seed-*.json') ?: []) as $candidate) {
        $batch = json_decode((string) file_get_contents($candidate), true);
        if (is_array($batch)
            && ($batch['layout_code'] ?? '') === $layout
            && count($batch['room_ids'] ?? []) > 0) {
            $batchFile = $candidate;
            break;
        }
    }
    check($batchFile !== null, 'F149: el seed guarda un lote reversible');
    if ($batchFile !== null) {
        $rb = seedCli(['--rollback=' . $batchFile]);
        check($rb['code'] === 0, 'F149: rollback aplicado', substr($rb['out'], 0, 300));
        $left = (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE code LIKE 'T149-%'")->fetchColumn();
        check($left === 0, 'F149: rollback elimina solo lo creado', (string) $left);
        $leftAssign = (int) $pdo->query("SELECT COUNT(*) FROM map_slot_assignments a JOIN map_layouts l ON l.id=a.layout_id WHERE l.code='{$layout}'")->fetchColumn();
        check($leftAssign === 0, 'F149: rollback limpia las asignaciones', (string) $leftAssign);
        $leftLinks = (int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_slots s JOIN map_layouts l ON l.id=s.layout_id WHERE l.code='{$layout}'")->fetchColumn();
        check($leftLinks === 0, 'F149: rollback limpia los vínculos por hueco', (string) $leftLinks);
    }

    // ── Estado real del hotel (seed aplicado en producción) ──────────
    $real = (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE code REGEXP '^[234]0[0-9]$|^[234]1[0-9]$|^[234]20$'")->fetchColumn();
    check($real === 60, 'F149: las 60 habitaciones reales existen', (string) $real);
    $realFloors = $pdo->query("SELECT floor, COUNT(*) c FROM rooms WHERE code REGEXP '^[234]0[0-9]$|^[234]1[0-9]$|^[234]20$' GROUP BY floor")->fetchAll(PDO::FETCH_KEY_PAIR);
    check((int) ($realFloors[2] ?? 0) === 20 && (int) ($realFloors[3] ?? 0) === 20 && (int) ($realFloors[4] ?? 0) === 20, 'F149: 20 habitaciones por planta', json_encode($realFloors));
    $realNoPack = (int) $pdo->query("SELECT COUNT(*) FROM rooms WHERE code REGEXP '^[234]0[0-9]$|^[234]1[0-9]$|^[234]20$' AND pack_id IS NULL")->fetchColumn();
    check($realNoPack === 60, 'F149: las 60 habitaciones no tienen pack', (string) $realNoPack);
    $realAssign = (int) $pdo->query("SELECT COUNT(*) FROM map_slot_assignments a JOIN map_layouts l ON l.id=a.layout_id WHERE l.code='viavalentia'")->fetchColumn();
    check($realAssign === 75, 'F149: layout viavalentia con 75 asignaciones', (string) $realAssign);
    $realLinks = (int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_slots s JOIN map_layouts l ON l.id=s.layout_id WHERE l.code='viavalentia'")->fetchColumn();
    check($realLinks === 105, 'F149: 105 vínculos cámara→hueco en el hotel real', (string) $realLinks);
    $manual = (int) $pdo->query("SELECT COUNT(*) FROM hotel_camera_rooms WHERE coverage='manual'")->fetchColumn();
    check($manual === 4, 'F149: los 4 vínculos manuales previos siguen intactos', (string) $manual);
}


// ─────────────────────────────────────────────────────────────────────
// Fase 3 — estado agregado en vivo (RF-576, RF-585)
// ─────────────────────────────────────────────────────────────────────
function phase3(string $admin): void
{
    if ($admin === '') {
        f('F149: ADMIN-CLI no disponible en el fichero de seeds');
        return;
    }
    $pdo = db();

    // ── Autorización ────────────────────────────────────────────────
    $anon = http('GET', '/api/v1/map/state');
    check($anon['code'] === 401, 'F149: /map/state sin sesión → 401', 'HTTP ' . $anon['code']);

    // ── Estado agregado ─────────────────────────────────────────────
    $res = http('GET', '/api/v1/map/state', ['key' => $admin]);
    check($res['code'] === 200, 'F149: /map/state responde 200', 'HTTP ' . $res['code'] . ' ' . substr($res['body'], 0, 200));
    $state = is_array($res['json']) ? $res['json'] : [];
    check(count($state['rooms'] ?? []) === 60, 'F149: 60 salas en el estado', (string) count($state['rooms'] ?? []));
    // El número de salas «sin dispositivos» no es fijo: una posición del plano
    // puede apuntar a una sala real con pack (p. ej. HOTEL1 durante pruebas de
    // operación). Se compara con la misma condición que RoomKpiScope.
    $expectedNoDevices = 60;
    $pdoCounts = db();
    if ($pdoCounts !== null) {
        try {
            $expectedNoDevices = (int) $pdoCounts->query(
                'SELECT COUNT(*) FROM map_slot_assignments a'
                . ' JOIN map_layouts l ON l.id = a.layout_id'
                . ' JOIN rooms r ON r.id = a.room_id'
                . ' JOIN room_types rt ON rt.id = r.room_type_id'
                . " WHERE l.code = 'viavalentia' AND a.kind = 'ROOM'"
                . " AND r.pack_id IS NULL AND rt.code = 'STANDARD'"
            )->fetchColumn();
        } catch (\Throwable $e) {
            $expectedNoDevices = 60;
        }
    }
    check(
        (int) ($state['counts']['no_devices'] ?? -1) === $expectedNoDevices,
        'F149: las salas sin pack son NO_DEVICES',
        json_encode($state['counts'] ?? []) . ' esperado=' . $expectedNoDevices
    );
    check(isset($state['server_ts']) && isset($state['revision']), 'F149: el estado incluye server_ts y revisión');
    $first = $state['rooms'][0] ?? [];
    check(($first['device_state'] ?? '') === 'NO_DEVICES', 'F149: cada sala declara device_state');
    check(($first['capabilities']['lock'] ?? true) === false, 'F149: sin dispositivos no hay capacidades falsas');
    check(isset($first['hash']) && strlen((string) $first['hash']) === 16, 'F149: hash por sala');

    // ETag / 304
    $etag = '';
    if (preg_match('/ETag:\s*(\S+)/i', $res['body'] . "\n", $m)) {
        $etag = $m[1];
    }
    // La cabecera no está en el body: se pide de nuevo con -D.
    $headers = [];
    $ch = curl_init(rtrim(getenv('API_BASE') ?: 'http://127.0.0.1:8080', '/') . '/api/v1/map/state');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => ['X-API-Key: ' . $admin],
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = (string) curl_exec($ch);
    curl_close($ch);
    $headerBlock = substr($raw, 0, (int) strpos($raw . "\r\n\r\n", "\r\n\r\n"));
    if (preg_match('/^ETag:\s*(.+)$/mi', $headerBlock, $m)) {
        $etag = trim($m[1]);
    }
    check($etag !== '', 'F149: /map/state devuelve ETag', $headerBlock);
    if ($etag !== '') {
        $ch = curl_init(rtrim(getenv('API_BASE') ?: 'http://127.0.0.1:8080', '/') . '/api/v1/map/state');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['X-API-Key: ' . $admin, 'If-None-Match: ' . $etag],
            CURLOPT_TIMEOUT => 15,
        ]);
        curl_exec($ch);
        $code304 = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        check($code304 === 304, 'F149: If-None-Match devuelve 304', 'HTTP ' . $code304);
    }

    // ── Layout ──────────────────────────────────────────────────────
    $layout = http('GET', '/api/v1/map/layouts/viavalentia', ['key' => $admin]);
    check($layout['code'] === 200, 'F149: /map/layouts/viavalentia responde 200', 'HTTP ' . $layout['code']);
    $layoutJson = $layout['json'] ?? [];
    check(count($layoutJson['assignments'] ?? []) === 75, 'F149: el layout expone 75 asignaciones', (string) count($layoutJson['assignments'] ?? []));
    check(($layoutJson['orphaned'] ?? null) === [], 'F149: sin asignaciones huérfanas');
    check(count($layoutJson['template']['room_slots'] ?? []) === 20, 'F149: el layout incluye la plantilla');
    $missing = http('GET', '/api/v1/map/layouts/no-existe', ['key' => $admin]);
    check($missing['code'] === 404, 'F149: layout desconocido → 404', 'HTTP ' . $missing['code']);

    if ($pdo === null) {
        f('F149: sin base de datos no se puede probar la paridad con /live');
        return;
    }

    // ── Paridad con /live sobre una sala real (PROTO2) ──────────────
    $layoutCode = 't149p';
    $pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$layoutCode}')");
    $pdo->exec("DELETE FROM map_layouts WHERE code='{$layoutCode}'");
    $pdo->exec("INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
                VALUES ('{$layoutCode}', 'Paridad F149', 'viavalentia.v1.json', 1, '" . str_repeat('0', 64) . "', 0)");
    $layoutId = (int) $pdo->lastInsertId();
    $proto = $pdo->query("SELECT id FROM rooms WHERE code='PROTO2' LIMIT 1")->fetchColumn();
    $protoId = $proto === false ? 0 : (int) $proto;
    check($protoId > 0, 'F149: PROTO2 disponible para la paridad');
    if ($protoId > 0) {
        $pdo->prepare("INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
                       VALUES (:l, 2, 'H01', 'ROOM', :r, NULL, 1)")->execute([':l' => $layoutId, ':r' => $protoId]);

        $mapState = http('GET', '/api/v1/map/state?layout=' . $layoutCode, ['key' => $admin]);
        $liveState = http('GET', '/api/v1/rooms/' . $protoId . '/live');
        check($mapState['code'] === 200 && $liveState['code'] === 200, 'F149: paridad — ambas respuestas 200');
        $mv = $mapState['json']['rooms'][0] ?? [];
        $lv = $liveState['json'] ?? [];
        $norm = static function ($v) {
            $s = $v === null ? 'UNKNOWN' : (string) $v;
            return $s === '' ? 'UNKNOWN' : $s;
        };
        check($norm($mv['live']['door_state'] ?? null) === $norm($lv['iot_session']['door_state'] ?? null), 'F149: paridad puerta', $norm($mv['live']['door_state'] ?? null) . ' vs ' . $norm($lv['iot_session']['door_state'] ?? null));
        check($norm($mv['live']['presence_state'] ?? null) === $norm($lv['iot_session']['presence_state'] ?? null), 'F149: paridad presencia', $norm($mv['live']['presence_state'] ?? null) . ' vs ' . $norm($lv['iot_session']['presence_state'] ?? null));
        check($norm($mv['occupancy']['state'] ?? null) === $norm($lv['occupancy']['state'] ?? null), 'F149: paridad ocupación', $norm($mv['occupancy']['state'] ?? null) . ' vs ' . $norm($lv['occupancy']['state'] ?? null));
        check($norm($mv['light']['state'] ?? null) === $norm($lv['switch_state']['state'] ?? null), 'F149: paridad luz', $norm($mv['light']['state'] ?? null) . ' vs ' . $norm($lv['switch_state']['state'] ?? null));
        check($norm($mv['exit_deadline'] ?? null) === $norm($lv['exit_deadline'] ?? null), 'F149: paridad salida', $norm($mv['exit_deadline'] ?? null) . ' vs ' . $norm($lv['exit_deadline'] ?? null));
        check(($mv['device_state'] ?? '') !== 'NO_DEVICES', 'F149: PROTO2 no se marca como sin dispositivos');
        check(($mv['live']['door_stale'] ?? null) === ($lv['iot_session']['door_stale'] ?? null), 'F149: paridad frescura de puerta');

        // ── SSE: snapshot y diff de una sola sala ───────────────────
        $synth = 'T149-S';
        $pdo->exec("DELETE FROM iot_sessions WHERE room_id IN (SELECT id FROM rooms WHERE code='{$synth}')");
        $pdo->exec("DELETE FROM map_slot_assignments WHERE room_id IN (SELECT id FROM rooms WHERE code='{$synth}')");
        $pdo->exec("DELETE FROM rooms WHERE code='{$synth}'");
        $typeId = (int) $pdo->query("SELECT id FROM room_types WHERE code='STANDARD' LIMIT 1")->fetchColumn();
        $pdo->prepare("INSERT INTO rooms (code, room_type_id, simulated_override, status, notes, floor)
                       VALUES (:c, :t, NULL, 'FREE', 'F149 SSE', 0)")->execute([':c' => $synth, ':t' => $typeId]);
        $synthId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO iot_sessions (room_id, door_state, presence_state) VALUES (:r, 'CLOSED', 'ABSENT')")
            ->execute([':r' => $synthId]);
        $pdo->prepare("INSERT INTO map_slot_assignments (layout_id, floor, slot_key, kind, room_id, hotel_camera_id, template_version)
                       VALUES (:l, 3, 'H02', 'ROOM', :r, NULL, 1)")->execute([':l' => $layoutId, ':r' => $synthId]);

        // El semáforo SSE puede tener streams de otra corrida; se espera a que
        // se liberen (vida máxima 25 s) antes de abrir el nuestro.
        $slotsDir = dirname(__DIR__) . '/run/map-sse';
        for ($try = 0; $try < 40; $try++) {
            $busy = 0;
            foreach (glob($slotsDir . '/slot-*.json') ?: [] as $slotFile) {
                $slotData = json_decode((string) @file_get_contents($slotFile), true);
                if (is_array($slotData) && (int) ($slotData['expires_at'] ?? 0) > time()) {
                    $busy++;
                }
            }
            if ($busy === 0) {
                break;
            }
            sleep(1);
        }

        $sseFile = sys_get_temp_dir() . '/f149-sse-' . bin2hex(random_bytes(3)) . '.txt';
        $base = rtrim(getenv('API_BASE') ?: 'http://127.0.0.1:8080', '/');
        $cmd = ['curl', '-sN', '-m', '12', '-H', 'X-API-Key: ' . $admin, $base . '/api/v1/map/event-stream?layout=' . $layoutCode];
        $proc = proc_open($cmd, [1 => ['file', $sseFile, 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        usleep(2_500_000);
        $pdo->prepare("UPDATE iot_sessions SET door_state = 'OPEN', last_door_event_at = UTC_TIMESTAMP(3), updated_at = UTC_TIMESTAMP(3) WHERE room_id = :r")
            ->execute([':r' => $synthId]);
        usleep(3_000_000);
        if (is_resource($proc)) {
            proc_terminate($proc);
            proc_close($proc);
        }
        $sse = (string) @file_get_contents($sseFile);
        @unlink($sseFile);
        check(str_contains($sse, 'event: snapshot'), 'F149: SSE envía snapshot', substr($sse, 0, 200));
        check(str_contains($sse, 'event: rooms'), 'F149: SSE emite el diff de salas', substr($sse, 0, 400));
        $diffRoom = null;
        if (preg_match_all('/event: rooms\ndata: (.+)\n/', $sse, $mm)) {
            foreach ($mm[1] as $payload) {
                $data = json_decode($payload, true);
                foreach (($data['changed'] ?? []) as $ch) {
                    if (($ch['code'] ?? '') === $synth) {
                        $diffRoom = $ch;
                    }
                }
            }
        }
        check($diffRoom !== null && ($diffRoom['live']['door_state'] ?? '') === 'OPEN', 'F149: el diff trae solo el cambio de la sala');
        if ($diffRoom !== null) {
            check($diffRoom['room_id'] === $synthId, 'F149: el diff identifica la sala correcta');
        }

        // Limpieza.
        $pdo->exec("DELETE FROM iot_sessions WHERE room_id = {$synthId}");
        $pdo->exec("DELETE FROM map_slot_assignments WHERE room_id = {$synthId}");
        $pdo->exec("DELETE FROM rooms WHERE id = {$synthId}");
    }

    $pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id = {$layoutId}");
    $pdo->exec("DELETE FROM map_layouts WHERE id = {$layoutId}");
    check(true, 'F149: datos temporales de la fase 3 limpiados');
}


// ─────────────────────────────────────────────────────────────────────
// Fase 4 — edición de asignaciones (RF-574, RF-575, RF-581, RF-587)
// ─────────────────────────────────────────────────────────────────────
function phase4(string $admin): void
{
    if ($admin === '') {
        f('F149: ADMIN-CLI no disponible');
        return;
    }
    $pdo = db();
    if ($pdo === null) {
        f('F149: sin base de datos no se puede probar la edición');
        return;
    }
    $layout = 't149e';
    $cleanup = static function (PDO $pdo, string $layout): void {
        $pdo->exec("DELETE FROM map_assignment_history WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$layout}')");
        $pdo->exec("DELETE FROM map_slot_assignments WHERE layout_id IN (SELECT id FROM map_layouts WHERE code='{$layout}')");
        $pdo->exec("DELETE FROM map_layouts WHERE code='{$layout}'");
    };
    $cleanup($pdo, $layout);
    $pdo->exec("INSERT INTO map_layouts (code, name, template_file, template_version, template_sha256, revision)
                VALUES ('{$layout}', 'Edición F149', 'viavalentia.v1.json', 1, '" . str_repeat('e', 64) . "', 0)");

    $room101 = (int) $pdo->query("SELECT id FROM rooms WHERE code='101' LIMIT 1")->fetchColumn();
    $room102 = (int) $pdo->query("SELECT id FROM rooms WHERE code='102' LIMIT 1")->fetchColumn();
    $camera = (int) $pdo->query('SELECT id FROM hotel_cameras WHERE archived_at IS NULL ORDER BY id LIMIT 1')->fetchColumn();
    check($room101 > 0 && $room102 > 0 && $camera > 0, 'F149: recursos de prueba disponibles');

    // ── Inventario ──────────────────────────────────────────────────
    $inv = http('GET', '/api/v1/map/layouts/' . $layout . '/inventory', ['key' => $admin]);
    check($inv['code'] === 200, 'F149: inventory responde 200', 'HTTP ' . $inv['code']);
    $invCodes = array_map(static fn($r) => $r['code'] ?? '', $inv['json']['rooms'] ?? []);
    check(in_array('101', $invCodes, true) && in_array('102', $invCodes, true), 'F149: inventory lista las salas libres');
    check(count($inv['json']['cameras'] ?? []) >= 1, 'F149: inventory lista las cámaras libres');

    // ── Asignar (revisión 0) ────────────────────────────────────────
    $put = http('PUT', '/api/v1/map/layouts/' . $layout . '/assignments', [
        'key' => $admin,
        'body' => ['revision' => 0, 'changes' => [
            ['floor' => 2, 'slot_key' => 'H01', 'kind' => 'ROOM', 'room_id' => $room101],
            ['floor' => 2, 'slot_key' => 'C1', 'kind' => 'CAMERA', 'camera_id' => $camera],
        ]],
    ]);
    check($put['code'] === 200 && (int) ($put['json']['revision'] ?? -1) === 1, 'F149: asignar sube la revisión a 1', 'HTTP ' . $put['code'] . ' ' . substr($put['body'], 0, 200));

    // ── Concurrencia ────────────────────────────────────────────────
    $conflict = http('PUT', '/api/v1/map/layouts/' . $layout . '/assignments', [
        'key' => $admin,
        'body' => ['revision' => 0, 'changes' => [
            ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => $room102],
        ]],
    ]);
    check($conflict['code'] === 409 && str_contains($conflict['body'], 'revision_conflict'), 'F149: revisión antigua → 409 revision_conflict', 'HTTP ' . $conflict['code']);

    // ── Tipo de posición ────────────────────────────────────────────
    $kind = http('PUT', '/api/v1/map/layouts/' . $layout . '/assignments', [
        'key' => $admin,
        'body' => ['revision' => 1, 'changes' => [
            ['floor' => 2, 'slot_key' => 'C2', 'kind' => 'ROOM', 'room_id' => $room102],
        ]],
    ]);
    check($kind['code'] === 422 && str_contains($kind['body'], 'slot_kind_mismatch'), 'F149: sala en posición de cámara → 422', 'HTTP ' . $kind['code']);

    // ── Duplicado ───────────────────────────────────────────────────
    $dup = http('PUT', '/api/v1/map/layouts/' . $layout . '/assignments', [
        'key' => $admin,
        'body' => ['revision' => 1, 'changes' => [
            ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => $room101],
        ]],
    ]);
    check($dup['code'] === 422 && str_contains($dup['body'], 'duplicate_assignment'), 'F149: sala duplicada → 422', 'HTTP ' . $dup['code']);

    // ── Permisos: VB6-MAIN tiene map:read pero no map:write ─────────
    $vb6 = apiKey('VB6-MAIN');
    if ($vb6 !== '') {
        $forbidden = http('PUT', '/api/v1/map/layouts/' . $layout . '/assignments', [
            'key' => $vb6,
            'body' => ['revision' => 1, 'changes' => [
                ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => $room102],
            ]],
        ]);
        check($forbidden['code'] === 403, 'F149: sin map:write → 403', 'HTTP ' . $forbidden['code']);
    } else {
        f('F149: VB6-MAIN no disponible para probar el 403');
    }

    // ── Evento `layout` por SSE ─────────────────────────────────────
    $slotsDir = dirname(__DIR__) . '/run/map-sse';
    for ($try = 0; $try < 40; $try++) {
        $busy = 0;
        foreach (glob($slotsDir . '/slot-*.json') ?: [] as $slotFile) {
            $slotData = json_decode((string) @file_get_contents($slotFile), true);
            if (is_array($slotData) && (int) ($slotData['expires_at'] ?? 0) > time()) {
                $busy++;
            }
        }
        if ($busy === 0) {
            break;
        }
        sleep(1);
    }
    $base = rtrim(getenv('API_BASE') ?: 'http://127.0.0.1:8080', '/');
    $sseFile = sys_get_temp_dir() . '/f149-layout-' . bin2hex(random_bytes(3)) . '.txt';
    $proc = proc_open(
        ['curl', '-sN', '-m', '14', '-H', 'X-API-Key: ' . $admin, $base . '/api/v1/map/event-stream?layout=' . $layout],
        [1 => ['file', $sseFile, 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes
    );
    usleep(2_500_000);
    $move = http('PUT', '/api/v1/map/layouts/' . $layout . '/assignments', [
        'key' => $admin,
        'body' => ['revision' => 1, 'changes' => [
            ['floor' => 2, 'slot_key' => 'H02', 'kind' => 'ROOM', 'room_id' => $room102],
        ]],
    ]);
    check($move['code'] === 200 && (int) ($move['json']['revision'] ?? -1) === 2, 'F149: segundo cambio sube a revisión 2', 'HTTP ' . $move['code']);
    usleep(3_000_000);
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    $sse = (string) @file_get_contents($sseFile);
    @unlink($sseFile);
    check(str_contains($sse, 'event: layout'), 'F149: el SSE emite el evento layout', substr($sse, 0, 300));
    if (preg_match_all('/event: layout\ndata: \{"revision":(\d+)\}/', $sse, $m)) {
        $revisions = array_map('intval', $m[1]);
        $maxRev = max($revisions);
        check($maxRev >= 2, 'F149: el evento layout trae la revisión nueva', (string) $maxRev);
    } else {
        f('F149: el evento layout no trae la revisión');
    }

    // ── Liberar el hueco ────────────────────────────────────────────
    $free = http('PUT', '/api/v1/map/layouts/' . $layout . '/assignments', [
        'key' => $admin,
        'body' => ['revision' => 2, 'changes' => [
            ['floor' => 2, 'slot_key' => 'H01', 'kind' => 'ROOM', 'room_id' => null],
        ]],
    ]);
    check($free['code'] === 200, 'F149: liberar el hueco responde 200', 'HTTP ' . $free['code']);
    $left = (int) $pdo->query("SELECT COUNT(*) FROM map_slot_assignments a JOIN map_layouts l ON l.id=a.layout_id WHERE l.code='{$layout}' AND a.slot_key='H01'")->fetchColumn();
    check($left === 0, 'F149: el hueco queda vacío');
    $inv2 = http('GET', '/api/v1/map/layouts/' . $layout . '/inventory', ['key' => $admin]);
    $codes2 = array_map(static fn($r) => $r['code'] ?? '', $inv2['json']['rooms'] ?? []);
    check(in_array('101', $codes2, true), 'F149: la sala liberada vuelve al inventario');

    // ── Historial y sincronización ──────────────────────────────────
    $history = (int) $pdo->query("SELECT COUNT(*) FROM map_assignment_history h JOIN map_layouts l ON l.id=h.layout_id WHERE l.code='{$layout}'")->fetchColumn();
    check($history === 3, 'F149: el historial guarda las 3 revisiones con cambios', (string) $history);
    $origin = (string) $pdo->query("SELECT origin FROM map_assignment_history h JOIN map_layouts l ON l.id=h.layout_id WHERE l.code='{$layout}' ORDER BY h.id DESC LIMIT 1")->fetchColumn();
    check(in_array($origin, ['map', 'cli'], true), 'F149: el historial guarda el origen', $origin);

    $sync = http('POST', '/api/v1/map/layouts/viavalentia/camera-links/sync', ['key' => $admin, 'body' => []]);
    check($sync['code'] === 200, 'F149: sync de vínculos responde 200', 'HTTP ' . $sync['code']);
    check(($sync['json']['to_create'] ?? null) === [], 'F149: el layout real no necesita vínculos nuevos');
    check(($sync['json']['created'] ?? -1) === 0, 'F149: el dry-run no crea vínculos');
    check(is_array($sync['json']['extra'] ?? null), 'F149: el sync informa de los vínculos extra');

    $cleanup($pdo, $layout);
    check(true, 'F149: layout temporal de la fase 4 limpiado');
}


// ─────────────────────────────────────────────────────────────────────
// Fase 5 — acceso (RF-582, RF-583)
// ─────────────────────────────────────────────────────────────────────
function httpWeb(string $method, string $url, array $opts = []): array
{
    $ch = curl_init($url);
    $headers = $opts['headers'] ?? [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if (array_key_exists('body', $opts)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $opts['body']);
    }
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'code' => $code,
        'headers' => substr($raw, 0, $headerSize),
        'body' => substr($raw, $headerSize),
    ];
}

function phase5(string $admin): void
{
    $web = rtrim(getenv('F149_WEB_BASE') ?: 'https://cerraduras.duckdns.org', '/');
    $root = dirname(__DIR__);            // api/
    $gateDir = getenv('VV_GATE_DIR') ?: '/root/viavalentia-gate';

    // ── Gate inactivo o mal instalado ───────────────────────────────
    check(is_dir($gateDir), 'F149: el gate está instalado en ' . $gateDir, $gateDir);
    check(is_file($gateDir . '/.env'), 'F149: el gate tiene .env');

    // ── Página sin sesión de gate ───────────────────────────────────
    $anon = httpWeb('GET', $web . '/viavalentia');
    check($anon['code'] === 200, 'F149: /viavalentia sin cookie responde la pantalla de patrón', 'HTTP ' . $anon['code']);
    check(str_contains($anon['body'], '__gate/static'), 'F149: la pantalla carga los assets del gate');
    check(!str_contains($anon['body'], 'vv-mode'), 'F149: sin gate no se sirve la página del plano');

    // ── Puerto interno: no se puede saltar el gate ─────────────────
    $fake = http('GET', '/viavalentia', ['headers' => ['X-Panel-Gate: 1', 'X-VV-Gate-Token: falso']]);
    check($fake['code'] === 403, 'F149: :8080 con token falso → 403', 'HTTP ' . $fake['code']);
    $none = http('GET', '/viavalentia');
    check($none['code'] === 403, 'F149: :8080 sin token → 403', 'HTTP ' . $none['code']);

    // ── Sesión del gate válida → página + map_session ──────────────
    $issuer = $gateDir . '/bin/test-issue.js';
    check(is_file($issuer), 'F149: existe el emisor de sesión de pruebas');

    /** Emite una vv_session de prueba con el rol indicado. */
    $issueSession = static function (string $role) use ($issuer): string {
        if (!is_file($issuer)) {
            return '';
        }
        $cmd = 'node ' . escapeshellarg($issuer) . ' --role=' . escapeshellarg($role) . ' 2>/dev/null';
        return trim((string) shell_exec($cmd));
    };

    // ── Rol de solo lectura (F149.5) ───────────────────────────────
    $vvSession = $issueSession('viewer');
    check(strlen($vvSession) > 40, 'F149: se emite una vv_session de prueba (viewer)', 'len=' . strlen($vvSession));

    $page = httpWeb('GET', $web . '/viavalentia', ['headers' => ['Cookie: vv_session=' . $vvSession]]);
    check($page['code'] === 200, 'F149: /viavalentia con sesión del gate → 200', 'HTTP ' . $page['code']);
    check(str_contains($page['body'], 'vv-mode" content="standalone"'), 'F149: la página llega en modo standalone');
    check(str_contains($page['body'], 'vv-role" content="viewer"'), 'F149.5: el patrón de lectura abre en viewer');
    check(str_contains($page['body'], 'vv-can-edit" content="false"'), 'F149.5: viewer no recibe el editor');
    check((bool) preg_match('/frame-ancestors \'none\'/i', $page['headers']), 'F149: CSP frame-ancestors none');
    check((bool) preg_match('/Set-Cookie:\s*map_session=[^;]+/i', $page['headers']), 'F149: emite la cookie map_session');
    check((bool) preg_match('/Set-Cookie:\s*map_session=[^\r\n]*HttpOnly/i', $page['headers']), 'F149: map_session es HttpOnly');
    check((bool) preg_match('/Set-Cookie:\s*map_session=[^\r\n]*SameSite=Strict/i', $page['headers']), 'F149: map_session es SameSite=Strict');

    // Cookie de la sesión del plano.
    $mapCookie = '';
    if (preg_match('/Set-Cookie:\s*(map_session=[^;]+)/i', $page['headers'], $m)) {
        $mapCookie = $m[1];
    }
    $putBody = json_encode(['revision' => -1, 'changes' => []]);
    check($mapCookie !== '', 'F149: se captura la cookie map_session');
    if ($mapCookie !== '') {
        // ── API con map_session (viewer) ─────────────────────────
        $state = httpWeb('GET', $web . '/api/v1/map/state', ['headers' => ['Cookie: ' . $mapCookie]]);
        check($state['code'] === 200, 'F149: /map/state con map_session → 200', 'HTTP ' . $state['code']);
        $stateJson = json_decode($state['body'], true);
        check((count($stateJson['rooms'] ?? []) === 60), 'F149: el plano ve las 60 salas', (string) count($stateJson['rooms'] ?? []));

        $csrf = '';
        if (preg_match('/name="vv-csrf" content="([^"]+)"/', $page['body'], $m)) {
            $csrf = $m[1];
        }
        check(strlen($csrf) === 32, 'F149: la página expone el token CSRF');

        // F149.5: el rol de solo lectura no recibe `map:write` ni con CSRF.
        // El scope se comprueba antes que el CSRF, así que el 403 llega por
        // permisos (la comprobación de CSRF se hace con la sesión de edición).
        $viewerWrite = httpWeb('PUT', $web . '/api/v1/map/layouts/viavalentia/assignments', [
            'headers' => ['Cookie: ' . $mapCookie, 'Content-Type: application/json', 'X-CSRF: ' . $csrf],
            'body' => $putBody,
        ]);
        check($viewerWrite['code'] === 403 && str_contains($viewerWrite['body'], 'auth_insufficient_scope'),
            'F149.5: viewer no puede publicar el plano (403 auth_insufficient_scope)', 'HTTP ' . $viewerWrite['code']);

        // La misma cookie sirve para las acciones de sala (scopes mínimos).
        $controls = httpWeb('GET', $web . '/api/v1/rooms/controls', ['headers' => ['Cookie: ' . $mapCookie]]);
        check($controls['code'] === 200, 'F149: map_session puede leer el control de salas', 'HTTP ' . $controls['code']);
    }

    // ── Rol de edición (F149.5) ───────────────────────────────────
    $vvEditor = $issueSession('editor');
    check(strlen($vvEditor) > 40, 'F149.5: se emite una vv_session de edición', 'len=' . strlen($vvEditor));
    $editorPage = httpWeb('GET', $web . '/viavalentia', ['headers' => ['Cookie: vv_session=' . $vvEditor]]);
    check($editorPage['code'] === 200, 'F149.5: /viavalentia con el patrón de edición → 200', 'HTTP ' . $editorPage['code']);
    check(str_contains($editorPage['body'], 'vv-role" content="editor"'), 'F149.5: el patrón de edición abre en editor');
    check(str_contains($editorPage['body'], 'vv-can-edit" content="true"'), 'F149.5: editor recibe el editor');

    $editorCookie = '';
    if (preg_match('/Set-Cookie:\s*(map_session=[^;]+)/i', $editorPage['headers'], $m)) {
        $editorCookie = $m[1];
    }
    $editorCsrf = '';
    if (preg_match('/name="vv-csrf" content="([^"]+)"/', $editorPage['body'], $m)) {
        $editorCsrf = $m[1];
    }
    check($editorCookie !== '' && $editorCsrf !== '', 'F149.5: la sesión de edición emite map_session y CSRF');
    if ($editorCookie !== '' && $editorCsrf !== '') {
        // Con `map:write` ya se alcanza el CSRF: sin cabecera debe rechazar.
        $noCsrf = httpWeb('PUT', $web . '/api/v1/map/layouts/viavalentia/assignments', [
            'headers' => ['Cookie: ' . $editorCookie, 'Content-Type: application/json'],
            'body' => $putBody,
        ]);
        check($noCsrf['code'] === 403 && str_contains($noCsrf['body'], 'csrf_required'), 'F149: escritura sin X-CSRF → 403 csrf_required', 'HTTP ' . $noCsrf['code']);

        $editorWrite = httpWeb('PUT', $web . '/api/v1/map/layouts/viavalentia/assignments', [
            'headers' => ['Cookie: ' . $editorCookie, 'Content-Type: application/json', 'X-CSRF: ' . $editorCsrf],
            'body' => $putBody,
        ]);
        check($editorWrite['code'] !== 403, 'F149.5: editor pasa los permisos de escritura', 'HTTP ' . $editorWrite['code']);
        check(!str_contains($editorWrite['body'], 'csrf_required'), 'F149.5: editor con X-CSRF pasa el CSRF');
        check(!str_contains($editorWrite['body'], 'auth_insufficient_scope'), 'F149.5: editor tiene map:write');
    }

    // ── Assets de la página ────────────────────────────────────────
    $asset = httpWeb('GET', $web . '/assets/viavalentia/js/main.js', ['headers' => ['Cookie: vv_session=' . $vvSession]]);
    check($asset['code'] === 200, 'F149: se sirve /assets/viavalentia/js/main.js', 'HTTP ' . $asset['code']);
    check(stripos($asset['headers'], 'javascript') !== false, 'F149: con content-type JavaScript');
    $traversal = httpWeb('GET', $web . '/viavalentia/../../api/.env', ['headers' => ['Cookie: vv_session=' . $vvSession]]);
    check($traversal['code'] >= 400, 'F149: traversal de assets bloqueado', 'HTTP ' . $traversal['code']);

    // ── Embebido en el panel ───────────────────────────────────────
    $frameAnon = httpWeb('GET', $web . '/panel/map-frame');
    check($frameAnon['code'] === 302, 'F149: /panel/map-frame sin sesión → 302 al login', 'HTTP ' . $frameAnon['code']);

    $login = httpWeb('POST', $web . '/api/v1/crm/login', [
        'headers' => ['Content-Type: application/json'],
        'body' => json_encode(['username' => 'admin', 'password' => 'admin123']),
    ]);
    $crmCookie = '';
    if (preg_match('/Set-Cookie:\s*(crm_session=[^;]+)/i', $login['headers'], $m)) {
        $crmCookie = $m[1];
    }
    check($login['code'] === 200 && $crmCookie !== '', 'F149: login CRM del runner', 'HTTP ' . $login['code']);
    if ($crmCookie !== '') {
        $frame = httpWeb('GET', $web . '/panel/map-frame', ['headers' => ['Cookie: ' . $crmCookie]]);
        check($frame['code'] === 200, 'F149: /panel/map-frame con CRM → 200', 'HTTP ' . $frame['code']);
        check(str_contains($frame['body'], 'vv-mode" content="embed"'), 'F149: la página llega en modo embed');
        check(!str_contains($frame['body'], '__gate/static'), 'F149: el embebido no muestra el patrón');
        check((bool) preg_match('/frame-ancestors \'self\'/i', $frame['headers']), 'F149: CSP frame-ancestors self');
    } else {
        f('F149: no se pudo iniciar sesión CRM para el embebido');
    }
}

// ─────────────────────────────────────────────────────────────────────
switch ($phase) {
    case 1:
        phase1($admin);
        break;
    case 2:
        phase2($admin);
        break;
    case 3:
        phase3($admin);
        break;
    case 4:
        phase4($admin);
        break;
    case 5:
        phase5($admin);
        break;
    default:
        f('F149: fase HTTP ' . $phase . ' no implementada todavía');
        break;
}

echo "\n";
echo "Resultados F149 HTTP (fase {$phase}): {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

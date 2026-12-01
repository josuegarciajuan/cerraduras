<?php
declare(strict_types=1);

/**
 * F192 — subida de clips (RF-772, RF-773, RF-777, RF-778).
 *
 * Regla de oro: el MP4 local solo se borra cuando el almacén confirma
 * sha256 y tamaño. Este test verifica los caminos que pueden romperla.
 *
 *   php tests/Unit/HotelClipUploaderTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelCameras\HotelClipStore;
use App\Domain\HotelCameras\HotelClipUploader;

$passed = 0;
$failed = 0;
function check(bool $ok, string $msg, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  ✅ {$msg}\n";
    } else {
        $failed++;
        echo "  ❌ {$msg}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

// ------------------------------------------------------------------ dobles
class FakeStmt extends PDOStatement
{
    public function __construct(
        public array $rows = [],
        public int $affected = 1,
        public ?FakePdo $owner = null,
        public string $sql = ''
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->owner?->recordExecution($this->sql, $params ?? []);
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }

    public function rowCount(): int
    {
        return $this->affected;
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        return true;
    }

    public function bindParam(string|int $param, mixed &$var, int $type = PDO::PARAM_STR, int $length = 0, mixed $driverOptions = null): bool
    {
        return true;
    }
}

final class FakePdo extends PDO
{
    /** @var list<array{sql:string}> */
    public array $executed = [];
    /** @var list<array{sql:string,params:array}> */
    public array $log = [];

    /** @param list<array<string,mixed>> $candidates filas que devolverá la cola */
    public function __construct(private array $candidates = [], private int $claimResult = 1)
    {
    }

    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        $this->executed[] = ['sql' => $sql];
        if (str_contains($sql, 'FROM hotel_camera_clips cl') && str_contains($sql, 'storage_state IN')) {
            return new FakeStmt($this->candidates, 0, $this, $sql);
        }
        if (str_contains($sql, "storage_state = 'UPLOADING'")) {
            return new FakeStmt([], $this->claimResult, $this, $sql);
        }
        return new FakeStmt([], 1, $this, $sql);
    }

    public function query(string $sql, ?int $mode = null, mixed ...$args): PDOStatement|false
    {
        return new FakeStmt([], 0);
    }

    public function recordExecution(string $sql, array $params): void
    {
        $this->log[] = ['sql' => $sql, 'params' => $params];
    }

    /** Último estado persistido en hotel_camera_clips, o null. */
    public function lastStorageState(): ?string
    {
        foreach (array_reverse($this->log) as $entry) {
            if (str_contains($entry['sql'], 'hotel_camera_clips')
                && str_contains($entry['sql'], 'storage_state = :state')) {
                $state = $entry['params'][':state'] ?? null;
                return is_string($state) ? $state : null;
            }
        }
        return null;
    }

    public function lastSql(string $needle): ?array
    {
        foreach (array_reverse($this->executed) as $entry) {
            if (str_contains($entry['sql'], $needle)) {
                return $entry;
            }
        }
        return null;
    }
}

final class FakeStore implements HotelClipStore
{
    public int $puts = 0;
    public int $deletes = 0;

    public function __construct(
        public string $modeValue = 'remote',
        public ?array $putResult = ['sha256' => 'abc', 'bytes' => 10, 'path' => 'cam1/2026-12-01/5.mp4'],
        public ?array $statResult = ['bytes' => 10, 'sha256' => 'abc', 'state' => 'ORIGINAL']
    ) {
    }

    public function mode(): string
    {
        return $this->modeValue;
    }

    public function nodeName(): string
    {
        return 'mail';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function put(string $localPath, array $clip): ?array
    {
        $this->puts++;
        return $this->putResult;
    }

    public function stat(array $clip): ?array
    {
        return $this->statResult;
    }

    public function readRange(array $clip, int $offset, int $length): ?string
    {
        return null;
    }

    public function delete(array $clip): bool
    {
        $this->deletes++;
        return true;
    }

    public function df(): ?array
    {
        return ['free_bytes' => 1, 'total_bytes' => 2];
    }
}

$tmp = sys_get_temp_dir() . '/hcs-up-' . getmypid();
@mkdir($tmp . '/data/hotel-cameras', 0755, true);
$clipFile = $tmp . '/data/hotel-cameras/clip.mp4';
$storageRoot = $tmp . '/data/hotel-cameras';

$clipRow = [
    'id' => 5,
    'camera_id' => 1,
    'camera_code' => 'cam1',
    'requested_at' => '2026-12-01 08:00:00',
    'file_path' => 'data/hotel-cameras/clip.mp4',
    'upload_attempts' => 0,
    'storage_state' => 'LOCAL',
    'status' => 'SAVED',
];

function runWith(array $rows, HotelClipStore $store, string $root, int $claim = 1, int $max = 3, ?string $apiRoot = null): array
{
    $pdo = new FakePdo($rows, $claim);
    $uploader = new HotelClipUploader($pdo, $store, $root, 5, $max, null, $apiRoot ?? dirname($root, 2));
    $stats = $uploader->runOnce(5);
    return [$stats, $pdo];
}

function resetFile(string $path): void
{
    file_put_contents($path, str_repeat('x', 10));
}

echo "F192 · HotelClipUploader\n";

// 1. Subida verificada en modo remote → borra el local.
resetFile($clipFile);
$store = new FakeStore('remote');
[$stats, $pdo] = runWith([$clipRow], $store, $storageRoot);
check($stats['uploaded'] === 1, 'remote: clip subido');
check(!is_file($clipFile), 'remote: el MP4 local se borra tras verificar');
check($pdo->lastSql("storage_state = 'REMOTE'") !== null, 'remote: marca REMOTE');

// 2. Modo shadow → sube pero conserva el local.
resetFile($clipFile);
[$stats] = runWith([$clipRow], new FakeStore('shadow'), $storageRoot);
check($stats['uploaded'] === 1, 'shadow: sube');
check(is_file($clipFile), 'shadow: conserva el MP4 local');

// 3. Almacén rechaza → no borra y suma intento.
resetFile($clipFile);
[$stats, $pdo] = runWith([$clipRow], new FakeStore('remote', null), $storageRoot);
check($stats['failed'] === 1, 'rechazo: cuenta como fallo');
check(is_file($clipFile), 'rechazo: NO borra el local');
check($pdo->lastStorageState() === 'LOCAL', 'rechazo: vuelve a LOCAL para reintentar');

// 4. sha distinto en stat → verify_mismatch, no borra.
resetFile($clipFile);
$badStat = new FakeStore('remote', ['sha256' => 'abc', 'bytes' => 10, 'path' => 'p'], ['bytes' => 10, 'sha256' => 'zzz', 'state' => 'ORIGINAL']);
[$stats] = runWith([$clipRow], $badStat, $storageRoot);
check($stats['failed'] === 1, 'verificación fallida: cuenta fallo');
check(is_file($clipFile), 'verificación fallida: NO borra el local');

// 5. Fichero local ausente → fallo, sin tocar nada.
[$stats] = runWith([['file_path' => 'data/hotel-cameras/nothere.mp4'] + $clipRow], new FakeStore('remote'), $storageRoot);
check($stats['failed'] === 1, 'fichero ausente: fallo');

// 6. Intentos agotados → UPLOAD_FAILED.
resetFile($clipFile);
[$stats, $pdo] = runWith([['upload_attempts' => 2] + $clipRow], new FakeStore('remote', null), $storageRoot, 1, 3);
check($pdo->lastStorageState() === 'UPLOAD_FAILED', 'intentos agotados: UPLOAD_FAILED');

// 7. Otro worker ya lo reclamó → se salta.
resetFile($clipFile);
[$stats] = runWith([$clipRow], new FakeStore('remote'), $storageRoot, 0);
check($stats['skipped'] === 1 && $stats['uploaded'] === 0, 'reclamado por otro: se salta');

// 8. Contrato estático de la cola: solo clips cerrados y filtrados por estado.
$src = (string) file_get_contents(__DIR__ . '/../../src/Domain/HotelCameras/HotelClipUploader.php');
check(str_contains($src, 'stop_after <= DATE_SUB'), 'la cola exige clip cerrado (ventana de gracia)');
check(str_contains($src, 'upload_attempts < :max'), 'la cola respeta el máximo de intentos');
check(str_contains($src, 'FOR UPDATE') === false, 'no se mantiene la transacción abierta durante la subida');

@unlink($clipFile);
@rmdir($storageRoot);
@rmdir($tmp . '/data');

echo "\n{$passed} ok, {$failed} fallos\n";
exit($failed === 0 ? 0 : 1);

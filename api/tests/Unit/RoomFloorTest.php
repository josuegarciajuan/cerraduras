<?php
declare(strict_types=1);

/**
 * F149 / RF-571 — planta de la habitación.
 *
 * Prueba RoomService::create/update y RoomRepository::insert con dobles en
 * memoria (sin base de datos): valor por defecto, límites y persistencia.
 *
 * Run: php tests/Unit/RoomFloorTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Rooms\Room;
use App\Domain\Rooms\RoomRepositoryInterface;
use App\Domain\Rooms\RoomService;
use App\Domain\Rooms\RoomType;
use App\Domain\Rooms\RoomTypeRepositoryInterface;
use App\Support\Errors\UnprocessableException;

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}\n";
}

function check(bool $cond, string $msg): void
{
    $cond ? pass($msg) : fail($msg);
}

/** Repositorio en memoria con el mínimo que usa RoomService. */
final class FakeRoomRepo implements RoomRepositoryInterface
{
    /** @var array<int,Room> */
    public array $rows = [];
    /** @var list<array{code:string,floor:int}> */
    public array $inserts = [];
    private int $nextId = 1;

    public function listFiltered(array $filters, int $limit = 50, int $offset = 0): array
    {
        $out = array_values($this->rows);
        if (isset($filters['floor']) && $filters['floor'] !== '' && $filters['floor'] !== null) {
            $out = array_values(array_filter($out, static fn(Room $r): bool => $r->floor === (int) $filters['floor']));
        }
        return $out;
    }

    public function findById(int $id): ?Room
    {
        return $this->rows[$id] ?? null;
    }

    public function findByCode(string $code): ?Room
    {
        foreach ($this->rows as $r) {
            if ($r->code === $code) {
                return $r;
            }
        }
        return null;
    }

    public function insert(string $code, int $roomTypeId, ?bool $simulatedOverride, ?string $notes = null, int $floor = 0): int
    {
        $id = $this->nextId++;
        $this->rows[$id] = new Room(
            $id,
            $code,
            $roomTypeId,
            null,
            Room::STATUS_FREE,
            $simulatedOverride,
            null,
            $notes,
            null,
            null,
            $floor
        );
        $this->inserts[] = ['code' => $code, 'floor' => $floor];
        return $id;
    }

    public function update(int $id, array $fields): int
    {
        if (!isset($this->rows[$id])) {
            return 0;
        }
        $r = $this->rows[$id];
        if (array_key_exists('floor', $fields)) {
            $r->floor = (int) $fields['floor'];
        }
        if (array_key_exists('code', $fields)) {
            $r->code = (string) $fields['code'];
        }
        if (array_key_exists('notes', $fields)) {
            $r->notes = $fields['notes'] === null ? null : (string) $fields['notes'];
        }
        return 1;
    }

    public function resetAfterPackRemoval(int $roomId): void
    {
    }

    public function findByPackId(int $packId): ?Room
    {
        return null;
    }
}

/** Tipos de sala fijos: 1 = STANDARD. */
final class FakeRoomTypeRepo implements RoomTypeRepositoryInterface
{
    public function listAll(): array
    {
        return [];
    }

    public function findById(int $id): ?RoomType
    {
        return $id === 1 ? new RoomType(1, 'STANDARD', 'Habitación estándar', 5, 15, 20, 30) : null;
    }

    public function findByCode(string $code): ?RoomType
    {
        return $code === 'STANDARD' ? new RoomType(1, 'STANDARD', 'Habitación estándar', 5, 15, 20, 30) : null;
    }

    public function insert(string $code, string $name, int $graceMinutes, int $exitPresenceGapSeconds, int $reentryCooldownSeconds, int $qrUsageWindowMinutes): int
    {
        return 1;
    }

    public function update(int $id, array $fields): int
    {
        return 0;
    }
}

function floorOf(callable $fn): array
{
    try {
        $fn();
        return [null, null];
    } catch (Throwable $e) {
        return [$e, $e->getMessage()];
    }
}

echo "RoomFloorTest (F149 / RF-571)\n";
echo str_repeat('=', 60) . "\n\n";

$repo = new FakeRoomRepo();
$service = new RoomService($repo, new FakeRoomTypeRepo());

// ── Alta ───────────────────────────────────────────────────────────────
$room = $service->create('201', 1, null, null, 2);
check($room->floor === 2, 'create con floor=2 persiste la planta');
check($room->toArray()['floor'] === 2, 'toArray expone floor');

$room0 = $service->create('101', 1, null);
check($room0->floor === 0, 'sin floor → 0 (retrocompatible)');

$roomStr = $service->create('TERRAZA', 1, null, null, '3');
check($roomStr->floor === 3, 'floor aceptado como string numérico');

// ── Actualización ──────────────────────────────────────────────────────
$updated = $service->update($room->id, ['floor' => 4]);
check($updated->floor === 4, 'update cambia la planta');
$cleared = $service->update($room->id, ['floor' => null]);
check($cleared->floor === 0, 'update con null vuelve a planta 0');

// ── Validación ─────────────────────────────────────────────────────────
[$err, $msg] = floorOf(static fn() => $service->create('NEG', 1, null, null, -1));
check($err instanceof UnprocessableException, 'floor negativo → 422');
check($err !== null && method_exists($err, 'errorCode') && $err->errorCode() === 'invalid_floor', 'código invalid_floor');

[$err2] = floorOf(static fn() => $service->create('BIG', 1, null, null, 100));
check($err2 instanceof UnprocessableException, 'floor > 99 → 422');

[$err3] = floorOf(static fn() => $service->create('TXT', 1, null, null, 'planta'));
check($err3 instanceof UnprocessableException, 'floor no numérico → 422');

[$err4] = floorOf(static fn() => $service->update($room0->id, ['floor' => -5]));
check($err4 instanceof UnprocessableException, 'update con planta inválida → 422');

// ── Filtro por planta ──────────────────────────────────────────────────
$lista = $service->listFiltered(['floor' => '3'], 50, 0);
check(count($lista) === 1 && $lista[0]->code === 'TERRAZA', 'listFiltered(floor=3) devuelve solo TERRAZA');
$planta0 = $service->listFiltered(['floor' => '0'], 50, 0);
check(count($planta0) === 2, 'listFiltered(floor=0) devuelve las dos sin planta');
$todas = $service->listFiltered([], 50, 0);
check(count($todas) === 3, 'sin filtro devuelve todas');

// ── Reglas del proyecto ────────────────────────────────────────────────
$repoSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Domain/Rooms/RoomRepository.php');
check(str_contains($repoSrc, 'floor = :floor'), 'repositorio filtra por floor');
check(str_contains($repoSrc, 'INSERT INTO rooms (code, room_type_id, simulated_override, status, notes, floor)'), 'INSERT incluye floor');
check(str_contains($repoSrc, "'floor' => ':floor'"), 'update permite floor');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";
exit($failed > 0 ? 1 : 0);

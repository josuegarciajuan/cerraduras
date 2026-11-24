<?php
declare(strict_types=1);

namespace App\Domain\HotelCameras;

/**
 * CameraSlotPlanner — F152 / RF-624, RF-626.
 *
 * Lógica pura (sin BD) de los vínculos cámara→hueco:
 *
 *   - migrate():  traslada los vínculos cámara→habitación heredados al hueco
 *                 equivalente (código de habitación o posición actual).
 *   - expectedFromTemplate(): vínculos que declara la plantilla del plano a
 *                 partir de `camera_slots[].covers[]`.
 *   - diff():     compara lo esperado con lo existente sin decidir borrados.
 *
 * El orden de preferencia de coberturas es `manual` > `direct` > `pillar` >
 * `corridor`: un vínculo manual del operador nunca se degrada.
 */
final class CameraSlotPlanner
{
    private const COVERAGE_RANK = ['manual' => 4, 'direct' => 3, 'pillar' => 2, 'corridor' => 1];

    /**
     * @param list<array{camera_id:int,room_id:int,room_code:string,coverage:string}> $links
     * @param array<int,array{floor:int,slot_key:string}> $slotByRoom room_id → hueco actual
     * @param array<string,int> $suffixes slot_key → sufijo
     * @return array{migrate:list<array<string,mixed>>,discarded:list<array<string,mixed>>,conflicts:list<array<string,mixed>>}
     */
    public static function migrationPlan(array $links, array $slotByRoom, array $suffixes): array
    {
        $migrate = [];
        $discarded = [];
        $conflicts = [];

        foreach ($links as $link) {
            $cameraId = (int) ($link['camera_id'] ?? 0);
            $roomId = (int) ($link['room_id'] ?? 0);
            $roomCode = (string) ($link['room_code'] ?? '');
            $coverage = self::normalizeCoverage((string) ($link['coverage'] ?? 'manual'));
            if ($cameraId <= 0 || $roomId <= 0) {
                continue;
            }

            $target = self::targetFromCode($roomCode, $suffixes);
            $reason = 'room_code';
            if ($target === null && isset($slotByRoom[$roomId])) {
                $target = [
                    'floor' => (int) $slotByRoom[$roomId]['floor'],
                    'slot_key' => (string) $slotByRoom[$roomId]['slot_key'],
                ];
                $reason = 'current_slot';
            }
            if ($target === null) {
                $discarded[] = [
                    'camera_id' => $cameraId,
                    'room_id' => $roomId,
                    'room_code' => $roomCode,
                    'coverage' => $coverage,
                    'reason' => 'room_not_in_plan',
                ];
                continue;
            }

            $key = $target['floor'] . '/' . $target['slot_key'] . '/' . $cameraId;
            $item = [
                'camera_id' => $cameraId,
                'floor' => (int) $target['floor'],
                'slot_key' => (string) $target['slot_key'],
                'coverage' => $coverage,
                'source' => $reason,
                'room_id' => $roomId,
                'room_code' => $roomCode,
            ];
            if (isset($migrate[$key])) {
                if (self::rank($coverage) <= self::rank((string) $migrate[$key]['coverage'])) {
                    $conflicts[] = $item + ['kept' => $migrate[$key]['coverage']];
                    continue;
                }
                $conflicts[] = $migrate[$key] + ['kept' => $coverage];
            }
            $migrate[$key] = $item;
        }

        return [
            'migrate' => array_values($migrate),
            'discarded' => $discarded,
            'conflicts' => $conflicts,
        ];
    }

    /**
     * Hueco equivalente al código de habitación: `NNN` → planta N, sufijo NN.
     * La 201 es planta 2 y el hueco cuyo sufijo es `01` (H20).
     *
     * @param array<string,int> $suffixes
     * @return array{floor:int,slot_key:string}|null
     */
    public static function targetFromCode(string $roomCode, array $suffixes): ?array
    {
        if (preg_match('/^([1-9])(\d{2})$/', $roomCode, $m) !== 1) {
            return null;
        }
        $floor = (int) $m[1];
        $suffix = (int) $m[2];
        foreach ($suffixes as $slotKey => $suffixValue) {
            if ((int) $suffixValue === $suffix) {
                return ['floor' => $floor, 'slot_key' => (string) $slotKey];
            }
        }
        return null;
    }

    /**
     * Vínculos que declara la plantilla: cada posición de cámara asignada en el
     * layout aporta sus `covers[]` (huecos que ve) con su cobertura.
     *
     * @param list<array{floor:int,camera_slot_key:string,camera_id:int}> $cameraAssignments
     * @param array<string,list<array{slot:string,coverage:string}>> $cameraCovers
     * @param list<string> $roomSlotKeys
     * @return list<array{floor:int,slot_key:string,camera_id:int,coverage:string}>
     */
    public static function expectedFromTemplate(array $cameraAssignments, array $cameraCovers, array $roomSlotKeys): array
    {
        $roomSlots = array_fill_keys(array_map('strval', $roomSlotKeys), true);
        $out = [];
        foreach ($cameraAssignments as $assignment) {
            $cameraId = (int) ($assignment['camera_id'] ?? 0);
            $cameraSlot = (string) ($assignment['camera_slot_key'] ?? '');
            $floor = (int) ($assignment['floor'] ?? 0);
            if ($cameraId <= 0 || $floor <= 0 || $cameraSlot === '') {
                continue;
            }
            foreach ($cameraCovers[$cameraSlot] ?? [] as $cover) {
                $slotKey = (string) ($cover['slot'] ?? '');
                if (!isset($roomSlots[$slotKey])) {
                    continue;
                }
                $out[] = [
                    'floor' => $floor,
                    'slot_key' => $slotKey,
                    'camera_id' => $cameraId,
                    'coverage' => self::normalizeCoverage((string) ($cover['coverage'] ?? 'direct')),
                ];
            }
        }
        return $out;
    }

    /**
     * @param list<array{floor:int,slot_key:string,camera_id:int,coverage:string}> $expected
     * @param list<array{floor:int,slot_key:string,camera_id:int,coverage:string}> $existing
     * @return array{to_create:list<array<string,mixed>>,to_delete:list<array<string,mixed>>,extra:list<array<string,mixed>>}
     */
    public static function diff(array $expected, array $existing): array
    {
        $index = static function (array $row): string {
            return (int) $row['floor'] . '/' . (string) $row['slot_key'] . '/' . (int) $row['camera_id'];
        };

        $expectedMap = [];
        foreach ($expected as $row) {
            $expectedMap[$index($row)] = $row;
        }
        $existingMap = [];
        foreach ($existing as $row) {
            $existingMap[$index($row)] = $row;
        }

        $toCreate = [];
        foreach ($expectedMap as $key => $row) {
            if (!isset($existingMap[$key])) {
                $toCreate[] = $row;
            }
        }

        $toDelete = [];
        $extra = [];
        foreach ($existingMap as $key => $row) {
            if (isset($expectedMap[$key])) {
                continue;
            }
            $extra[] = $row;
            if (self::normalizeCoverage((string) ($row['coverage'] ?? 'manual')) !== 'manual') {
                $toDelete[] = $row;
            }
        }

        return ['to_create' => $toCreate, 'to_delete' => $toDelete, 'extra' => $extra];
    }

    public static function normalizeCoverage(string $coverage): string
    {
        $coverage = strtolower(trim($coverage));
        return isset(self::COVERAGE_RANK[$coverage]) ? $coverage : 'manual';
    }

    private static function rank(string $coverage): int
    {
        return self::COVERAGE_RANK[self::normalizeCoverage($coverage)] ?? 0;
    }
}

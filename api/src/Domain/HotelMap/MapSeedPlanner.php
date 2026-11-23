<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

/**
 * MapSeedPlanner — F149 / RF-572, RF-574, RF-575.
 *
 * Calcula, **sin tocar la base de datos**, todo lo que el seed debe existir:
 *   - habitaciones por planta (`201`…`420`, o con prefijo para tests),
 *   - asignaciones posición → sala / cámara (60 + 15),
 *   - vínculos cámara → sala con su calidad de visión (105).
 *
 * Es puro y determinista: el mismo plan sobre la plantilla produce siempre el
 * mismo resultado, lo que permite verificar la idempotencia del seed.
 */
final class MapSeedPlanner
{
    /**
     * @param list<int> $floors plantas a sembrar (por defecto las de la plantilla)
     * @return array{
     *   layout: array{code:string,name:string,version:int,sha256:string},
     *   rooms: list<array{code:string,floor:int,slot:string,suffix:string}>,
     *   room_assignments: list<array{floor:int,slot:string,room_code:string}>,
     *   camera_assignments: list<array{floor:int,slot:string,camera_code:string}>,
     *   camera_links: list<array{floor:int,camera_code:string,room_code:string,coverage:string,slot:string}>
     * }
     */
    public static function plan(MapTemplate $template, array $floors = [], string $codePrefix = ''): array
    {
        $templateFloors = $template->floors();
        if ($floors === []) {
            foreach ($templateFloors as $f) {
                $floors[] = $f['n'];
            }
        }
        $known = array_map(static fn(array $f): int => $f['n'], $templateFloors);
        foreach ($floors as $n) {
            if (!in_array($n, $known, true)) {
                throw new \InvalidArgumentException('La planta ' . $n . ' no está en la plantilla');
            }
        }
        sort($floors);

        // Código de sala por planta y posición: 201..220, 301..320, 401..420.
        $codeFor = static function (int $floor, string $suffix) use ($codePrefix): string {
            return $codePrefix . (string) ($floor * 100 + (int) $suffix);
        };

        $rooms = [];
        $roomAssignments = [];
        foreach ($floors as $floor) {
            foreach ($template->roomSlots() as $slot) {
                $floorCode = (string) ($slot['suffix'] ?? '');
                if ($floorCode === '') {
                    continue;
                }
                $code = $codeFor($floor, $floorCode);
                $rooms[] = [
                    'code' => $code,
                    'floor' => $floor,
                    'slot' => (string) $slot['key'],
                    'suffix' => $floorCode,
                ];
                $roomAssignments[] = [
                    'floor' => $floor,
                    'slot' => (string) $slot['key'],
                    'room_code' => $code,
                ];
            }
        }

        // Posición de cámara → canal real de esa planta.
        $channels = $template->cameraChannels();
        $cameraAssignments = [];
        $cameraBySlot = [];
        foreach ($floors as $floor) {
            $map = $channels[(string) $floor] ?? [];
            foreach ($template->cameraSlots() as $cam) {
                $slotKey = (string) $cam['key'];
                $channel = (string) ($map[$slotKey] ?? '');
                if ($channel === '') {
                    continue;
                }
                $cameraAssignments[] = [
                    'floor' => $floor,
                    'slot' => $slotKey,
                    'camera_code' => $channel,
                ];
                $cameraBySlot[$floor][$slotKey] = ['camera_code' => $channel, 'slot' => $cam];
            }
        }

        // Vínculos cámara → habitación con su calidad de visión.
        $slotRoom = [];
        foreach ($template->roomSlots() as $slot) {
            $slotRoom[(string) $slot['key']] = (string) ($slot['suffix'] ?? '');
        }
        $links = [];
        $seen = [];
        foreach ($floors as $floor) {
            foreach ($cameraBySlot[$floor] ?? [] as $camKey => $info) {
                foreach (($info['slot']['covers'] ?? []) as $cover) {
                    $coverSlot = (string) ($cover['slot'] ?? '');
                    $coverage = (string) ($cover['coverage'] ?? '');
                    if (!isset($slotRoom[$coverSlot]) || $coverage === '') {
                        continue;
                    }
                    $roomCode = $codeFor($floor, $slotRoom[$coverSlot]);
                    $dedupeKey = $floor . '|' . $info['camera_code'] . '|' . $roomCode;
                    if (isset($seen[$dedupeKey])) {
                        continue;
                    }
                    $seen[$dedupeKey] = true;
                    $links[] = [
                        'floor' => $floor,
                        'camera_code' => $info['camera_code'],
                        'room_code' => $roomCode,
                        'coverage' => $coverage,
                        'slot' => $coverSlot,
                    ];
                }
            }
        }

        return [
            'layout' => [
                'code' => $template->code(),
                'name' => $template->name(),
                'version' => $template->version(),
                'sha256' => $template->sha256(),
            ],
            'rooms' => $rooms,
            'room_assignments' => $roomAssignments,
            'camera_assignments' => $cameraAssignments,
            'camera_links' => $links,
        ];
    }

    /**
     * Resumen legible del plan (para el dry-run).
     *
     * @param array<string,mixed> $plan
     * @return array<string,int|string>
     */
    public static function summary(array $plan): array
    {
        $coverage = [];
        foreach ($plan['camera_links'] as $link) {
            $coverage[$link['coverage']] = ($coverage[$link['coverage']] ?? 0) + 1;
        }
        ksort($coverage);

        return [
            'layout' => (string) $plan['layout']['code'],
            'rooms' => count($plan['rooms']),
            'room_assignments' => count($plan['room_assignments']),
            'camera_assignments' => count($plan['camera_assignments']),
            'camera_links' => count($plan['camera_links']),
            'coverage' => json_encode($coverage),
        ];
    }
}

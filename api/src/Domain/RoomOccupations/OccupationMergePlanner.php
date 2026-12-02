<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

/**
 * F201 — agrupa las parejas de alta confianza en operaciones de unión.
 *
 * Una misma ocupación destino puede absorber varios intentos previos (por
 * ejemplo, una credencial que caducó y una apertura posterior antes del
 * cierre). El plan conserva el inicio más antiguo y el origen de ese primer
 * intento.
 */
final class OccupationMergePlanner
{
    /**
     * @param list<array{
     *   source:array<string,mixed>,
     *   target:array<string,mixed>,
     *   evaluation:array{confidence:string,action:string,reasons:list<string>}
     * }> $evaluated
     * @return list<array{
     *   target_id:int,
     *   source_ids:list<int>,
     *   opened_at:string,
     *   origin:string,
     *   sources:list<array<string,mixed>>,
     *   reasons:list<string>
     * }>
     */
    public static function plan(array $evaluated): array
    {
        $groups = [];
        foreach ($evaluated as $item) {
            if (($item['evaluation']['confidence'] ?? '') !== OccupationLostEntryAuditor::CONFIDENCE_HIGH) {
                continue;
            }
            $targetId = (int) ($item['target']['id'] ?? 0);
            $sourceId = (int) ($item['source']['id'] ?? 0);
            if ($targetId <= 0 || $sourceId <= 0 || $sourceId === $targetId) {
                continue;
            }
            if (!isset($groups[$targetId])) {
                $groups[$targetId] = [
                    'target' => $item['target'],
                    'items' => [],
                ];
            }
            $groups[$targetId]['items'][] = $item;
        }

        $operations = [];
        foreach ($groups as $targetId => $group) {
            $items = $group['items'];
            usort($items, static function (array $a, array $b): int {
                return [
                    (string) ($a['source']['opened_at'] ?? ''),
                    (int) ($a['source']['id'] ?? 0),
                ] <=> [
                    (string) ($b['source']['opened_at'] ?? ''),
                    (int) ($b['source']['id'] ?? 0),
                ];
            });

            $seen = [];
            $sources = [];
            foreach ($items as $item) {
                $sourceId = (int) ($item['source']['id'] ?? 0);
                if ($sourceId <= 0 || isset($seen[$sourceId])) {
                    continue;
                }
                $seen[$sourceId] = true;
                $sources[] = $item['source'];
            }
            if ($sources === []) {
                continue;
            }

            $earliest = $sources[0];
            $operations[] = [
                'target_id' => $targetId,
                'source_ids' => array_map(static fn(array $s): int => (int) $s['id'], $sources),
                'opened_at' => (string) ($earliest['opened_at'] ?? ''),
                'origin' => (string) ($earliest['origin'] ?? $group['target']['origin'] ?? 'SENSORS'),
                'sources' => $sources,
                'reasons' => ['high_confidence', 'earliest_entry_preserved'],
            ];
        }

        usort($operations, static function (array $a, array $b): int {
            return [(string) $a['opened_at'], (int) $a['target_id']]
                <=> [(string) $b['opened_at'], (int) $b['target_id']];
        });
        return $operations;
    }
}

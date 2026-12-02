<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

/**
 * F143 — planificador puro para dividir una ocupación histórica.
 *
 * Una ocupación abierta puede contener varios episodios físicos cuando el
 * motor no pudo confirmar el vacío (radar intermitente, ausencia sin ciclo de
 * puerta, salud stale...). Este planificador no escribe en BD: recibe la
 * ocupación, sus eventos y una lista de cortes (`closed_at` de cada episodio)
 * y devuelve los episodios con sus límites, origen, participantes y evidencia.
 *
 * Regla de cortes:
 *   ep1: eventos <= cut1
 *   ep2: cut1 < eventos <= cut2
 *   ...
 *   epN: cut(N-1) < eventos <= cutN
 *
 * El último corte debe ser posterior al último evento: el cierre se confirma
 * con la última ausencia observada, que no siempre genera un evento de
 * ocupación.
 */
final class OccupationBackfillPlanner
{
    /**
     * @param array<string,mixed> $occupation
     * @param list<array<string,mixed>> $events
     * @param list<string> $cuts
     * @return array{episodes:list<array<string,mixed>>,errors:list<string>}
     */
    public static function plan(array $occupation, array $events, array $cuts, ?string $openAt = null): array
    {
        $errors = [];
        $cuts = array_values(array_map('strval', $cuts));

        $openedAt = self::normalizeDate((string) ($occupation['opened_at'] ?? ''));
        if ($openedAt === null) {
            return ['episodes' => [], 'errors' => ['occupation.opened_at is missing or invalid']];
        }
        if ($cuts === []) {
            return ['episodes' => [], 'errors' => ['at least one cut is required']];
        }

        $normalizedCuts = [];
        $previous = null;
        foreach ($cuts as $i => $cut) {
            $normalized = self::normalizeDate($cut);
            if ($normalized === null) {
                $errors[] = 'cut #' . ($i + 1) . ' is not a valid datetime: ' . $cut;
                continue;
            }
            if ($previous !== null && $normalized <= $previous) {
                $errors[] = 'cuts must be strictly ascending; cut #' . ($i + 1) . ' is not after the previous one';
            }
            if ($normalized <= $openedAt) {
                $errors[] = 'cut #' . ($i + 1) . ' must be after opened_at';
            }
            $normalizedCuts[] = $normalized;
            $previous = $normalized;
        }
        if ($errors !== []) {
            return ['episodes' => [], 'errors' => $errors];
        }

        // F202: apertura explícita del último episodio. Permite cerrar el
        // episodio anterior en el último instante con presencia y abrir el
        // siguiente con la primera evidencia nueva (hueco vacío entre ambos).
        $openAtNormalized = null;
        if ($openAt !== null && trim($openAt) !== '') {
            $openAtNormalized = self::normalizeDate($openAt);
            if ($openAtNormalized === null) {
                return ['episodes' => [], 'errors' => ['open_at is not a valid datetime: ' . $openAt]];
            }
            if (count($normalizedCuts) < 2) {
                return ['episodes' => [], 'errors' => ['open_at requires at least two cuts']];
            }
            $prevCut = $normalizedCuts[count($normalizedCuts) - 2];
            $lastCut = $normalizedCuts[count($normalizedCuts) - 1];
            if ($openAtNormalized <= $prevCut) {
                return ['episodes' => [], 'errors' => ['open_at must be after the previous cut']];
            }
            if ($openAtNormalized > $lastCut) {
                return ['episodes' => [], 'errors' => ['open_at must not be after the last cut']];
            }
        }

        $sorted = [];
        foreach ($events as $event) {
            $at = self::normalizeDate((string) ($event['occurred_at'] ?? ''));
            if ($at === null) {
                $errors[] = 'event #' . (string) ($event['id'] ?? '?') . ' has an invalid occurred_at';
                continue;
            }
            $event['_at'] = $at;
            $sorted[] = $event;
        }
        if ($errors !== []) {
            return ['episodes' => [], 'errors' => $errors];
        }
        usort($sorted, static function (array $a, array $b): int {
            return [$a['_at'], (int) ($a['id'] ?? 0)] <=> [$b['_at'], (int) ($b['id'] ?? 0)];
        });

        $lastEventAt = $sorted !== [] ? (string) $sorted[count($sorted) - 1]['_at'] : null;
        $lastCut = $normalizedCuts[count($normalizedCuts) - 1];
        if ($lastEventAt !== null && $lastCut < $lastEventAt) {
            $errors[] = 'the last cut (' . $lastCut . ') is before the last event (' . $lastEventAt . ')';
        }
        if ($errors !== []) {
            return ['episodes' => [], 'errors' => $errors];
        }

        $episodes = [];
        $cursor = $openedAt;
        foreach ($normalizedCuts as $index => $cut) {
            $bucket = [];
            $isFirst = $index === 0;
            foreach ($sorted as $event) {
                $at = (string) $event['_at'];
                if (($isFirst ? $at >= $cursor : $at > $cursor) && $at <= $cut) {
                    $bucket[] = $event;
                }
            }
            if ($bucket === []) {
                $errors[] = 'episode #' . ($index + 1) . ' (' . $cursor . ' → ' . $cut . ') has no events';
                $cursor = $cut;
                continue;
            }

            $eventIds = [];
            $participantIds = [];
            $cameraIds = [];
            $confirmedAt = null;
            $origin = 'SENSORS';
            foreach ($bucket as $event) {
                $eventIds[] = (int) ($event['id'] ?? 0);
                $pid = ($event['participant_id'] ?? null) !== null ? (int) $event['participant_id'] : null;
                if ($pid !== null) {
                    $participantIds[$pid] = true;
                }
                $ceId = ($event['hotel_camera_event_id'] ?? null) !== null ? (int) $event['hotel_camera_event_id'] : null;
                if ($ceId !== null) {
                    $cameraIds[$ceId] = true;
                }
                $type = (string) ($event['event_type'] ?? '');
                if ($type === OccupationEventType::CREDENTIAL_ACCEPTED) {
                    $origin = 'CREDENTIAL';
                }
                if ($type === OccupationEventType::PRESENCE_CONFIRMED && $confirmedAt === null) {
                    $confirmedAt = (string) $event['_at'];
                }
            }

            $firstAt = (string) $bucket[0]['_at'];
            $lastAt = (string) $bucket[count($bucket) - 1]['_at'];
            $episodeOpenedAt = $index === 0 ? $openedAt : $firstAt;
            if ($openAtNormalized !== null && $index === count($normalizedCuts) - 1) {
                $episodeOpenedAt = $openAtNormalized;
                if ($firstAt < $openAtNormalized) {
                    $errors[] = 'event #' . (string) ($bucket[0]['id'] ?? '?')
                        . ' occurs before the episode open_at (' . $openAtNormalized . ')';
                }
            }
            $episode = [
                'index' => $index,
                'opened_at' => $episodeOpenedAt,
                'closed_at' => $cut,
                'confirmed_at' => $confirmedAt,
                'vacancy_started_at' => $lastAt,
                'origin' => $origin,
                'duration_seconds' => self::secondsBetween($episodeOpenedAt, $cut),
                'event_ids' => $eventIds,
                'participant_ids' => array_keys($participantIds),
                'camera_event_ids' => array_keys($cameraIds),
                'event_count' => count($bucket),
                'first_event_at' => $firstAt,
                'last_event_at' => $lastAt,
                'previous_cut' => $index === 0 ? null : $normalizedCuts[$index - 1],
            ];
            $episodes[] = $episode;
            $cursor = $cut;
        }

        // Ningún evento puede quedar fuera del último corte.
        foreach ($sorted as $event) {
            if ((string) $event['_at'] > $lastCut) {
                $errors[] = 'event #' . (string) ($event['id'] ?? '?') . ' is after the last cut';
                break;
            }
        }

        return ['episodes' => $episodes, 'errors' => $errors];
    }

    /**
     * @param array<string,mixed> $occupation
     * @param list<array<string,mixed>> $events
     * @param list<string> $cuts
     * @return array{episodes:list<array<string,mixed>>,errors:list<string>,summary:array<string,mixed>}
     */
    public static function planWithSummary(array $occupation, array $events, array $cuts, ?string $openAt = null): array
    {
        $result = self::plan($occupation, $events, $cuts, $openAt);
        $episodes = $result['episodes'];
        $total = 0;
        foreach ($episodes as $episode) {
            $total += (int) $episode['event_count'];
        }
        $result['summary'] = [
            'episodes' => count($episodes),
            'events_planned' => $total,
            'events_input' => count($events),
        ];
        return $result;
    }

    private static function normalizeDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $formats = ['Y-m-d H:i:s.v', 'Y-m-d H:i:s.u', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s.v\Z'];
        foreach ($formats as $format) {
            $dt = \DateTimeImmutable::createFromFormat($format, $value, new \DateTimeZone('UTC'));
            if ($dt !== false) {
                return $dt->format('Y-m-d H:i:s.v');
            }
        }
        try {
            $dt = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            return $dt->format('Y-m-d H:i:s.v');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function secondsBetween(string $from, string $to): int
    {
        try {
            $a = new \DateTimeImmutable($from, new \DateTimeZone('UTC'));
            $b = new \DateTimeImmutable($to, new \DateTimeZone('UTC'));
            return max(0, $b->getTimestamp() - $a->getTimestamp());
        } catch (\Throwable $e) {
            return 0;
        }
    }
}

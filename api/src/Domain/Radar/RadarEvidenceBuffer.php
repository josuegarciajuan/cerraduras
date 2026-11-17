<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarEvidenceBuffer — F139.
 *
 * Buffer temporal acotado con la evidencia del radar. Guarda intervalos de
 * presencia y muestras de distancia, y responde preguntas sobre una ventana.
 *
 * Diseño por tiempo, no por número de tramas: la cadencia del radar cambia
 * 10 veces entre reposo y objetivo, así que contar muestras invertiría la
 * proporción. Clase pura (sin I/O) y serializable para persistir el estado.
 */
final class RadarEvidenceBuffer
{
    /** @var list<array{from:int,to:?int}> */
    private array $intervals = [];
    /** @var list<array{at:int,distance:float,zone:string,config_key:?string}> */
    private array $distances = [];
    private ?int $lastSettingsAt = null;
    private ?int $lastEventAt = null;
    private ?int $firstEventAt = null;
    private int $presenceTransitions = 0;

    private int $retentionMs;

    public function __construct(?int $retentionSeconds = null)
    {
        $retentionSeconds ??= max(60, RadarConfig::windowSeconds() * 12);
        $this->retentionMs = $retentionSeconds * 1000;
    }

    public static function fromArray(array $data): self
    {
        $buffer = new self();
        $buffer->intervals = is_array($data['intervals'] ?? null) ? $data['intervals'] : [];
        $buffer->distances = is_array($data['distances'] ?? null) ? $data['distances'] : [];
        $buffer->lastSettingsAt = isset($data['last_settings_at']) ? (int) $data['last_settings_at'] : null;
        $buffer->lastEventAt = isset($data['last_event_at']) ? (int) $data['last_event_at'] : null;
        $buffer->firstEventAt = isset($data['first_event_at']) ? (int) $data['first_event_at'] : null;
        $buffer->presenceTransitions = (int) ($data['presence_transitions'] ?? 0);
        return $buffer;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'intervals' => $this->intervals,
            'distances' => $this->distances,
            'last_settings_at' => $this->lastSettingsAt,
            'last_event_at' => $this->lastEventAt,
            'first_event_at' => $this->firstEventAt,
            'presence_transitions' => $this->presenceTransitions,
        ];
    }

    /**
     * Aplica un evento interpretado.
     *
     * @param array{type:string,at:int,value:?string,distance:?float,cached:bool,config_key:?string} $event
     */
    public function apply(array $event, RadarProfile $profile): void
    {
        $at = (int) $event['at'];
        $this->lastEventAt = max($this->lastEventAt ?? 0, $at);
        if ($at > 0) {
            $this->firstEventAt = $this->firstEventAt === null ? $at : min($this->firstEventAt, $at);
        }

        if ($event['type'] === RadarFrameInterpreter::EVENT_PRESENCE) {
            $present = strtoupper((string) ($event['value'] ?? '')) === 'PRESENT';
            $this->closeInterval($at);
            if ($present) {
                $this->intervals[] = ['from' => $at, 'to' => null];
            }
            $this->presenceTransitions++;
        } elseif ($event['type'] === RadarFrameInterpreter::EVENT_DISTANCE) {
            $distance = $event['distance'] ?? null;
            if ($distance !== null) {
                $this->distances[] = [
                    'at' => $at,
                    'distance' => (float) $distance,
                    'zone' => $profile->zoneFor((float) $distance),
                    'config_key' => isset($event['config_key']) && is_string($event['config_key'])
                        ? $event['config_key'] : $profile->configKey,
                ];
            }
        } elseif ($event['type'] === RadarFrameInterpreter::EVENT_SETTINGS) {
            // F139.1: un cambio de configuración NO borra la presencia. Solo
            // invalida las distancias medidas con el perfil anterior: mezclar
            // zonas de dos alcances fue el error que produjo lecturas basura.
            if ($this->lastSettingsAt !== null) {
                $this->distances = [];
            }
            $this->lastSettingsAt = $at;
        }

        $this->prune($at);
    }

    /** Fracción de tiempo en PRESENT dentro de la ventana que acaba en `now`. */
    public function presenceFraction(int $nowMs, int $windowMs): float
    {
        if ($windowMs <= 0) {
            return 0.0;
        }
        $from = $nowMs - $windowMs;
        $present = 0;
        foreach ($this->intervals as $interval) {
            $start = max($from, (int) $interval['from']);
            $end = min($nowMs, $interval['to'] ?? $nowMs);
            if ($end > $start) {
                $present += $end - $start;
            }
        }
        return max(0.0, min(1.0, $present / $windowMs));
    }

    /** Número de transiciones DP1 dentro de la ventana. */
    public function transitions(int $nowMs, int $windowMs): int
    {
        $from = $nowMs - $windowMs;
        $count = 0;
        foreach ($this->intervals as $index => $interval) {
            if ((int) $interval['from'] >= $from) {
                $count++;
            }
        }
        return $count;
    }

    /** Episodios PRESENT que terminaron dentro de la ventana. */
    public function completedEpisodes(int $nowMs, int $windowMs): int
    {
        $from = $nowMs - $windowMs;
        $count = 0;
        foreach ($this->intervals as $interval) {
            if ($interval['to'] !== null && (int) $interval['to'] >= $from) {
                $count++;
            }
        }
        return $count;
    }

    /** ¿Hay un episodio PRESENT abierto en este instante? */
    public function isCurrentlyPresent(): bool
    {
        $last = end($this->intervals);
        return $last !== false && $last['to'] === null;
    }

    public function currentEpisodeDurationMs(int $nowMs): int
    {
        $last = end($this->intervals);
        if ($last === false || $last['to'] !== null) {
            return 0;
        }
        return max(0, $nowMs - (int) $last['from']);
    }

    /**
     * Distancia nueva más reciente dentro de la edad máxima.
     *
     * @return array{at:int,distance:float,zone:string}|null
     */
    public function latestDistance(int $nowMs, int $maxAgeMs): ?array
    {
        for ($i = count($this->distances) - 1; $i >= 0; $i--) {
            $sample = $this->distances[$i];
            if ($nowMs - (int) $sample['at'] <= $maxAgeMs) {
                return $sample;
            }
            break;
        }
        return null;
    }

    /** Distancia nueva más reciente de una configuración concreta. */
    public function latestDistanceForConfig(int $nowMs, int $maxAgeMs, ?string $configKey): ?array
    {
        for ($i = count($this->distances) - 1; $i >= 0; $i--) {
            $sample = $this->distances[$i];
            if ($nowMs - (int) $sample['at'] > $maxAgeMs) {
                break;
            }
            if ($configKey !== null && ($sample['config_key'] ?? null) !== $configKey) {
                continue;
            }
            return $sample;
        }
        return null;
    }

    public function hasOpenEpisode(): bool
    {
        return $this->isCurrentlyPresent();
    }

    public function lastEventAt(): ?int
    {
        return $this->lastEventAt;
    }

    public function lastSettingsAt(): ?int
    {
        return $this->lastSettingsAt;
    }

    /**
     * F140: intervalos de presencia en bruto, en marcas absolutas. El cliente
     * construye con ellos la tira para cualquier ventana sin que el servidor
     * tenga que recortar (un recorte dependiente de `now` cambiaría el hash
     * SSE cada segundo).
     *
     * @return list<array{from_ms:int,to_ms:?int}>
     */
    public function presenceIntervals(): array
    {
        $out = [];
        foreach ($this->intervals as $interval) {
            $from = (int) $interval['from'];
            $to = $interval['to'] === null ? null : (int) $interval['to'];
            if ($to !== null && $to <= $from) {
                continue;
            }
            $out[] = ['from_ms' => $from, 'to_ms' => $to];
        }
        return $out;
    }

    /**
     * F140: evidencia más antigua que se conserva. Sirve para no pintar como
     * "ausencia" el tiempo anterior a la primera trama conocida.
     */
    public function earliestEvidenceAt(): ?int
    {
        if ($this->firstEventAt !== null) {
            return $this->firstEventAt;
        }
        $min = null;
        foreach ($this->intervals as $interval) {
            $at = (int) $interval['from'];
            $min = $min === null ? $at : min($min, $at);
        }
        foreach ($this->distances as $distance) {
            $at = (int) $distance['at'];
            $min = $min === null ? $at : min($min, $at);
        }
        if ($this->lastSettingsAt !== null) {
            $min = $min === null ? $this->lastSettingsAt : min($min, $this->lastSettingsAt);
        }
        return $min;
    }

    /**
     * F140: tira de la ventana en tramos ABSOLUTOS (sin valores que dependan
     * del instante de lectura), para que el cliente la deslice sin pedir más
     * datos y el SSE no se dispare por un simple recorte de tiempo.
     *
     * Estados: `present` (episodio DP1 abierto), `absent` (entre tramas
     * conocidas sin presencia) y `nodata` (antes de la primera evidencia o
     * tras superar la frescura).
     *
     * @return list<array{from_ms:int,to_ms:?int,state:string}>
     */
    public function windowTimeline(
        int $nowMs,
        int $windowMs,
        ?int $lastFrameAtMs = null,
        ?int $staleMs = null
    ): array {
        if ($windowMs <= 0) {
            return [];
        }
        $from = $nowMs - $windowMs;
        $lastFrame = $lastFrameAtMs ?? $this->lastEventAt;
        $staleBoundary = ($lastFrame !== null && $staleMs !== null && $staleMs > 0)
            ? $lastFrame + $staleMs
            : $nowMs;
        $evidenceStart = $this->earliestEvidenceAt() ?? $lastFrame;

        $points = [$from, $nowMs];
        foreach ($this->intervals as $interval) {
            $start = max($from, (int) $interval['from']);
            $end = min($nowMs, $interval['to'] ?? $nowMs);
            if ($end > $start) {
                $points[] = $start;
                $points[] = $end;
            }
        }
        if ($evidenceStart !== null && $evidenceStart > $from && $evidenceStart < $nowMs) {
            $points[] = $evidenceStart;
        }
        if ($staleBoundary > $from && $staleBoundary < $nowMs) {
            $points[] = $staleBoundary;
        }
        $points = array_values(array_unique($points));
        sort($points);

        $segments = [];
        for ($i = 0; $i + 1 < count($points); $i++) {
            $start = $points[$i];
            $end = $points[$i + 1];
            if ($end <= $start) {
                continue;
            }
            $mid = intdiv($start + $end, 2);
            // La frescura manda: un episodio DP1 abierto no puede sobrevivir a
            // un sensor que dejó de publicar. Eso es «sin datos», no presencia.
            if ($evidenceStart === null || $mid < $evidenceStart || $mid > $staleBoundary) {
                $state = 'nodata';
            } elseif ($this->isPresentAt($mid)) {
                $state = 'present';
            } else {
                $state = 'absent';
            }
            $this->appendSegment($segments, $start, $end, $state);
        }

        // El último tramo queda ABIERTO: el cliente lo desliza con su propio
        // reloj (y lo corta en la frescura). Así no hace falta que el servidor
        // reemita el buffer cada 250 ms.
        if ($segments !== []) {
            $segments[count($segments) - 1]['to_ms'] = null;
        }

        return $segments;
    }

    /**
     * F140: muestras DP9 positivas de la ventana, ordenadas y con su zona.
     * Los ceros son latidos, no mediciones (F110), y se descartan.
     *
     * @return list<array{at_ms:int,distance_m:float,zone:string}>
     */
    public function distanceSamplesInWindow(int $nowMs, int $windowMs, ?string $configKey = null): array
    {
        if ($windowMs <= 0) {
            return [];
        }
        $from = $nowMs - $windowMs;
        $out = [];
        foreach ($this->distances as $sample) {
            $at = (int) $sample['at'];
            if ($at < $from || $at > $nowMs) {
                continue;
            }
            $distance = (float) $sample['distance'];
            if ($distance <= 0.0) {
                continue;
            }
            if ($configKey !== null && ($sample['config_key'] ?? null) !== $configKey) {
                continue;
            }
            $out[] = [
                'at_ms' => $at,
                'distance_m' => round($distance, 2),
                'zone' => (string) $sample['zone'],
            ];
        }
        usort($out, static fn (array $a, array $b): int => $a['at_ms'] <=> $b['at_ms']);
        return $out;
    }

    /**
     * F140: último eco POSITIVO fuera del alcance (zona borde o exterior) de la
     * configuración vigente y dentro de la edad máxima. Es diagnóstico: no
     * crea presencia ni ausencia (RF-466).
     *
     * @return array{at_ms:int,distance_m:float,zone:string,config_key:?string}|null
     */
    public function latestOutOfRange(int $nowMs, int $maxAgeMs, ?string $configKey = null): ?array
    {
        $best = null;
        foreach ($this->distances as $sample) {
            $at = (int) $sample['at'];
            if ($nowMs - $at > $maxAgeMs) {
                continue;
            }
            $distance = (float) $sample['distance'];
            if ($distance <= 0.0) {
                continue;
            }
            $zone = (string) $sample['zone'];
            if ($zone !== RadarProfile::ZONE_OUTSIDE && $zone !== RadarProfile::ZONE_BORDER) {
                continue;
            }
            if ($configKey !== null && ($sample['config_key'] ?? null) !== $configKey) {
                continue;
            }
            if ($best === null || $at > $best['at_ms']) {
                $best = [
                    'at_ms' => $at,
                    'distance_m' => round($distance, 2),
                    'zone' => $zone,
                    'config_key' => $sample['config_key'] ?? null,
                ];
            }
        }
        return $best;
    }

    private function isPresentAt(int $atMs): bool
    {
        foreach ($this->intervals as $interval) {
            $start = (int) $interval['from'];
            $end = $interval['to'] === null ? PHP_INT_MAX : (int) $interval['to'];
            if ($atMs >= $start && $atMs < $end) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<array{from_ms:int,to_ms:?int,state:string}> $segments
     */
    private function appendSegment(array &$segments, int $from, int $to, string $state): void
    {
        $lastIndex = count($segments) - 1;
        if ($lastIndex >= 0 && $segments[$lastIndex]['state'] === $state && $segments[$lastIndex]['to_ms'] === $from) {
            $segments[$lastIndex]['to_ms'] = $to;
            return;
        }
        $segments[] = ['from_ms' => $from, 'to_ms' => $to, 'state' => $state];
    }

    /** @return list<array{at:int,distance:float,zone:string,config_key:?string}> */
    public function distanceSamples(): array
    {
        return $this->distances;
    }

    private function closeInterval(int $at): void
    {
        $lastIndex = count($this->intervals) - 1;
        if ($lastIndex >= 0 && $this->intervals[$lastIndex]['to'] === null) {
            $this->intervals[$lastIndex]['to'] = $at;
        }
    }

    private function prune(int $nowMs): void
    {
        $limit = $nowMs - $this->retentionMs;
        $this->intervals = array_values(array_filter(
            $this->intervals,
            static fn (array $i): bool => ($i['to'] ?? $nowMs) >= $limit
        ));
        $this->distances = array_values(array_filter(
            $this->distances,
            static fn (array $d): bool => (int) $d['at'] >= $limit
        ));
    }
}

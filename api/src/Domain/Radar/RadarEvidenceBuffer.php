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

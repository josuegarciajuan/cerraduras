<?php
declare(strict_types=1);

namespace App\Infrastructure\Radar;

use App\Domain\Radar\RadarModel;
use App\Domain\Radar\RadarTraits;

/**
 * RadarProfileResolver — F142.
 *
 * Decide con qué modelo de radar trabaja un dispositivo, en la primera
 * conexión, sin preguntar al operador:
 *
 *  1. `identity`: fabricante y model_id del `bridge/devices` de Zigbee2MQTT.
 *     Si la identidad señala un único modelo, queda identificado.
 *  2. `conservative`: si varias variantes comparten identidad (los ZY-M100 de
 *     MCU distinto), se trabaja con la más conservadora (la que menos confía
 *     en la distancia) y queda `provisional`.
 *  3. `characterization`: cuando hay episodios reales suficientes, se afina la
 *     variante según el porcentaje de episodios DP1 que traen DP9 positiva.
 *  4. `explicit`: perfil impuesto al dar de alta (`--profile`).
 *
 * Nunca bloquea la detección: sin catálogo, `generic-dp1` (solo DP1).
 */
final class RadarProfileResolver
{
    public const STATUS_IDENTIFIED = 'identified';
    public const STATUS_PROVISIONAL = 'provisional';
    public const STATUS_UNSUPPORTED = 'unsupported';

    public const BY_IDENTITY = 'identity';
    public const BY_CONSERVATIVE = 'conservative';
    public const BY_CHARACTERIZATION = 'characterization';
    public const BY_EXPLICIT = 'explicit';
    public const BY_GENERIC = 'generic';

    /** Umbrales de caracterización: fracción de episodios DP1 con DP9 positiva. */
    public const RELIABLE_RATIO = 0.8;
    public const NONE_RATIO = 0.05;
    public const MIN_EPISODES = 20;

    public function __construct(private RadarModelRegistry $registry)
    {
    }

    /**
     * @param array{manufacturer:?string,model_id:?string,software_build_id:?string}|null $identity
     * @return array<string,mixed> perfil para `devices.meta_json.radar_profile`
     */
    public function resolve(?array $identity, ?string $explicitId = null, ?array $previous = null): array
    {
        $catalogVersion = $this->catalogVersion();

        if ($explicitId !== null && $explicitId !== '') {
            $explicit = $this->registry->byId($explicitId);
            if ($explicit === null) {
                throw new \InvalidArgumentException('perfil de radar desconocido: ' . $explicitId);
            }
            return $this->profile($explicit, self::STATUS_IDENTIFIED, self::BY_EXPLICIT, $identity, $catalogVersion, $previous);
        }

        if ($identity === null || trim((string) ($identity['manufacturer'] ?? '')) === ''
            || trim((string) ($identity['model_id'] ?? '')) === ''
        ) {
            return $this->profile(
                $this->registry->genericModel(),
                self::STATUS_PROVISIONAL,
                self::BY_GENERIC,
                $identity,
                $catalogVersion,
                $previous,
                ['reason' => 'identity_missing']
            );
        }

        $matches = $this->registry->matches($identity);
        if (count($matches) === 1) {
            return $this->profile($matches[0], self::STATUS_IDENTIFIED, self::BY_IDENTITY, $identity, $catalogVersion, $previous);
        }
        if (count($matches) > 1) {
            $conservative = $this->registry->mostConservative($matches);
            return $this->profile(
                $conservative ?? $this->registry->genericModel(),
                self::STATUS_PROVISIONAL,
                self::BY_CONSERVATIVE,
                $identity,
                $catalogVersion,
                $previous,
                [
                    'candidates' => array_map(static fn (RadarModel $m): string => $m->id, $matches),
                    'reason' => 'identity_ambiguous',
                ]
            );
        }

        return $this->profile(
            $this->registry->genericModel(),
            self::STATUS_UNSUPPORTED,
            self::BY_GENERIC,
            $identity,
            $catalogVersion,
            $previous,
            ['reason' => 'model_not_in_catalog']
        );
    }

    /**
     * Afina un perfil provisional con evidencia real de funcionamiento.
     *
     * @param array<string,mixed> $profile
     * @param array{episodes:int,with_distance:int} $evidence
     * @return array<string,mixed>
     */
    public function characterize(array $profile, array $evidence): array
    {
        if (($profile['status'] ?? '') !== self::STATUS_PROVISIONAL) {
            return $profile;
        }
        $candidates = [];
        foreach ((array) ($profile['evidence']['candidates'] ?? []) as $id) {
            $model = $this->registry->byId(is_string($id) ? $id : null);
            if ($model !== null) {
                $candidates[] = $model;
            }
        }
        if (count($candidates) < 2) {
            return $profile;
        }
        $episodes = max(0, (int) ($evidence['episodes'] ?? 0));
        $withDistance = max(0, min($episodes, (int) ($evidence['with_distance'] ?? 0)));
        $profile['evidence'] = array_merge((array) $profile['evidence'], [
            'episodes' => $episodes,
            'with_distance' => $withDistance,
            'ratio' => $episodes > 0 ? round($withDistance / $episodes, 3) : null,
        ]);
        if ($episodes < self::MIN_EPISODES) {
            return $profile;
        }
        $ratio = $withDistance / $episodes;
        $wanted = $ratio >= self::RELIABLE_RATIO
            ? RadarModel::RELIABILITY_RELIABLE
            : ($ratio <= self::NONE_RATIO ? RadarModel::RELIABILITY_NONE : RadarModel::RELIABILITY_SPARSE);
        $fits = array_values(array_filter($candidates, static fn (RadarModel $m): bool => $m->reliability() === $wanted));
        if (count($fits) !== 1) {
            // La evidencia no separa las variantes: se mantiene la conservadora.
            return $profile;
        }
        $profile['id'] = $fits[0]->id;
        $profile['label'] = $fits[0]->label();
        $profile['status'] = self::STATUS_IDENTIFIED;
        $profile['resolved_by'] = self::BY_CHARACTERIZATION;
        $profile['resolved_at'] = gmdate('Y-m-d\TH:i:s\Z');
        return $profile;
    }

    /**
     * @param array{manufacturer:?string,model_id:?string,software_build_id:?string}|null $identity
     * @param array<string,mixed>|null $previous
     * @param array<string,mixed> $extra
     * @return array<string,mixed>
     */
    private function profile(
        RadarModel $model,
        string $status,
        string $resolvedBy,
        ?array $identity,
        int $catalogVersion,
        ?array $previous,
        array $extra = []
    ): array {
        $traits = RadarTraits::fromModel($model);
        $evidence = (array) ($previous['evidence'] ?? []);
        foreach ($extra as $key => $value) {
            $evidence[$key] = $value;
        }
        return [
            'id' => $model->id,
            'label' => $model->label(),
            'family' => $model->family(),
            'status' => $status,
            'resolved_by' => $resolvedBy,
            'resolved_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'catalog_version' => $catalogVersion,
            'identity' => $identity,
            'traits' => $traits->toArray(),
            'evidence' => $evidence,
        ];
    }

    private function catalogVersion(): int
    {
        return $this->registry->version();
    }

    /**
     * Compara el perfil guardado con lo que dice la identidad actual. Devuelve
     * el perfil nuevo solo si hay algo que corregir.
     *
     * @param array<string,mixed> $stored devices.meta_json.radar_profile
     * @param array{manufacturer:?string,model_id:?string,software_build_id:?string}|null $identity
     * @return array<string,mixed>|null
     */
    public function reconcile(array $stored, ?array $identity): ?array
    {
        if (($stored['resolved_by'] ?? '') === self::BY_EXPLICIT) {
            return null;
        }
        $storedIdentity = is_array($stored['identity'] ?? null) ? $stored['identity'] : null;
        $same = $storedIdentity !== null && $identity !== null
            && (string) ($storedIdentity['manufacturer'] ?? '') === (string) ($identity['manufacturer'] ?? '')
            && (string) ($storedIdentity['model_id'] ?? '') === (string) ($identity['model_id'] ?? '')
            && (string) ($storedIdentity['software_build_id'] ?? '') === (string) ($identity['software_build_id'] ?? '');
        if ($same) {
            return null;
        }
        return $this->resolve($identity, null, $stored);
    }
}

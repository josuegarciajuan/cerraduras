<?php
declare(strict_types=1);

namespace App\Infrastructure\Radar;

use App\Domain\Radar\RadarModel;
use App\Domain\Radar\RadarTraits;
use App\Support\Config;
use RuntimeException;

/**
 * RadarModelRegistry — F142.
 *
 * Catálogo de modelos de radar (`api/config/radar-models.json`). Traduce una
 * identidad publicada por Zigbee2MQTT a un modelo conocido y resuelve con qué
 * modelo trabaja un dispositivo.
 *
 * Sin catálogo válido no se inventa nada: se usa el modelo genérico, que solo
 * confía en el DP1.
 */
final class RadarModelRegistry
{
    private const DEFAULT_FILE = '/config/radar-models.json';

    /** @var array<string,RadarModel> */
    private array $models = [];

    private string $defaultId;
    private string $genericId;
    private int $version;

    /**
     * @param array<string,mixed> $config
     */
    public function __construct(array $config)
    {
        $models = $config['models'] ?? null;
        if (!is_array($models) || $models === []) {
            throw new RuntimeException('catálogo de radares vacío');
        }
        foreach ($models as $entry) {
            if (!is_array($entry)) {
                throw new RuntimeException('entrada de catálogo inválida');
            }
            $model = RadarModel::fromArray($entry);
            if (isset($this->models[$model->id])) {
                throw new RuntimeException('modelo de radar duplicado: ' . $model->id);
            }
            $this->models[$model->id] = $model;
        }
        $default = $config['default'] ?? null;
        $generic = $config['generic'] ?? null;
        $this->defaultId = is_string($default) && isset($this->models[$default]) ? $default : array_key_first($this->models);
        $this->genericId = is_string($generic) && isset($this->models[$generic])
            ? $generic
            : (isset($this->models['generic-dp1']) ? 'generic-dp1' : $this->defaultId);
        $this->version = (int) ($config['version'] ?? 1);
    }

    /** @param array<string,mixed> $config */
    public static function fromArray(array $config): self
    {
        return new self($config);
    }

    public static function default(?string $file = null): self
    {
        $path = $file ?? (Config::get('RADAR_MODELS_FILE') ?? null);
        if (!is_string($path) || $path === '') {
            $path = dirname(__DIR__, 3) . self::DEFAULT_FILE;
        } elseif ($path[0] !== DIRECTORY_SEPARATOR) {
            $path = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . $path;
        }
        return self::fromFile($path);
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path) || !is_readable($path)) {
            return self::fallback();
        }
        $raw = file_get_contents($path);
        if (!is_string($raw)) {
            return self::fallback();
        }
        $config = json_decode($raw, true);
        if (!is_array($config)) {
            return self::fallback();
        }
        try {
            return new self($config);
        } catch (\Throwable) {
            return self::fallback();
        }
    }

    /** Catálogo mínimo si el fichero no está disponible. */
    public static function fallback(): self
    {
        $fields = [
            'radar_sensitivity' => ['canonical' => 'radar_sensitivity', 'write' => true],
            'minimum_range' => ['canonical' => 'minimum_range', 'write' => true],
            'maximum_range' => ['canonical' => 'maximum_range', 'write' => true],
            'detection_delay' => ['canonical' => 'detection_delay', 'write' => true],
            'fading_time' => ['canonical' => 'fading_time', 'write' => true],
        ];
        $parameters = [
            'radar_sensitivity' => ['min' => 0.0, 'max' => 9.0, 'step' => 1.0],
            'minimum_range' => ['min' => 0.0, 'max' => 9.5, 'step' => 0.15],
            'maximum_range' => ['min' => 0.15, 'max' => 9.5, 'step' => 0.15],
            'detection_delay' => ['min' => 0.0, 'max' => 10.0, 'step' => 0.1],
            'fading_time' => ['min' => 0.5, 'max' => 1500.0, 'step' => 0.5],
        ];
        $baseline = [
            'maximum_range' => 6.0,
            'minimum_range' => 0.6,
            'radar_sensitivity' => 7,
            'detection_delay' => 0.1,
            'fading_time' => 15.5,
        ];
        return new self([
            'version' => 1,
            'default' => 'zy-m100',
            'generic' => 'generic-dp1',
            'models' => [
                [
                    'id' => 'zy-m100',
                    'label' => 'ZY-M100-S_2 (compatibilidad)',
                    'family' => 'zy-m100',
                    'identity' => [
                        'manufacturers' => ['_TZE204_qasjif9e', '_TZE200_qasjif9e', '_TZE204_ztqnh5cg', '_TZE204_iadro9bf', '_TZE284_iadro9bf'],
                        'model_ids' => ['TS0601'],
                    ],
                    'converter' => 'zy-m100-distance-evidence.js',
                    'fields' => $fields,
                    'parameters' => $parameters,
                    'baseline' => $baseline,
                    'distance' => [
                        'reliability' => 'sparse',
                        'dp1_fallback' => ['enabled' => true, 'grace_s' => 1.5, 'max_range_m' => 3.0],
                    ],
                ],
                [
                    'id' => 'generic-dp1',
                    'label' => 'Radar genérico (solo DP1)',
                    'family' => 'generic',
                    'identity' => null,
                    'fields' => ['presence' => ['canonical' => 'presence', 'write' => false]],
                    'parameters' => $parameters,
                    'baseline' => $baseline,
                    'distance' => ['reliability' => 'none'],
                ],
            ],
        ]);
    }

    /** @return list<RadarModel> */
    public function all(): array
    {
        return array_values($this->models);
    }

    public function defaultModel(): RadarModel
    {
        return $this->models[$this->defaultId];
    }

    public function genericModel(): RadarModel
    {
        return $this->models[$this->genericId];
    }

    public function version(): int
    {
        return $this->version;
    }

    public function has(string $id): bool
    {
        return isset($this->models[$id]);
    }

    public function byId(?string $id): ?RadarModel
    {
        if (!is_string($id) || $id === '') {
            return null;
        }
        return $this->models[$id] ?? null;
    }

    /** @param array{manufacturer:?string,model_id:?string,software_build_id:?string} $identity */
    public function matches(array $identity): array
    {
        $out = [];
        foreach ($this->models as $model) {
            if ($model->matchesIdentity($identity)) {
                $out[] = $model;
            }
        }
        usort($out, static fn (RadarModel $a, RadarModel $b): int => $b->priority() <=> $a->priority());
        return $out;
    }

    /**
     * Universidad de modelos que comparten identidad Zigbee (mismo fabricante y
     * model_id). Sirve para saber si la identidad basta para distinguir.
     *
     * @param array{manufacturer:?string,model_id:?string,software_build_id:?string} $identity
     * @return list<RadarModel>
     */
    public function familyCandidates(array $identity): array
    {
        return $this->matches($identity);
    }

    /**
     * Elige el candidato más conservador: el que menos confía en la distancia.
     *
     * @param list<RadarModel> $models
     */
    public function mostConservative(array $models): ?RadarModel
    {
        if ($models === []) {
            return null;
        }
        $rank = [
            RadarModel::RELIABILITY_NONE => 0,
            RadarModel::RELIABILITY_SPARSE => 1,
            RadarModel::RELIABILITY_RELIABLE => 2,
        ];
        $best = null;
        $bestRank = null;
        foreach ($models as $model) {
            $value = $rank[$model->reliability()] ?? 0;
            if ($bestRank === null || $value < $bestRank) {
                $best = $model;
                $bestRank = $value;
            }
        }
        return $best;
    }

    /** @param array<string,list<RadarModel>> $candidates */
    public function mostConservativeOf(array $candidates): ?RadarModel
    {
        $all = [];
        foreach ($candidates as $list) {
            foreach ($list as $model) {
                $all[] = $model;
            }
        }
        return $this->mostConservative($all);
    }

    /**
     * Modelo con el que trabaja un dispositivo, a partir de su ficha.
     *
     * @param array<string,mixed> $meta devices.meta_json
     */
    public function forDeviceMeta(array $meta): RadarModel
    {
        $profile = $meta['radar_profile'] ?? null;
        if (is_array($profile) && is_string($profile['id'] ?? null)) {
            $model = $this->byId($profile['id']);
            if ($model !== null) {
                return $model;
            }
        }
        $modelId = $meta['model'] ?? null;
        if (is_string($modelId) && trim($modelId) !== '') {
            $normalize = static fn (string $v): string => strtolower(preg_replace('/[^A-Za-z0-9]/', '', $v) ?? '');
            $needle = $normalize($modelId);
            foreach ($this->models as $model) {
                if ($model->family() === $modelId || $model->id === $modelId
                    || strcasecmp($model->family(), $modelId) === 0
                ) {
                    return $model;
                }
            }
            // `ZY-M100-S_2` o `WZ-M100 (Wenzhi)` contienen la familia.
            foreach ($this->models as $model) {
                $family = $normalize($model->family());
                if ($family !== '' && str_contains($needle, $family)) {
                    return $model;
                }
            }
        }
        return $this->defaultModel();
    }

    /** @param array<string,mixed> $meta devices.meta_json */
    public function traitsForDeviceMeta(array $meta): RadarTraits
    {
        return RadarTraits::fromModel($this->forDeviceMeta($meta));
    }

    /** @return array<string,mixed> resumen para el contrato */
    public function describe(RadarModel $model): array
    {
        return $model->toArray();
    }
}

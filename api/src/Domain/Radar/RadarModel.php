<?php
declare(strict_types=1);

namespace App\Domain\Radar;

use InvalidArgumentException;
use RuntimeException;

/**
 * RadarModel — F142.
 *
 * Describe un modelo/firmware de radar de presencia: cómo se llama cada campo
 * en Zigbee2MQTT, sus límites y rejilla, su configuración base y sus
 * peculiaridades.
 *
 * Es un ADAPTADOR: el resto del dominio solo ve `RadarTraits`, nunca el modelo.
 * Aquí no hay ninguna regla de detección; solo traducción de nombres, límites
 * y rasgos declarados.
 */
final class RadarModel
{
    public const RELIABILITY_RELIABLE = 'reliable';
    public const RELIABILITY_SPARSE = 'sparse';
    public const RELIABILITY_NONE = 'none';

    /** @param array<string,mixed> $data */
    private function __construct(public readonly string $id, private readonly array $data)
    {
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        $id = $data['id'] ?? null;
        if (!is_string($id) || preg_match('/^[a-z0-9][a-z0-9-]{1,40}$/', $id) !== 1) {
            throw new InvalidArgumentException('radar model id inválido');
        }
        foreach (['parameters', 'baseline', 'fields'] as $key) {
            if (!isset($data[$key]) || !is_array($data[$key])) {
                throw new InvalidArgumentException('radar model ' . $id . ': falta ' . $key);
            }
        }
        foreach ($data['parameters'] as $name => $cap) {
            if (!is_array($cap) || !isset($cap['min'], $cap['max'], $cap['step'])
                || !is_numeric($cap['min']) || !is_numeric($cap['max']) || !is_numeric($cap['step'])
            ) {
                throw new InvalidArgumentException('radar model ' . $id . ': parámetro inválido ' . (string) $name);
            }
        }
        $reliability = (string) ($data['distance']['reliability'] ?? self::RELIABILITY_NONE);
        if (!in_array($reliability, [self::RELIABILITY_RELIABLE, self::RELIABILITY_SPARSE, self::RELIABILITY_NONE], true)) {
            throw new InvalidArgumentException('radar model ' . $id . ': reliability inválida');
        }
        return new self($id, $data);
    }

    public function label(): string
    {
        return (string) ($this->data['label'] ?? $this->id);
    }

    public function family(): string
    {
        return (string) ($this->data['family'] ?? $this->id);
    }

    public function priority(): int
    {
        return (int) ($this->data['priority'] ?? 0);
    }

    public function converter(): ?string
    {
        $c = $this->data['converter'] ?? null;
        return is_string($c) && $c !== '' ? $c : null;
    }

    public function isGeneric(): bool
    {
        return ($this->data['identity'] ?? null) === null;
    }

    public function isVerified(): bool
    {
        return ($this->data['verified'] ?? true) !== false;
    }

    /** @return list<string> */
    public function quirks(): array
    {
        return array_values(array_filter((array) ($this->data['quirks'] ?? []), 'is_string'));
    }

    public function hasQuirk(string $quirk): bool
    {
        return in_array($quirk, $this->quirks(), true);
    }

    /**
     * Identidad publicada por Zigbee2MQTT.
     *
     * @return array{manufacturers:list<string>,model_ids:list<string>,software_build_ids:list<string>|null}|null
     */
    public function identity(): ?array
    {
        $identity = $this->data['identity'] ?? null;
        if (!is_array($identity)) {
            return null;
        }
        $build = $identity['software_build_ids'] ?? null;
        return [
            'manufacturers' => array_values(array_map('strval', (array) ($identity['manufacturers'] ?? []))),
            'model_ids' => array_values(array_map('strval', (array) ($identity['model_ids'] ?? []))),
            'software_build_ids' => is_array($build) ? array_values(array_map('strval', $build)) : null,
        ];
    }

    /**
     * F142: ¿esta identidad corresponde a este modelo? Sin build declarado, la
     * identidad depende solo de fabricante y model_id.
     *
     * @param array{manufacturer:?string,model_id:?string,software_build_id:?string} $identity
     */
    public function matchesIdentity(array $identity): bool
    {
        $own = $this->identity();
        if ($own === null) {
            return false;
        }
        $manufacturer = trim((string) ($identity['manufacturer'] ?? ''));
        $modelId = trim((string) ($identity['model_id'] ?? ''));
        if ($manufacturer === '' || $modelId === '') {
            return false;
        }
        if (!in_array($manufacturer, $own['manufacturers'], true)) {
            return false;
        }
        if (!in_array($modelId, $own['model_ids'], true)) {
            return false;
        }
        if ($own['software_build_ids'] === null || $own['software_build_ids'] === []) {
            return true;
        }
        $build = trim((string) ($identity['software_build_id'] ?? ''));
        foreach ($own['software_build_ids'] as $pattern) {
            if ($pattern !== '' && $build !== '' && fnmatch($pattern, $build)) {
                return true;
            }
        }
        return false;
    }

    /** @return array<string,array{canonical:string,write:bool,extra?:bool}> */
    public function fields(): array
    {
        $out = [];
        foreach ($this->data['fields'] as $vendor => $spec) {
            if (!is_string($vendor) || !is_array($spec)) {
                continue;
            }
            $canonical = $spec['canonical'] ?? $vendor;
            if (!is_string($canonical) || $canonical === '') {
                continue;
            }
            $out[$vendor] = [
                'canonical' => $canonical,
                'write' => ($spec['write'] ?? false) === true,
                'extra' => ($spec['extra'] ?? false) === true,
            ];
        }
        return $out;
    }

    /** Claves del fabricante que se escriben en el dispositivo. @return list<string> */
    public function writableFields(): array
    {
        $out = [];
        foreach ($this->fields() as $vendor => $spec) {
            if ($spec['write']) {
                $out[] = $vendor;
            }
        }
        return $out;
    }

    /** Claves del sistema que el calibrador puede escribir. @return list<string> */
    public function writableCanonical(): array
    {
        $out = [];
        foreach ($this->fields() as $spec) {
            if ($spec['write'] && !$spec['extra'] && !in_array($spec['canonical'], $out, true)) {
                $out[] = $spec['canonical'];
            }
        }
        return $out;
    }

    /** Traduce un nombre del fabricante a su nombre del sistema. */
    public function canonicalName(string $vendor): ?string
    {
        $fields = $this->fields();
        return isset($fields[$vendor]) ? $fields[$vendor]['canonical'] : null;
    }

    /**
     * Traduce las claves del sistema a las del fabricante (para publicar).
     * Las claves que no son campos del modelo se descartan.
     *
     * @param array<string,int|float> $commands
     * @return array<string,int|float>
     */
    public function toDevicePayload(array $commands): array
    {
        $byCanonical = [];
        foreach ($this->fields() as $vendor => $spec) {
            if ($spec['write'] && !isset($byCanonical[$spec['canonical']])) {
                $byCanonical[$spec['canonical']] = $vendor;
            }
        }
        $out = [];
        foreach ($commands as $canonical => $value) {
            if (!isset($byCanonical[$canonical])) {
                continue;
            }
            $out[$byCanonical[$canonical]] = $canonical === 'radar_sensitivity' || $canonical === 'interval_time'
                ? (int) $value
                : (float) $value;
        }
        return $out;
    }

    /** @return array<string,array{min:float,max:float,step:float,unit:?string}> */
    public function parameters(): array
    {
        $out = [];
        foreach ($this->data['parameters'] as $name => $cap) {
            if (!is_string($name)) {
                continue;
            }
            $out[$name] = [
                'min' => (float) $cap['min'],
                'max' => (float) $cap['max'],
                'step' => (float) $cap['step'],
                'unit' => isset($cap['unit']) && is_string($cap['unit']) ? $cap['unit'] : null,
            ];
        }
        return $out;
    }

    /** @return array<string,float> */
    public function baseline(): array
    {
        $out = [];
        foreach ($this->data['baseline'] as $key => $value) {
            if (is_numeric($value)) {
                $out[(string) $key] = (float) $value;
            }
        }
        return $out;
    }

    /** @return array<string,int|float> ajustes propios del modelo que el algoritmo no usa */
    public function extras(): array
    {
        $out = [];
        foreach ((array) ($this->data['extras'] ?? []) as $key => $value) {
            if (is_numeric($value)) {
                $out[(string) $key] = (float) $value;
            }
        }
        return $out;
    }

    /** @return array{presence_marker:bool,distance_marker:bool} */
    public function evidence(): array
    {
        return [
            'presence_marker' => ($this->data['evidence']['presence_marker'] ?? false) === true,
            'distance_marker' => ($this->data['evidence']['distance_marker'] ?? false) === true,
        ];
    }

    public function reliability(): string
    {
        return (string) ($this->data['distance']['reliability'] ?? self::RELIABILITY_NONE);
    }

    public function distanceToleranceM(): float
    {
        $value = $this->data['distance']['tolerance_m'] ?? null;
        return is_numeric($value) ? max(0.0, (float) $value) : 0.2;
    }

    public function distanceMaxAgeS(): float
    {
        $value = $this->data['distance']['max_age_s'] ?? null;
        return is_numeric($value) ? max(0.0, (float) $value) : 30.0;
    }

    /** @return array{enabled:bool,grace_s:float,max_range_m:float} */
    public function dp1Fallback(): array
    {
        $fallback = $this->data['distance']['dp1_fallback'] ?? [];
        return [
            'enabled' => ($fallback['enabled'] ?? false) === true,
            'grace_s' => is_numeric($fallback['grace_s'] ?? null) ? max(0.0, (float) $fallback['grace_s']) : 1.5,
            'max_range_m' => is_numeric($fallback['max_range_m'] ?? null) ? max(0.0, (float) $fallback['max_range_m']) : 3.0,
        ];
    }

    /**
     * F142.1: política de consistencia DP1/DP9 declarada por el modelo. Es
     * configuración, no código: un modelo nuevo no necesita tocar el dominio.
     *
     * @return array{enabled:bool,window_s:int,min_span_s:int,min_samples:int,outside_fraction:float,inside_grace_s:int,authority:string,median_samples:int,median_max_age_s:int}
     */
    public function distanceConsistency(): array
    {
        $block = $this->data['distance']['consistency'] ?? null;

        return RadarDistanceConsistencyPolicy::normalizeConfig(is_array($block) ? $block : null);
    }

    public function cadenceMs(): int
    {
        $value = $this->data['cadence_ms'] ?? null;
        return is_numeric($value) && (int) $value > 0 ? (int) $value : 1500;
    }

    public function frameStaleS(): float
    {
        $value = $this->data['frame_stale_s'] ?? null;
        return is_numeric($value) && (float) $value > 0 ? (float) $value : 30.0;
    }

    /**
     * Ajusta un valor a la rejilla real del modelo.
     */
    public function snap(string $parameter, float $value): float
    {
        $cap = $this->parameters()[$parameter] ?? null;
        if ($cap === null) {
            throw new RuntimeException('parámetro desconocido: ' . $parameter);
        }
        $min = $cap['min'];
        $max = $cap['max'];
        $step = max(0.000001, $cap['step']);
        $value = max($min, min($max, $value));
        $steps = round(($value - $min) / $step);
        return round($min + $steps * $step, 3);
    }

    /**
     * Valida y normaliza comandos escritos en nombres del sistema.
     *
     * @param array<string,mixed> $input
     * @return array<string,int|float>
     */
    public function normalizeCommands(array $input): array
    {
        $out = [];
        $params = $this->parameters();
        foreach ($this->writableCanonical() as $name) {
            if (!array_key_exists($name, $input) || $input[$name] === null || $input[$name] === '') {
                continue;
            }
            if (!is_numeric($input[$name])) {
                throw new RuntimeException('invalid_' . $name);
            }
            $value = $this->snap($name, (float) $input[$name]);
            // Entero solo para parámetros con rejilla entera (sensibilidad,
            // interval_time); fading y retardo son reales.
            $whole = in_array($name, ['radar_sensitivity', 'interval_time'], true);
            $out[$name] = $whole ? (int) $value : $value;
        }
        foreach ($this->extras() as $name => $value) {
            if (array_key_exists($name, $input) && is_numeric($input[$name])) {
                $out[$name] = $this->snap($name, (float) $input[$name]);
            } elseif (!array_key_exists($name, $out)) {
                $out[$name] = $value;
            }
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $settings
     */
    public function settingsProblem(array $settings): ?string
    {
        $max = $settings['maximum_range'] ?? null;
        $min = $settings['minimum_range'] ?? null;
        $sens = $settings['radar_sensitivity'] ?? null;
        if (!is_numeric($max) || !is_numeric($min) || !is_numeric($sens)) {
            return 'settings_missing';
        }
        $cap = $this->parameters();
        $max = (float) $max;
        $min = (float) $min;
        $sens = (float) $sens;
        if ($max < $cap['maximum_range']['min'] || $max > $cap['maximum_range']['max']) {
            return 'maximum_range_out_of_bounds';
        }
        if ($min < $cap['minimum_range']['min'] || $min > $cap['minimum_range']['max']) {
            return 'minimum_range_out_of_bounds';
        }
        if ($min > $max) {
            return 'minimum_greater_than_maximum';
        }
        if ($sens < $cap['radar_sensitivity']['min'] || $sens > $cap['radar_sensitivity']['max']) {
            return 'sensitivity_out_of_bounds';
        }
        return null;
    }

    /** @param array<string,mixed> $settings */
    public function isValidSettings(array $settings): bool
    {
        return $this->settingsProblem($settings) === null;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label(),
            'family' => $this->family(),
            'verified' => $this->isVerified(),
            'converter' => $this->converter(),
            'parameters' => $this->parameters(),
            'baseline' => $this->baseline(),
            'extras' => $this->extras(),
            'evidence' => $this->evidence(),
            'distance' => [
                'reliability' => $this->reliability(),
                'tolerance_m' => $this->distanceToleranceM(),
                'max_age_s' => $this->distanceMaxAgeS(),
                'dp1_fallback' => $this->dp1Fallback(),
                'consistency' => $this->distanceConsistency(),
            ],
            'cadence_ms' => $this->cadenceMs(),
            'frame_stale_s' => $this->frameStaleS(),
            'quirks' => $this->quirks(),
        ];
    }
}

<?php
declare(strict_types=1);

namespace App\Infrastructure\Zigbee;

use App\Support\Config;

/**
 * AntennaRuntimeConfig — F147.
 *
 * Registro runtime de antenas generado desde la base de datos. Es la fuente
 * que usan la ingesta, el health y el estado de integración para resolver el
 * broker, el mapa y el spool de cada antena sin depender de `dev`/`prod`.
 *
 * - Las dos antenas existentes se registran con sus ficheros y unidades
 *   actuales; no cambia nada en caliente.
 * - Las antenas nuevas usan su propio `pipeline_profile`.
 * - Si el fichero no existe, los consumidores conservan el comportamiento
 *   anterior (fallback a `.env` + `dev`), así que un despliegue sin seed no
 *   rompe la ingesta.
 */
final class AntennaRuntimeConfig
{
    public const FILE_ENV = 'ZIGBEE_ANTENNAS_RUNTIME_FILE';
    public const DEFAULT_FILE = '/etc/cerraduras/zigbee-antennas.json';

    private string $path;

    public function __construct(?string $path = null)
    {
        $configured = $path ?? (string) (Config::get(self::FILE_ENV, '') ?? '');
        $this->path = $configured !== '' ? $configured : self::DEFAULT_FILE;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return array<string,array<string,mixed>> perfiles por `pipeline_profile`
     */
    public function all(): array
    {
        $raw = $this->read();
        if ($raw === null) {
            return [];
        }
        $antennas = $raw['antennas'] ?? null;
        if (!is_array($antennas)) {
            return [];
        }
        $out = [];
        foreach ($antennas as $profile => $entry) {
            if (!is_string($profile) || $profile === '' || !is_array($entry)) {
                continue;
            }
            $out[strtolower($profile)] = $entry + ['profile' => strtolower($profile)];
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public function forProfile(?string $profile): ?array
    {
        $name = strtolower(trim((string) $profile));
        if ($name === '' || $name === 'default') {
            $name = 'prod';
        }
        return $this->all()[$name] ?? null;
    }

    public function topicPrefix(?string $profile): string
    {
        $entry = $this->forProfile($profile);
        $prefix = is_array($entry) ? ($entry['topic_prefix'] ?? null) : null;
        if (is_string($prefix) && trim($prefix) !== '') {
            return trim($prefix);
        }
        return 'zigbee2mqtt';
    }

    /**
     * Perfil efectivo para un dispositivo: `meta.mqtt_profile` o `prod`.
     *
     * @param array<string,mixed> $meta
     */
    public static function profileForMeta(array $meta): string
    {
        $value = $meta['mqtt_profile'] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return 'prod';
        }
        return strtolower(trim($value));
    }

    /**
     * Construye el documento runtime desde filas/objetos de antena.
     *
     * @param iterable<array<string,mixed>|object> $antennas
     * @return array<string,mixed>
     */
    public static function build(iterable $antennas): array
    {
        $profiles = [];
        foreach ($antennas as $antenna) {
            $data = is_object($antenna) && method_exists($antenna, 'runtimeArray')
                ? $antenna->runtimeArray()
                : (array) $antenna;
            $profile = strtolower(trim((string) ($data['pipeline_profile'] ?? $data['code'] ?? '')));
            if ($profile === '') {
                continue;
            }
            $entry = $data;
            unset($entry['pipeline_profile']);
            $profiles[$profile] = $entry + ['profile' => $profile];
        }
        ksort($profiles);
        return ['version' => 1, 'antennas' => $profiles];
    }

    /**
     * Escribe el registro runtime con copia de seguridad y rename atómico.
     *
     * @param array<string,mixed> $document
     */
    public function write(array $document): ?string
    {
        $dir = dirname($this->path);
        if (!is_dir($dir)) {
            throw new \RuntimeException('directorio runtime inexistente: ' . $dir);
        }
        $backup = null;
        if (is_file($this->path)) {
            $backup = $this->path . '.bak-' . gmdate('Ymd\THis\Z');
            if (!@copy($this->path, $backup)) {
                throw new \RuntimeException('no se pudo copiar el runtime: ' . $backup);
            }
        }
        $json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new \RuntimeException('no se pudo serializar el runtime');
        }
        $tmp = $this->path . '.tmp-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new \RuntimeException('no se pudo escribir el runtime temporal');
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $this->path)) {
            @unlink($tmp);
            throw new \RuntimeException('no se pudo publicar el runtime');
        }
        return $backup;
    }

    /** @return array<string,mixed>|null */
    private function read(): ?array
    {
        if (!is_file($this->path)) {
            return null;
        }
        $raw = @file_get_contents($this->path);
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }
}

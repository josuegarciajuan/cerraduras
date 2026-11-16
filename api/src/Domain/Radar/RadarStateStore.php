<?php
declare(strict_types=1);

namespace App\Domain\Radar;

use PDO;

/**
 * RadarStateStore — F139.
 *
 * Estado acotado y compartido del radar por dispositivo.
 *
 * Requisitos que resuelve:
 *   - una sola interpretación para todos los consumidores;
 *   - sin escrituras continuas en BD (el estado vive en un fichero atómico y la
 *     BD solo se toca en cambios reales);
 *   - reconstruible: el buffer y la configuración se persisten, de modo que un
 *     reinicio no inventa presencia ni salud;
 *   - protegido frente a tramas antiguas (se ignora un evento anterior al
 *     último aplicado).
 *
 * El fichero es la fuente de verdad operativa; la BD guarda la proyección de
 * cambios (ocupación y evidencia) en el flujo normal.
 */
final class RadarStateStore
{
    private const VERSION = 1;

    public function __construct(private string $baseDir)
    {
    }

    public static function defaultDir(): string
    {
        $configured = \App\Support\Config::get('RADAR_STATE_DIR');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }
        return dirname(__DIR__, 3) . '/run/radar-state';
    }

    /** @return array<string,mixed>|null */
    public function load(int $deviceId): ?array
    {
        $file = $this->path($deviceId);
        if (!is_file($file)) {
            return null;
        }
        $fd = @fopen($file, 'rb');
        if ($fd === false) {
            return null;
        }
        try {
            @flock($fd, LOCK_SH);
            $raw = stream_get_contents($fd);
        } finally {
            @flock($fd, LOCK_UN);
            fclose($fd);
        }
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /** @param array<string,mixed> $state */
    public function save(int $deviceId, array $state): void
    {
        if (!is_dir($this->baseDir) && !@mkdir($this->baseDir, 0775, true) && !is_dir($this->baseDir)) {
            throw new \RuntimeException('no se pudo crear el directorio de estado del radar');
        }
        $state['version'] = self::VERSION;
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new \RuntimeException('estado de radar no serializable');
        }
        $file = $this->path($deviceId);
        $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
        $fd = @fopen($tmp, 'c+b');
        if ($fd === false) {
            throw new \RuntimeException('no se pudo abrir el estado temporal del radar');
        }
        try {
            @flock($fd, LOCK_EX);
            ftruncate($fd, 0);
            rewind($fd);
            fwrite($fd, $json . "\n");
            fflush($fd);
        } finally {
            @flock($fd, LOCK_UN);
            fclose($fd);
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException('no se pudo publicar el estado del radar');
        }
        @chmod($file, 0640);
    }

    /**
     * Aplica una trama al estado del dispositivo y devuelve la evaluación.
     *
     * @param array<string,mixed>|null $meta
     * @param array<string,mixed> $context
     */
    public function ingest(
        int $deviceId,
        int $roomId,
        string $value,
        ?array $meta,
        int $atMs,
        array $context = []
    ): RadarAssessment {
        $state = $this->load($deviceId) ?? [];
        $profileData = is_array($state['profile'] ?? null) ? $state['profile'] : [];
        $settings = is_array($meta['settings'] ?? null) ? $meta['settings'] : [];
        if ($settings !== []) {
            // La configuración que llega en la trama manda: su huella identifica
            // la evidencia y separa la de otro perfil.
            $profile = RadarProfile::fromSettings($settings);
        } elseif ($profileData !== []) {
            $profile = RadarProfile::fromSettings(
                $profileData,
                isset($state['profile']['config_key']) ? (string) $state['profile']['config_key'] : null
            );
        } else {
            $profile = RadarProfile::fromSettings([]);
        }

        $buffer = isset($state['buffer']) && is_array($state['buffer'])
            ? RadarEvidenceBuffer::fromArray($state['buffer'])
            : new RadarEvidenceBuffer();

        $lastPresenceMarker = isset($state['marker_presence']) ? (string) $state['marker_presence'] : null;
        $lastDistanceMarker = isset($state['marker_distance']) ? (string) $state['marker_distance'] : null;
        $lastConfigKey = isset($state['profile']['config_key']) ? (string) $state['profile']['config_key'] : null;

        $events = RadarFrameInterpreter::interpret(
            $value,
            $meta,
            $atMs,
            $lastPresenceMarker,
            $lastDistanceMarker,
            $lastConfigKey
        );

        foreach ($events as $event) {
            $buffer->apply($event, $profile);
        }

        $state['device_id'] = $deviceId;
        $state['room_id'] = $roomId;
        $state['last_frame_at'] = $atMs;
        $state['marker_presence'] = self::marker($meta['presence_report'] ?? null) ?? $lastPresenceMarker;
        $state['marker_distance'] = self::marker($meta['distance_report'] ?? null) ?? $lastDistanceMarker;
        $state['profile'] = $profile->toArray();
        $state['buffer'] = $buffer->toArray();

        $assessment = RadarPresenceAssessor::assess($buffer, $profile, $atMs, $context);
        $state['assessment'] = $assessment->toArray($atMs);

        $this->save($deviceId, $state);
        return $assessment;
    }

    /** @param array<string,mixed>|null $context */
    public function assess(int $deviceId, int $nowMs, array $context = []): ?RadarAssessment
    {
        $state = $this->load($deviceId);
        if ($state === null) {
            return null;
        }
        $buffer = is_array($state['buffer'] ?? null)
            ? RadarEvidenceBuffer::fromArray($state['buffer']) : new RadarEvidenceBuffer();
        $profileData = is_array($state['profile'] ?? null) ? $state['profile'] : [];
        $profile = RadarProfile::fromSettings($profileData);
        return RadarPresenceAssessor::assess($buffer, $profile, $nowMs, $context);
    }

    /** @param mixed $report */
    private static function marker($report): ?string
    {
        if (!is_array($report)) {
            return null;
        }
        $marker = $report['marker'] ?? null;
        return is_string($marker) && $marker !== '' ? $marker : null;
    }

    private function path(int $deviceId): string
    {
        return rtrim($this->baseDir, '/') . '/device-' . $deviceId . '.json';
    }
}

<?php
declare(strict_types=1);

namespace App\Domain\Radar;

/**
 * RadarStateStore — F139/F139.1.
 *
 * Estado acotado y compartido del radar por dispositivo. Es la autoridad de
 * señal y salud para las salas F139.1:
 *
 *   - una sola interpretación para todos los consumidores;
 *   - sin escrituras continuas en BD (el estado vive en un fichero atómico);
 *   - reconstruible tras reinicio (buffer, perfil y marcadores persistidos);
 *   - monotónico: una trama anterior al último evento no altera la evidencia;
 *   - concurrente: leer-modificar-escribir bajo un lock estable por dispositivo.
 *
 * Dos relojes separados: `event_at_ms` ordena la evidencia y `received_at_ms`
 * determina la salud. Una república cacheada recibida ahora mantiene el sensor
 * vivo sin crear evidencia nueva.
 */
final class RadarStateStore
{
    /**
     * F142.1: v3 añade el esquema de huella y la migración de configuraciones
     * SHA-1 antiguas. Un snapshot v2 se migra en lectura sin perder presencia.
     */
    public const VERSION = 3;

    private string $baseDir;

    public function __construct(string $baseDir)
    {
        $this->baseDir = self::resolveDir($baseDir);
    }

    public static function defaultDir(): string
    {
        $configured = \App\Support\Config::get('RADAR_STATE_DIR');
        if (is_string($configured) && $configured !== '') {
            return self::resolveDir($configured);
        }
        return dirname(__DIR__, 3) . '/run/radar-state';
    }

    /** Un valor relativo se resuelve contra `api/`, nunca contra el cwd. */
    public static function resolveDir(string $dir): string
    {
        $dir = trim($dir);
        if ($dir === '') {
            return dirname(__DIR__, 3) . '/run/radar-state';
        }
        if ($dir[0] === '/') {
            return rtrim($dir, '/');
        }
        return dirname(__DIR__, 3) . '/' . trim($dir, '/');
    }

    /** @return array<string,mixed>|null */
    public function load(int $deviceId): ?array
    {
        $file = $this->path($deviceId);
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /** @param array<string,mixed> $state */
    public function save(int $deviceId, array $state): void
    {
        $this->ensureDir();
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
            ftruncate($fd, 0);
            rewind($fd);
            fwrite($fd, $json . "\n");
            fflush($fd);
        } finally {
            fclose($fd);
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException('no se pudo publicar el estado del radar');
        }
        @chmod($file, 0640);
    }

    /**
     * Aplica una trama al estado del dispositivo y devuelve la actualización.
     *
     * @param array<string,mixed>|null $meta
     * @param array<string,mixed> $context
     */
    public function ingest(
        int $deviceId,
        int $roomId,
        string $value,
        ?array $meta,
        int $eventAtMs,
        ?int $receivedAtMs = null,
        array $context = []
    ): RadarStateUpdate {
        $meta ??= [];
        $receivedAtMs ??= (int) round(microtime(true) * 1000);
        $lock = $this->lock($deviceId);
        try {
            $state = $this->normalize($this->load($deviceId) ?? [], $deviceId, $roomId);
            $lastEventAt = (int) ($state['last_event_at_ms'] ?? 0);

            $settings = is_array($meta['settings'] ?? null) ? $meta['settings'] : [];
            $incomingConfig = $settings !== [] ? RadarConfigurationFingerprint::fromSettings($settings) : null;
            $profileData = is_array($state['profile'] ?? null) ? $state['profile'] : [];
            $currentConfig = isset($profileData['config_key']) && is_string($profileData['config_key'])
                ? $profileData['config_key'] : null;

            // F142.1: rasgos del modelo (política DP1/DP9 y tolerancia). Los
            // aporta la identificación; si no vienen, se conservan los últimos.
            $traits = is_array($context['traits'] ?? null)
                ? $context['traits']
                : (is_array($state['traits'] ?? null) ? $state['traits'] : null);

            // Configuración: la de la trama manda; si no viene, se conserva la
            // última conocida. El cambio de perfil NO borra la presencia.
            $profile = $settings !== []
                ? RadarProfile::fromSettings($settings, $incomingConfig, $traits)
                : ($profileData !== [] ? RadarProfile::fromSettings($profileData, $currentConfig, $traits) : RadarProfile::fromSettings([], null, $traits));

            $presenceMarker = self::marker($meta['presence_report'] ?? null);
            $distanceMarker = self::marker($meta['distance_report'] ?? null);

            // Una trama anterior al último evento no puede reescribir nada.
            if ($eventAtMs > 0 && $lastEventAt > 0 && $eventAtMs < $lastEventAt) {
                return $this->update(
                    $state,
                    $deviceId,
                    $profile,
                    false,
                    false,
                    false,
                    RadarStateUpdate::REASON_STALE
                );
            }

            $material = $this->hasMaterial(
                $meta,
                $value,
                $presenceMarker,
                $distanceMarker,
                $incomingConfig,
                $currentConfig,
                isset($state['markers']['presence']) ? (string) $state['markers']['presence'] : null,
                isset($state['markers']['distance']) ? (string) $state['markers']['distance'] : null,
                isset($state['last_presence_value']) ? (string) $state['last_presence_value'] : null,
                isset($state['last_distance_m']) ? (float) $state['last_distance_m'] : null
            );
            $duplicate = !$material
                && $eventAtMs === $lastEventAt
                && $presenceMarker === ($state['markers']['presence'] ?? null)
                && $distanceMarker === ($state['markers']['distance'] ?? null);

            $buffer = isset($state['buffer']) && is_array($state['buffer'])
                ? RadarEvidenceBuffer::fromArray($state['buffer'])
                : new RadarEvidenceBuffer();

            if (!$duplicate) {
                $events = RadarFrameInterpreter::interpret(
                    $value,
                    $meta,
                    $eventAtMs,
                    isset($state['markers']['presence']) ? (string) $state['markers']['presence'] : null,
                    isset($state['markers']['distance']) ? (string) $state['markers']['distance'] : null,
                    $currentConfig
                );
                foreach ($events as $event) {
                    $buffer->apply($event, $profile);
                }
            }

            $state['device_id'] = $deviceId;
            $state['room_id'] = $roomId;
            $state['last_event_at_ms'] = max($lastEventAt, $eventAtMs);
            $state['last_received_at_ms'] = $receivedAtMs;
            $state['last_frame_id'] = self::frameId($value, $presenceMarker, $distanceMarker, $eventAtMs);
            $state['markers'] = [
                'presence' => $presenceMarker ?? ($state['markers']['presence'] ?? null),
                'distance' => $distanceMarker ?? ($state['markers']['distance'] ?? null),
            ];
            $state['last_presence_value'] = strtoupper($value);
            $distanceValue = is_array($meta['distance_report'] ?? null)
                && is_numeric($meta['distance_report']['distance_m'] ?? null)
                ? (float) $meta['distance_report']['distance_m'] : null;
            if ($distanceValue !== null && $distanceValue > 0) {
                $state['last_distance_m'] = $distanceValue;
                $state['last_distance_at_ms'] = $eventAtMs;
            }
            $state['profile'] = $profile->toArray();
            $state['buffer'] = $buffer->toArray();
            // F142.1: los rasgos se persisten para que `assess()` y
            // `bufferView()` evalúen la misma política que la ingesta.
            $state['traits'] = $traits;
            $state['config_key_scheme'] = RadarConfigurationFingerprint::scheme($profile->configKey);
            if ($material && $eventAtMs > 0) {
                $state['last_material_at_ms'] = $eventAtMs;
            }

            $diagnostics = is_array($state['diagnostics'] ?? null) ? $state['diagnostics'] : [];
            if ($duplicate) {
                $diagnostics['duplicate_frames'] = (int) ($diagnostics['duplicate_frames'] ?? 0) + 1;
            }
            $state['diagnostics'] = $diagnostics;

            $reason = $duplicate
                ? RadarStateUpdate::REASON_DUPLICATE
                : ($material ? RadarStateUpdate::REASON_APPLIED : RadarStateUpdate::REASON_CACHED);

            return $this->update(
                $state,
                $deviceId,
                $profile,
                true,
                $material,
                !$duplicate,
                $reason
            );
        } finally {
            $this->unlock($lock);
        }
    }

    /** @param array<string,mixed>|null $context */
    public function assess(int $deviceId, int $nowMs, array $context = []): ?RadarAssessment
    {
        $state = $this->load($deviceId);
        if ($state === null) {
            return null;
        }
        $state = $this->normalize($state, $deviceId, 0);
        $buffer = is_array($state['buffer'] ?? null)
            ? RadarEvidenceBuffer::fromArray($state['buffer']) : new RadarEvidenceBuffer();
        $profileData = is_array($state['profile'] ?? null) ? $state['profile'] : [];
        $storedKey = isset($profileData['config_key']) && RadarConfigurationFingerprint::isCanonical($profileData['config_key'])
            ? (string) $profileData['config_key'] : null;
        $profile = RadarProfile::fromSettings($profileData, $storedKey);
        $lastReceived = isset($state['last_received_at_ms']) ? (int) $state['last_received_at_ms'] : null;
        $traits = is_array($state['traits'] ?? null) ? $state['traits'] : null;
        $roomId = (int) ($state['room_id'] ?? 0);

        return RadarPresenceAssessor::assess($buffer, $profile, $nowMs, $context, $lastReceived, $traits, $roomId)
            ?->withRevision((int) ($state['revision'] ?? 0), $nowMs);
    }

    /**
     * F140: vista del buffer de detección para Radar Studio. Reutiliza el
     * estado y el assessor; no persiste nada ni escribe BD.
     *
     * @return array<string,mixed>|null
     */
    public function bufferView(int $deviceId, int $nowMs, int $historySeconds = 60): ?array
    {
        $state = $this->load($deviceId);
        if ($state === null) {
            return null;
        }
        $state = $this->normalize($state, $deviceId, 0);
        $buffer = isset($state['buffer']) && is_array($state['buffer'])
            ? RadarEvidenceBuffer::fromArray($state['buffer'])
            : new RadarEvidenceBuffer();
        $profileData = is_array($state['profile'] ?? null) ? $state['profile'] : [];
        // La clave de configuración se conserva tal cual se guardó: recalcularla
        // desde el perfil serializado daría otra huella (faltan sensibilidad y
        // retardo) y descartaría todas las DP9 por "otra configuración".
        // F142.1: solo una huella canónica (SHA-256) puede filtrar evidencia;
        // una clave legada (SHA-1) deja el buffer sin DP9 hasta la trama nueva.
        $storedKey = isset($profileData['config_key']) && RadarConfigurationFingerprint::isCanonical($profileData['config_key'])
            ? (string) $profileData['config_key'] : null;
        $profile = RadarProfile::fromSettings($profileData, $storedKey);
        $lastReceived = isset($state['last_received_at_ms']) ? (int) $state['last_received_at_ms'] : null;
        $traits = is_array($state['traits'] ?? null) ? $state['traits'] : null;
        $roomId = (int) ($state['room_id'] ?? 0);
        $assessment = RadarPresenceAssessor::assess($buffer, $profile, $nowMs, [], $lastReceived, $traits, $roomId);

        return RadarBufferView::build($buffer, $profile, $assessment, $nowMs, $historySeconds);
    }

    /** @return array<string,mixed>|null */
    public function snapshot(int $deviceId): ?array
    {
        $state = $this->load($deviceId);
        return $state === null ? null : $this->normalize($state, $deviceId, 0);
    }

    /**
     * Cálculo + persistencia de una actualización. Se ejecuta siempre bajo lock.
     *
     * @param array<string,mixed> $state
     */
    private function update(
        array $state,
        int $deviceId,
        RadarProfile $profile,
        bool $accepted,
        bool $material,
        bool $refreshesHealth,
        string $reason
    ): RadarStateUpdate {
        $lastReceived = isset($state['last_received_at_ms']) ? (int) $state['last_received_at_ms'] : null;
        $assessAt = (int) ($state['last_event_at_ms'] ?? 0);
        if ($assessAt <= 0) {
            $assessAt = $lastReceived ?? (int) round(microtime(true) * 1000);
        }

        $buffer = isset($state['buffer']) && is_array($state['buffer'])
            ? RadarEvidenceBuffer::fromArray($state['buffer'])
            : new RadarEvidenceBuffer();

        $previous = (int) ($state['revision'] ?? 0);
        $revision = $previous;
        // La revisión marca CAMBIOS DE EVIDENCIA, no cada latido: así el SSE no
        // empuja un estado por cada república de ~1,6 s. La frescura se evalúa
        // al leer y su cruce se incluye aparte en el fingerprint.
        if ($accepted && $material) {
            $revision = $previous + 1;
            $state['revision'] = $revision;
        }

        $assessment = RadarPresenceAssessor::assess(
            $buffer,
            $profile,
            $assessAt,
            [],
            $lastReceived,
            is_array($state['traits'] ?? null) ? $state['traits'] : null,
            (int) ($state['room_id'] ?? 0)
        )?->withRevision($revision, $assessAt);
        if ($assessment === null) {
            $assessment = new RadarAssessment(
                RadarAssessment::LEVEL_UNKNOWN,
                RadarProfile::ZONE_UNKNOWN,
                0.0,
                0,
                0,
                null,
                $lastReceived,
                StandardRadarHealth::UNAVAILABLE,
                null,
                $profile->configKey,
                $assessAt,
                ['unsupported_snapshot'],
                $profile->toArray(),
                $revision
            );
        }

        $state['assessment'] = $assessment->toArray($assessAt);
        $diagnostics = is_array($state['diagnostics'] ?? null) ? $state['diagnostics'] : [];
        $diagnostics['last_store_reason'] = $reason;
        $state['diagnostics'] = $diagnostics;

        $this->save($deviceId, $state);

        return new RadarStateUpdate($assessment, $revision, $accepted, $material, $refreshesHealth, $reason);
    }

    /** @param array<string,mixed> $meta */
    private function hasMaterial(
        array $meta,
        string $value,
        ?string $presenceMarker,
        ?string $distanceMarker,
        ?string $incomingConfig,
        ?string $currentConfig,
        ?string $lastPresenceMarker = null,
        ?string $lastDistanceMarker = null,
        ?string $lastPresenceValue = null,
        ?float $lastDistanceM = null
    ): bool {
        // Un cambio de configuración es material siempre: la evidencia de
        // distancia cambia de significado.
        if ($incomingConfig !== null && $incomingConfig !== $currentConfig) {
            return true;
        }

        // DP1: el radar reenvía su estado con un contador nuevo cada ~1,6 s.
        // Solo es material si el VALOR cambia (PRESENT↔ABSENT); si no, es un
        // latido y no debe escribir en BD ni mover la revisión.
        $presenceMarkerNew = $presenceMarker !== null && $presenceMarker !== ($lastPresenceMarker ?? null);
        $presenceValue = strtoupper(trim($value));
        if ($presenceMarkerNew && $presenceValue !== ($lastPresenceValue ?? '')) {
            return true;
        }
        if (($meta['presence_report']['is_new'] ?? null) === true
            && $presenceValue !== ($lastPresenceValue ?? '')
        ) {
            return true;
        }

        // DP9: el radar publica 0.000 con contador nuevo en cada latido. Una
        // distancia 0 no es una medición (F110) y no debe considerarse hecho.
        $distanceReport = is_array($meta['distance_report'] ?? null) ? $meta['distance_report'] : null;
        $distanceValue = $distanceReport !== null && is_numeric($distanceReport['distance_m'] ?? null)
            ? (float) $distanceReport['distance_m'] : null;
        if ($distanceValue !== null && $distanceValue > 0) {
            $distanceMarkerNew = $distanceMarker !== null && $distanceMarker !== ($lastDistanceMarker ?? null);
            $distanceNew = ($distanceReport['is_new'] ?? null) === true;
            if ($distanceMarkerNew || $distanceNew) {
                // Solo cuenta si aporta una medición distinta (>=5 cm).
                if ($lastDistanceM === null || abs($distanceValue - $lastDistanceM) >= 0.05) {
                    return true;
                }
            }
        }

        // Primera trama conocida: siempre es material.
        return $lastPresenceMarker === null && $lastDistanceMarker === null && $presenceMarker === null && $distanceMarker === null;
    }

    /**
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function normalize(array $state, int $deviceId, int $roomId): array
    {
        $version = (int) ($state['version'] ?? 1);
        $normalized = $state;
        if ($version < self::VERSION) {
            $normalized['version'] = self::VERSION;
        }
        $normalized['device_id'] = (int) ($normalized['device_id'] ?? $deviceId);
        if ($roomId > 0) {
            $normalized['room_id'] = $roomId;
        }
        $normalized['revision'] = (int) ($normalized['revision'] ?? 0);
        $normalized['last_event_at_ms'] = (int) ($normalized['last_event_at_ms'] ?? ($normalized['last_frame_at'] ?? 0));
        if (!isset($normalized['last_received_at_ms'])) {
            $normalized['last_received_at_ms'] = $normalized['last_event_at_ms'] ?: null;
        }
        if (!isset($normalized['markers']) || !is_array($normalized['markers'])) {
            $normalized['markers'] = [
                'presence' => $normalized['marker_presence'] ?? null,
                'distance' => $normalized['marker_distance'] ?? null,
            ];
        }
        if (!isset($normalized['diagnostics']) || !is_array($normalized['diagnostics'])) {
            $normalized['diagnostics'] = [
                'ignored_stale_frames' => 0,
                'duplicate_frames' => 0,
                'last_store_reason' => null,
            ];
        }

        // F142.1: migración de huellas SHA-1 (32 car.) a SHA-256 (64 car.).
        // No se intenta reconstruir la clave nueva con datos incompletos: se
        // marca el esquema, se archiva la clave legada y se invalidan SOLO las
        // distancias. La presencia DP1, la salud, la revisión y los marcadores
        // se conservan intactos.
        $profile = is_array($normalized['profile'] ?? null) ? $normalized['profile'] : [];
        $key = isset($profile['config_key']) && is_string($profile['config_key']) ? $profile['config_key'] : null;
        $scheme = RadarConfigurationFingerprint::scheme($key);
        $normalized['config_key_scheme'] = $scheme;
        if ($scheme === RadarConfigurationFingerprint::SCHEME_LEGACY) {
            $diagnostics = is_array($normalized['diagnostics']) ? $normalized['diagnostics'] : [];
            if (!isset($diagnostics['legacy_config_key'])) {
                $diagnostics['legacy_config_key'] = $key;
                $diagnostics['config_key_migrated_at'] = gmdate('Y-m-d\TH:i:s\Z');
            }
            $diagnostics['config_key_migration'] = 'awaiting_fresh_settings';
            $normalized['diagnostics'] = $diagnostics;
            if (isset($normalized['buffer']) && is_array($normalized['buffer'])) {
                $normalized['buffer']['distances'] = [];
            }
        } elseif ($scheme === RadarConfigurationFingerprint::SCHEME) {
            $diagnostics = is_array($normalized['diagnostics']) ? $normalized['diagnostics'] : [];
            if (($diagnostics['config_key_migration'] ?? null) === 'awaiting_fresh_settings') {
                $diagnostics['config_key_migration'] = 'migrated_on_fresh_frame';
                $normalized['diagnostics'] = $diagnostics;
            }
        }

        return $normalized;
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

    private static function frameId(string $value, ?string $p, ?string $d, int $at): string
    {
        return substr(sha1($at . '|' . strtoupper($value) . '|' . ($p ?? '') . '|' . ($d ?? '')), 0, 24);
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->baseDir) && !@mkdir($this->baseDir, 0775, true) && !is_dir($this->baseDir)) {
            throw new \RuntimeException('no se pudo crear el directorio de estado del radar');
        }
    }

    /** @return resource */
    private function lock(int $deviceId)
    {
        $this->ensureDir();
        $file = $this->path($deviceId) . '.lock';
        $fd = @fopen($file, 'c+b');
        if ($fd === false) {
            throw new \RuntimeException('no se pudo abrir el lock del radar');
        }
        if (!flock($fd, LOCK_EX)) {
            fclose($fd);
            throw new \RuntimeException('no se pudo bloquear el radar');
        }
        return $fd;
    }

    /** @param resource $fd */
    private function unlock($fd): void
    {
        @flock($fd, LOCK_UN);
        @fclose($fd);
    }

    private function path(int $deviceId): string
    {
        return rtrim($this->baseDir, '/') . '/device-' . $deviceId . '.json';
    }
}

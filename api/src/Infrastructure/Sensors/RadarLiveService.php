<?php
declare(strict_types=1);

namespace App\Infrastructure\Sensors;

use App\Domain\Sensors\RadarDistanceReport;
use App\Domain\Sensors\RadarDistanceReportRepository;
use App\Domain\Sensors\RadarFreshness;
use App\Domain\Sensors\RadarLiveDistance;
use App\Infrastructure\Zigbee\RadarCalibrationConvergence;
use App\Infrastructure\Zigbee\ZigbeeRadarCalibrationService;
use PDO;
use RuntimeException;

/**
 * RadarLiveService — F125.1.5 / F125.1.6 / F125.1.7.
 *
 * Construye el payload ligero del canal en vivo de Radar Studio:
 * presencia cruda, frescura, salud, ajustes, movimiento/último eco, distancia
 * actual, puerta y modo de presencia. No incluye la serie de 60 s ni el
 * diagnóstico (eso lo aporta `/radar/scope` a 1,5 s).
 *
 * F125.1.7: la distancia del banner sale SOLO de `radar_distance_reports` (DP9
 * real, con marcador y hora propios). El `target_distance` del payload
 * combinado de Zigbee2MQTT puede ser un valor cacheado y nunca se usa aquí.
 */
final class RadarLiveService
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function payload(int $roomId): array
    {
        $ctx = new SensorContextBuilder($this->pdo);
        $devices = $ctx->devices($roomId);
        $device = $devices['presence'] ?? null;
        if ($device === null) {
            throw new RuntimeException('presence_device_missing');
        }

        $status = (new ZigbeeRadarCalibrationService($this->pdo))->status($roomId, $device);
        $settings = (array) ($status['settings'] ?? []);
        // F138: la señal cruda y su frescura salen de la misma vista que el
        // dashboard. No se reconstruye una presencia paralela desde settings.
        $presenceView = (new PresenceView($this->pdo))->build($roomId);
        $viewRaw = is_array($presenceView['raw'] ?? null) ? $presenceView['raw'] : [];
        $stale = (bool) ($viewRaw['stale'] ?? ($status['stale'] ?? true));
        $age = isset($viewRaw['age_seconds']) && is_numeric($viewRaw['age_seconds'])
            ? (int) $viewRaw['age_seconds'] : null;

        $state = strtoupper(trim((string) ($viewRaw['state'] ?? 'UNKNOWN')));
        if (!in_array($state, ['PRESENT', 'ABSENT'], true) || $stale) {
            $state = 'UNKNOWN';
        }

        $live = $ctx->live($roomId);
        $maxAge = isset($status['stale_seconds']) && is_numeric($status['stale_seconds'])
            ? max(5, min(300, (int) $status['stale_seconds']))
            : RadarFreshness::staleSeconds();

        // F125.1.7: la distancia NO sale de `settings.target_distance`. Ese campo
        // viaja en cada república de Zigbee2MQTT con el mismo marcador DP9, así
        // que emparejarlo con la edad del último DP1 presentaba ecos viejos como
        // actuales. La evidencia es la última fila DP9 del radar actual con su
        // propia hora, marcador y configuración.
        $configKey = RadarDistanceReport::configKey($settings);
        $since = gmdate('Y-m-d H:i:s', time() - $maxAge);
        $latestReport = (new RadarDistanceReportRepository($this->pdo))
            ->latestPositiveForDevice($roomId, (int) $device['id'], $since, $configKey);
        $distanceEvidence = RadarLiveDistance::evidence(
            $latestReport,
            $maxAge,
            gmdate('Y-m-d\TH:i:s.v\Z'),
            (int) $device['id'],
            $configKey
        );
        $distanceM = $distanceEvidence['fresh'] ? $distanceEvidence['distance_m'] : null;
        $distanceAge = $distanceEvidence['fresh'] ? $distanceEvidence['age_seconds'] : null;
        $distanceAt = $distanceEvidence['fresh'] ? $distanceEvidence['at'] : null;
        $distanceSource = $distanceEvidence['fresh'] ? $distanceEvidence['source'] : null;
        $motion = !$stale && $distanceM !== null;
        $series = $motion
            ? [['distance_m' => $distanceM, 'age_s' => $distanceAge]]
            : [];

        $calibration = RadarCalibrationConvergence::statusFor(
            is_array($device['meta'] ?? null) ? $device['meta'] : [],
            is_array($settings) ? $settings : []
        );
        $calibration['reported_invalid'] = (bool) ($status['reported_invalid'] ?? false);
        $calibration['reported_invalid_reason'] = $status['reported_invalid_reason'] ?? null;
        $calibration['latest_reported_settings'] = $status['latest_reported_settings'] ?? null;
        $calibration['reported_unstable'] = (bool) ($status['reported_unstable'] ?? false);
        $calibration['reported_variants'] = $status['reported_variants'] ?? [];

        // F130: decisión operativa y barrera de alcance del último frame. El
        // eco bruto sigue exponiéndose aparte; el cliente no debe rotular
        // "presencia confirmada" si el dominio no la aplicó.
        $decision = $ctx->presenceOutcome($roomId) ?? $this->latestRadarDecision($roomId);
        $rangeGate = is_array($decision['range_gate'] ?? null) ? $decision['range_gate'] : null;
        $decisionAge = $this->decisionAgeSeconds($decision);

        // F139: la salud y la señal se alinean con el estado único del radar.
        // Si el radar está vivo, el panel no puede decir «sin datos» solo
        // porque no haya una fila nueva en BD.
        // F139.1/RF-460: el bloque `radar` es la proyección común con /live y
        // SSE. Si la sala no tiene autoridad F139.1, se conserva el comportamiento
        // anterior y el bloque queda en null.
        $radarBlock = (new RadarSnapshotProjector($this->pdo))->forRoom($roomId);
        if ($radarBlock !== null) {
            $assessment = $radarBlock['assessment'];
            $state = RadarSnapshotProjector::legacyState((string) $radarBlock['level']);
            $age = $radarBlock['last_frame_age_seconds'];
            $stale = (bool) $radarBlock['stale'];
        } else {
            $assessment = $this->assessmentFor((int) $device['id'], $roomId);
        }

        return [
            'ok' => true,
            'room_id' => $roomId,
            'server_ts' => gmdate('Y-m-d\TH:i:s.v\Z'),
            'device' => [
                'id' => (int) $device['id'],
                'external_id' => (string) $device['external_id'],
                'label' => (string) ($device['label'] ?? ''),
                'health' => (string) ($device['health'] ?? ''),
                'health_detail' => (string) ($device['health_detail'] ?? ''),
                'lqi' => $device['lqi'] ?? null,
                'battery_pct' => $device['battery_pct'] ?? null,
            ],
            'settings' => $settings,
            'raw' => ['state' => $state, 'age_seconds' => $age, 'stale' => $stale],
            'stats' => [
                'motion_recent' => $motion,
                'last_age_s' => $age,
                'last_distance' => $distanceM,
                'last_distance_age_s' => $distanceAge,
            ],
            'series' => $series,
            'last_distance' => $distanceM,
            'last_distance_at' => $distanceAt,
            'last_distance_age_s' => $distanceAge,
            'last_distance_source' => $distanceSource,
            // F125.1.7: evidencia DP9 con su propia identidad y frescura.
            'distance_evidence' => $distanceEvidence,
            'door_state' => $live['door_state'] ?? null,
            // F139: la interpretación única del radar, la misma que usa el motor.
            'assessment' => $assessment,
            'radar' => $radarBlock,
            // F140: buffer de detección y ecos fuera de alcance (solo lectura).
            'buffer' => $this->bufferFor((int) $device['id']),
            'presence_mode' => $this->presenceMode($roomId),
            'presence_stale' => (bool) ($live['presence_stale'] ?? false),
            'stale_seconds' => (int) ($status['stale_seconds'] ?? RadarFreshness::staleSeconds()),
            'decision_age_seconds' => $decisionAge,
            'sensor' => [
                'silent' => $stale,
                'last_seen_age_seconds' => $age,
                'lqi' => $device['lqi'] ?? null,
            ],
            'policy' => [
                'mode' => $this->presenceMode($roomId),
                'fallback_door_dp1' => (bool) (getenv('RADAR_DOOR_DP1_FALLBACK_ENABLED') !== false
                    ? filter_var(getenv('RADAR_DOOR_DP1_FALLBACK_ENABLED'), FILTER_VALIDATE_BOOLEAN)
                    : true),
            ],
            'calibration' => $calibration,
            'presence_decision' => $decision !== null ? [
                'state' => $decision['state'] ?? null,
                'apply' => $decision['apply'] ?? null,
                'discard_reason' => $decision['discard_reason'] ?? null,
                'at' => $decision['at'] ?? ($decision['decided_at'] ?? ($decision['event_at'] ?? null)),
                'decided_at' => $decision['decided_at'] ?? null,
                'event_at' => $decision['event_at'] ?? ($decision['at'] ?? ($decision['decided_at'] ?? null)),
                'converted_from' => $decision['converted_from'] ?? null,
                // F132: resultado operativo final y transición pendiente.
                'outcome' => $decision['outcome'] ?? null,
                'outcome_reason' => $decision['outcome_reason'] ?? null,
                'value' => $decision['value'] ?? ($decision['raw'] ?? null),
                'effective_presence' => $decision['effective_presence'] ?? null,
                'source' => $decision['source'] ?? null,
                'pending' => $decision['pending'] ?? null,
                // F133: episodio y evidencia DP9 utilizada.
                'episode' => $decision['episode'] ?? null,
                'evidence_source' => $decision['evidence_source'] ?? null,
                'evidence_reason' => $decision['evidence_reason'] ?? null,
                'evidence_distance_m' => $decision['evidence_distance_m'] ?? null,
                'evidence_marker' => $decision['evidence_marker'] ?? null,
                'evidence_age_s' => $decision['evidence_age_s'] ?? null,
            ] : null,
            'presence_state' => (string) ($live['presence_state'] ?? 'UNKNOWN'),
            'range_gate' => $rangeGate,
            'range_evaluation' => $rangeGate,
        ];
    }

    /**
     * F130: última decisión radar persistida para la sala. Es aditiva y sirve
     * para que Radar Studio no confunda presencia cruda con presencia aplicada.
     *
     * @return array<string,mixed>|null
     */
    /**
     * F139: evaluación única del radar desde el estado compartido. Es la misma
     * que consume el motor de ocupación, así el panel no puede contradecirlo.
     *
     * @return array<string,mixed>|null
     */
    private function assessmentFor(int $deviceId, int $roomId = 0): ?array
    {
        try {
            $store = new \App\Domain\Radar\RadarStateStore(
                (string) (\App\Support\Config::get('RADAR_STATE_DIR') ?? (dirname(__DIR__, 3) . '/run/radar-state'))
            );
            $now = (int) round(microtime(true) * 1000);
            $assessment = $store->assess($deviceId, $now);
            return $assessment?->toArray($now);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * F140: vista del buffer del radar. Best-effort: si el estado no está
     * disponible, Radar Studio simplemente no pinta la tira.
     *
     * @return array<string,mixed>|null
     */
    private function bufferFor(int $deviceId): ?array
    {
        try {
            $store = new \App\Domain\Radar\RadarStateStore(
                \App\Domain\Radar\RadarStateStore::defaultDir()
            );
            $now = (int) round(microtime(true) * 1000);
            return $store->bufferView($deviceId, $now);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function latestRadarDecision(int $roomId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT meta_json
               FROM presence_events
              WHERE room_id = :rid AND provider = 'ZIGBEE2MQTT' AND sensor = 'PRESENCE'
              ORDER BY occurred_at DESC, id DESC
              LIMIT 1"
        );
        $stmt->execute([':rid' => $roomId]);
        $raw = $stmt->fetchColumn();
        if ($raw === false || $raw === null) {
            return null;
        }
        $meta = json_decode((string) $raw, true);
        return is_array($meta) && is_array($meta['radar_decision'] ?? null)
            ? $meta['radar_decision'] : null;
    }

    private function decisionAgeSeconds(?array $decision): ?int
    {
        if ($decision === null) {
            return null;
        }
        $raw = $decision['event_at'] ?? ($decision['decided_at'] ?? ($decision['at'] ?? null));
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $normalized = rtrim(str_replace('T', ' ', trim($raw)), 'Z');
        $ts = strtotime($normalized . ' UTC');
        return $ts === false ? null : max(0, time() - $ts);
    }

    private function presenceMode(int $roomId): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(r.presence_mode_override, rt.presence_mode) AS presence_mode
               FROM rooms r LEFT JOIN room_types rt ON rt.id = r.room_type_id
              WHERE r.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $roomId]);
        $value = $stmt->fetchColumn();
        return is_string($value) && $value !== '' ? $value : null;
    }
}

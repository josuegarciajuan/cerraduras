<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Devices\SwitchStateTruth;
use App\Support\Clock;
use App\Support\Config;
use App\Domain\Presence\ExitRuleEvaluator;
use App\Domain\Presence\KeyEpisodePolicy;
use App\Domain\Qr\QrWindows;
use App\Domain\Sensors\RadarFreshness;
use App\Infrastructure\Sensors\PresenceView;
use App\Support\Qr\QrTokenizer;

/**
 * EventStreamController: Server-Sent Events endpoint for real-time dashboard updates.
 *
 * GET /dashboard-api/event-stream?room_id=N
 *
 * Monitors the database for state changes and pushes updates to the browser
 * via SSE, eliminating the 2-second polling delay. Falls back gracefully
 * when clients disconnect.
 *
 * Implementation notes:
 *  - Uses a two-tier approach: lightweight fingerprint query every 500ms,
 *    full state query only when the fingerprint changes.
 *  - Max connection lifetime: 30 minutes, after which the client is expected
 *    to reconnect (EventSource auto-reconnects natively).
 *  - Designed for PHP built-in server with PHP_CLI_SERVER_WORKERS=8.
 *    Each SSE client occupies one worker for the duration.
 */
final class EventStreamController
{
    private \PDO $pdo;

    /** @var int microseconds between DB checks */
    private const SLEEP_US = 200_000;

    /**
     * @var int maximum connection lifetime in seconds.
     *
     * Fase B: bajado de 1800 a 60. El servidor PHP built-in NO detecta la
     * desconexión del cliente (`connection_aborted()` no se activa aunque se
     * escriba), así que un SSE muerto retiene un worker hasta este límite; con
     * 8 workers, varios SSE zombies agotan el pool → el nuevo SSE no se sirve →
     * el panel cae a polling lento → retraso >10 s. Acotarlo a 60 s limita la
     * fuga y el cliente reconecta en ~0,5 s (EventSource + `retry`), sin huecos
     * visibles.
     */
    private const MAX_LIFETIME_S = 60;

    /** @var int seconds between keepalive comments */
    private const KEEPALIVE_S = 15;

    /** @var int seconds between named `ping` events (F41, contracts.md §4) */
    private const PING_S = 5;

    /** @var int max concurrent SSE connections per room (Fase 2 — T2.6) */
    private const MAX_CONNS_PER_ROOM = 10;

    /** @var array<int, int> connection count per room */
    private static array $connCount = [];

    /** @var int errors de fingerprint/full-state en ESTA conexión (instrumentación A, Fase A) */
    private int $sseFingerprintErrors = 0;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Stream SSE events to the client until disconnect or timeout.
     *
     * This method outputs directly to the client and calls exit().
     * It does NOT return a Response — it bypasses the normal framework pipeline.
     */
    public function stream(int $roomId): void
    {
        // ── Rate limiting: reject if too many clients are connected to this room ──
        if (!isset(self::$connCount[$roomId])) {
            self::$connCount[$roomId] = 0;
        }
        if (self::$connCount[$roomId] >= self::MAX_CONNS_PER_ROOM) {
            header('Content-Type: text/event-stream; charset=utf-8');
            header('Cache-Control: no-cache');
            echo "event: close\ndata: {\"reason\":\"too_many_connections\",\"room_id\":{$roomId}}\n\n";
            $this->logSse([
                'event' => 'reject', 'room_id' => $roomId, 'ip' => $this->clientIp(),
                'reason' => 'too_many_connections', 'conns' => self::$connCount[$roomId],
            ]);
            exit(0);
        }
        self::$connCount[$roomId]++;

        // ── Instrumentación (Fase A): traza de vida de la conexión SSE ──
        $streamStart = microtime(true);
        $stateEvents = 0;
        $pingEvents  = 0;
        $reason      = 'client_abort';
        $this->logSse([
            'event'   => 'open', 'room_id' => $roomId, 'ip' => $this->clientIp(),
            'ua'      => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'conns'   => self::$connCount[$roomId],
        ]);

        // Fase B: que el cliente no espere backoff si el servidor cierra el
        // stream (max_lifetime) — reconecta en 3 s por defecto.
        header('Content-Type: text/event-stream; charset=utf-8');
        ignore_user_abort(false);
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no'); // disable nginx proxy buffering

        // ── Disable all output buffering ──
        if (ob_get_level()) {
            ob_end_clean();
        }
        // Prevent PHP from buffering output
        ini_set('output_buffering', '0');
        ini_set('zlib.output_compression', '0');
        // Implicit flush after every output call
        if (function_exists('apache_setenv')) {
            apache_setenv('no-gzip', '1');
        }

        // SSE reconnect hint (Fase B): 3 s si el servidor cierra el stream.
        echo "retry: 3000\n\n";
        flush();

        // ── Send initial connection event ──
        $this->sendEvent('connected', ['room_id' => $roomId, 'ts' => gmdate('Y-m-d\TH:i:s\Z')]);

        $lastFingerprint = '';
        $startTime       = time();
        $lastKeepalive   = $startTime;
        $lastPing        = $startTime;
        $loopCount       = 0;

        try {
            // ── Main event loop ──
            while (true) {
                $loopCount++;
                $now = time();

                // Check maximum lifetime
                if ($now - $startTime > self::MAX_LIFETIME_S) {
                    $reason = 'max_lifetime';
                    $this->sendEvent('close', ['reason' => 'max_lifetime', 'uptime_s' => $now - $startTime]);
                    break;
                }

                // Check client disconnect
                if (connection_aborted()) {
                    break;
                }

                // ── Tier 1: lightweight fingerprint query ──
                $fingerprint = $this->computeFingerprint($roomId);

                if ($fingerprint !== $lastFingerprint || $fingerprint === '') {
                    $lastFingerprint = $fingerprint;

                    // ── Tier 2: full state query (only on change) ──
                    $state = $this->fetchFullState($roomId);
                    if ($state !== null) {
                        $state['server_ts'] = Clock::nowIsoUtcMillis(); // Fase A: medir latencia real
                        $this->sendEvent('state', $state);
                        $stateEvents++;
                    }
                } elseif ($now - $lastKeepalive >= self::KEEPALIVE_S) {
                    // Send periodic keepalive to prevent proxy timeouts
                    $this->sendComment('keepalive ' . gmdate('Y-m-d\TH:i:s\Z'));
                    $lastKeepalive = $now;
                }

                // F41 (RF-49.1): named liveness event for the panel SSE watchdog.
                if ($now - $lastPing >= self::PING_S) {
                    $this->sendEvent('ping', ['room_id' => $roomId, 'ts' => gmdate('Y-m-d\TH:i:s\Z')]);
                    $pingEvents++;
                    $lastPing = $now;
                }

                // Re-check connection before sleeping
                if (connection_aborted()) {
                    break;
                }

                usleep(self::SLEEP_US);
            } // end while
        } finally {
            // Release connection slot (Fase 2 — T2.6)
            self::$connCount[$roomId] = max(0, self::$connCount[$roomId] - 1);
            // Fase A: traza de cierre con contadores (state vs ping) y motivo.
            $this->logSse([
                'event'        => 'close',
                'room_id'      => $roomId,
                'ip'           => $this->clientIp(),
                'dur_s'        => round(microtime(true) - $streamStart, 1),
                'reason'       => $reason,
                'state_events' => $stateEvents,
                'ping_events'  => $pingEvents,
                'fp_errors'    => $this->sseFingerprintErrors,
                'conns'        => self::$connCount[$roomId],
            ]);
        }

        exit(0);
    }

    /**
     * Compute a lightweight fingerprint of the room state.
     *
     * This single query captures all fields that could trigger a dashboard
     * update. Returns a hash string, or '' if the room doesn't exist.
     */
    private function computeFingerprint(int $roomId): string
    {
        // F118: incluir la frescura (stale) en el fingerprint para empujar un
        // `state` cuando la presencia/puerta cruza el umbral sin evento nuevo.
        $doorStaleSeconds = max(1, (int) (Config::getInt('DOOR_STALE_SECONDS', 300) ?? 300));
        $presenceStaleSeconds = max(1, (int) (Config::getInt('PRESENCE_STALE_SECONDS', 180) ?? 180));
        try {
            $stmt = $this->pdo->prepare(
                "SELECT
                    COALESCE(s.door_state,         '') AS c1,
                    COALESCE(s.presence_state,     '') AS c2,
                    COALESCE(s.last_close_at,      '') AS c3,
                    COALESCE(s.last_open_at,       '') AS c4,
                    COALESCE(s.last_absent_since,  '') AS c5,
                    COALESCE(s.last_door_event_at,     '') AS c14,
                    COALESCE(s.last_presence_event_at, '') AS c15,
                    COALESCE(s.last_door_value,        '') AS c16,
                    COALESCE(s.last_presence_value,    '') AS c17,
                    COALESCE(st.entry_confirmed_at,    '') AS c18,
                    CASE WHEN s.door_state = 'UNKNOWN'
                              OR s.last_door_event_at IS NULL
                              OR s.last_door_event_at < UTC_TIMESTAMP(3) - INTERVAL {$doorStaleSeconds} SECOND
                         THEN '1' ELSE '0' END AS c19,
                    CASE WHEN s.last_presence_event_at IS NULL
                              OR s.last_presence_event_at < UTC_TIMESTAMP(3) - INTERVAL {$presenceStaleSeconds} SECOND
                         THEN '1' ELSE '0' END AS c20,
                    CASE WHEN s.last_presence_event_at IS NULL
                              OR s.last_presence_event_at < UTC_TIMESTAMP(3) - INTERVAL 30 SECOND
                         THEN '1' ELSE '0' END AS c22,
                    -- F136: el resultado operativo y la transición pendiente
                    -- también deben empujar un `state` (p. ej. cuando exit-scan
                    -- aplica una entrada pendiente sin mensaje nuevo).
                    COALESCE(s.presence_outcome_json, '') AS c23,
                    COALESCE(s.presence_pending_state, '') AS c24,
                    COALESCE(s.occupancy_state, '') AS c25,
                    COALESCE(s.light_desired, '') AS c26,
                    COALESCE(s.light_off_at, '') AS c27,
                    COALESCE((SELECT JSON_UNQUOTE(JSON_EXTRACT(d.meta_json, '$.switch_state'))
                                FROM devices d JOIN rooms rr ON rr.pack_id = d.pack_id
                               WHERE rr.id = r.id AND d.kind = 'SWITCH' LIMIT 1), '') AS c28,
                    COALESCE((SELECT JSON_UNQUOTE(JSON_EXTRACT(d.meta_json, '$.last_command'))
                                FROM devices d JOIN rooms rr ON rr.pack_id = d.pack_id
                               WHERE rr.id = r.id AND d.kind = 'SWITCH' LIMIT 1), '') AS c29,
                    COALESCE((SELECT JSON_UNQUOTE(JSON_EXTRACT(d.meta_json, '$.switch_state_at'))
                                FROM devices d JOIN rooms rr ON rr.pack_id = d.pack_id
                               WHERE rr.id = r.id AND d.kind = 'SWITCH' LIMIT 1), '') AS c30,
                    (SELECT MAX(id) FROM key_access_events
                      WHERE room_id = r.id AND result = 'OK') AS c21,
                    COALESCE(r.status,             '') AS c6,
                    COALESCE(r.cooldown_until,     '') AS c7,
                    COALESCE(st.status,            '') AS c8,
                    COALESCE(st.first_entry_at,    '') AS c9,
                    COALESCE(st.exit_detected_at,  '') AS c10,
                    (SELECT MAX(id) FROM access_events WHERE room_id = r.id) AS c11,
                    (SELECT MAX(occurred_at) FROM access_events WHERE room_id = r.id) AS c12,
                    (SELECT COUNT(*) FROM anomalies WHERE room_id = r.id AND status = 'OPEN') AS c13
                 FROM rooms r
                 LEFT JOIN iot_sessions s  ON s.room_id  = r.id
                 LEFT JOIN stays st        ON st.room_id = r.id AND st.status IN ('RESERVED','OCCUPIED')
                 WHERE r.id = :rid
                 LIMIT 1"
            );
            $stmt->execute([':rid' => $roomId]);
            $row = $stmt->fetch(\PDO::FETCH_NUM);

            if ($row === false) {
                return '';
            }

            $parts = array_values($row);
            // F139.1/RF-460: la revisión del radar y el cruce de frescura deben
            // empujar un `state` aunque no cambie ninguna fila de BD.
            if (\App\Domain\Radar\RadarAuthority::appliesTo($roomId)) {
                $provider = \App\Infrastructure\Sensors\RadarAssessmentProvider::make($this->pdo);
                $radar = $provider->forRoom($roomId);
                $parts[] = 'r' . $provider->revisionForRoom($roomId);
                $parts[] = 'h' . (string) (($radar['health'] ?? 'unavailable') === 'ok' ? 'ok' : 'bad');
            }
            return md5(implode('|', $parts));
        } catch (\Throwable $e) {
            // If DB is temporarily unavailable, return empty to trigger a full
            // fetch on the next cycle, rather than crashing the stream.
            $this->sseFingerprintErrors++;
            return '';
        }
    }

    /**
     * Fetch the full room state for the dashboard.
     *
     * Returns the same structure as RoomLiveController::show() so the
     * frontend can reuse the same rendering functions.
     */
    private function fetchFullState(int $roomId): ?array
    {
        try {
            // Room
            $roomStmt = $this->pdo->prepare(
                'SELECT r.id, r.code, r.status, r.cooldown_until, r.presence_check_seconds,
                        rt.presence_entry_window_seconds, rt.exit_check_seconds
                   FROM rooms r
                   LEFT JOIN room_types rt ON rt.id = r.room_type_id
                  WHERE r.id = :rid'
            );
            $roomStmt->execute([':rid' => $roomId]);
            $roomRow = $roomStmt->fetch(\PDO::FETCH_ASSOC);

            if (!$roomRow) {
                return null;
            }

            // IoT session
            $iotStmt = $this->pdo->prepare(
                'SELECT door_state, presence_state, last_open_at, last_close_at, last_absent_since,
                        last_door_event_at, last_presence_event_at, last_door_value, last_presence_value,
                        occupancy_state, occupancy_json, entry_deadline_at, vacancy_deadline_at,
                        light_desired, light_last_result, radar_health, uncertain_since, light_off_at
                   FROM iot_sessions WHERE room_id = :rid'
            );
            $iotStmt->execute([':rid' => $roomId]);
            $sessionRow = $iotStmt->fetch(\PDO::FETCH_ASSOC);

            $iotData = $sessionRow !== false
                ? [
                    'door_state'       => $sessionRow['door_state'] ?? 'UNKNOWN',
                    'presence_state'   => $sessionRow['presence_state'] ?? 'UNKNOWN',
                    'last_open_at'     => $sessionRow['last_open_at'],
                    'last_close_at'    => $sessionRow['last_close_at'],
                    'last_absent_since' => $sessionRow['last_absent_since'],
                    'last_door_event_at'     => $sessionRow['last_door_event_at'] ?? null,
                    'last_presence_event_at' => $sessionRow['last_presence_event_at'] ?? null,
                    'last_door_value'        => $sessionRow['last_door_value'] ?? null,
                    'last_presence_value'    => $sessionRow['last_presence_value'] ?? null,
                    'occupancy_state'        => $sessionRow['occupancy_state'] ?? null,
                    'occupancy'              => isset($sessionRow['occupancy_json'])
                        ? (json_decode((string) $sessionRow['occupancy_json'], true) ?: null) : null,
                    'entry_deadline_at'      => $sessionRow['entry_deadline_at'] ?? null,
                    'vacancy_deadline_at'    => $sessionRow['vacancy_deadline_at'] ?? null,
                    'light_desired'          => $sessionRow['light_desired'] ?? null,
                    'light_last_result'      => $sessionRow['light_last_result'] ?? null,
                    'radar_health'           => $sessionRow['radar_health'] ?? null,
                    'uncertain_since'        => $sessionRow['uncertain_since'] ?? null,
                    'light_off_at'           => $sessionRow['light_off_at'] ?? null,
                ]
                : [
                    'door_state'       => 'UNKNOWN',
                    'presence_state'   => 'UNKNOWN',
                    'last_open_at'     => null,
                    'last_close_at'    => null,
                    'last_absent_since' => null,
                    'last_door_event_at'     => null,
                    'last_presence_event_at' => null,
                    'last_door_value'        => null,
                    'last_presence_value'    => null,
                    'occupancy_state'        => null,
                    'occupancy'              => null,
                    'entry_deadline_at'      => null,
                    'vacancy_deadline_at'    => null,
                    'light_desired'          => null,
                    'light_last_result'      => null,
                    'radar_health'           => null,
                    'uncertain_since'        => null,
                    'light_off_at'           => null,
                ];

            // F118: frescura de sensores (aditivo; mismo criterio que /almacen).
            $nowTs = Clock::nowUtc()->getTimestamp();
            $doorStaleSeconds = max(1, (int) (Config::getInt('DOOR_STALE_SECONDS', 300) ?? 300));
            $presenceStaleSeconds = max(1, (int) (Config::getInt('PRESENCE_STALE_SECONDS', 180) ?? 180));
            $doorEventTs = self::sqlEpoch($iotData['last_door_event_at'] ?? null);
            $presenceEventTs = self::sqlEpoch($iotData['last_presence_event_at'] ?? null);
            $doorAge = $doorEventTs !== null ? max(0, $nowTs - $doorEventTs) : null;
            $presenceAge = $presenceEventTs !== null ? max(0, $nowTs - $presenceEventTs) : null;
            $iotData['door_age_seconds'] = $doorAge;
            $iotData['presence_age_seconds'] = $presenceAge;
            $iotData['door_stale_seconds'] = $doorStaleSeconds;
            $iotData['presence_stale_seconds'] = $presenceStaleSeconds;
            $iotData['door_stale'] = (($iotData['door_state'] ?? 'UNKNOWN') === 'UNKNOWN')
                || $doorAge === null
                || $doorAge > $doorStaleSeconds;
            $iotData['presence_stale'] = $presenceAge !== null && $presenceAge > $presenceStaleSeconds;
            $iotData['radar_stale'] = RadarFreshness::stale($iotData['last_presence_event_at'] ?? null);

            // F136/F139.1: misma vista única que /live y Radar Studio.
            $presenceView = (new PresenceView($this->pdo))->build($roomId);
            if (($presenceView['radar'] ?? null) !== null) {
                $iotData['radar_stale'] = (bool) $presenceView['radar_stale'];
                $iotData['presence_stale'] = (bool) $presenceView['radar_stale'];
            }

            // Active stay
            $stayStmt = $this->pdo->prepare(
                "SELECT id, status, duracion_minutos, first_entry_at, entry_confirmed_at, exit_detected_at
                 FROM stays
                 WHERE room_id = :rid AND status IN ('RESERVED','OCCUPIED')
                 ORDER BY id DESC LIMIT 1"
            );
            $stayStmt->execute([':rid' => $roomId]);
            $stayRow = $stayStmt->fetch(\PDO::FETCH_ASSOC);

            $stayData = null;
            if ($stayRow !== false) {
                $stayData = [
                    'id'              => (int) $stayRow['id'],
                    'status'          => $stayRow['status'],
                    'duracion_minutos' => (int) ($stayRow['duracion_minutos'] ?? 0),
                    'first_entry_at'  => $stayRow['first_entry_at'],
                    'entry_confirmed_at' => $stayRow['entry_confirmed_at'] ?? null,
                    'exited_at'       => $stayRow['exit_detected_at'],
                ];
            }

            // Recent access events (last 20)
            $recentEvents = $this->fetchRecentEvents($roomId, 20);

            // Recent presence events (last 10)
            $recentPresence = $this->fetchRecentPresence($roomId, 10);

            // Switch state
            $switchState = $this->fetchSwitchState($roomId);

            // QR status
            $qrStatus = $this->fetchQrStatus($roomId);

            // Exit deadline
            $exitDeadline = null;
            $gapSeconds   = $this->resolveGapSeconds($roomId, (int) ($roomRow['presence_check_seconds'] ?? 0));
            // F136: el SSE debe llevar las mismas ventanas que /live para que el
            // dashboard no caiga al fallback de 90 s.
            $entryWindowSeconds = (int) ($roomRow['presence_entry_window_seconds'] ?? 90);
            $exitCheckSeconds   = (int) ($roomRow['exit_check_seconds'] ?? ($gapSeconds + 10));

            // Bug 1 (RF-47.2.4): guarda de SALIDA desacoplada de `gap_seconds`.
            // Resolución: override de sala > global EXIT_ABSENCE_GUARD_SECONDS > 1.
            $roomGuardOverride = isset($roomRow['presence_check_seconds'])
                && $roomRow['presence_check_seconds'] !== null
                    ? (int) $roomRow['presence_check_seconds']
                    : null;
            $exitGuardSeconds = ExitRuleEvaluator::resolveGuardSeconds(
                $roomGuardOverride,
                Config::getInt('EXIT_ABSENCE_GUARD_SECONDS', null)
            );

            // F41/F42 (contracts.md §3.3): presence ABSENT + credited door cycle
            // (open then close) + door CLOSED + entry confirmed. F42 (RF-46.4):
            // sin `entry_confirmed_at` no hay salida posible; evita un conteo de
            // salida durante una entrada aún no consolidada.
            if ($sessionRow !== false
                && ($sessionRow['presence_state'] ?? '') === 'ABSENT'
                && ($sessionRow['door_state'] ?? '') === 'CLOSED'
                && !empty($sessionRow['last_absent_since'])
                && !empty($sessionRow['last_open_at'])
                && !empty($sessionRow['last_close_at'])
                && $stayData !== null
                && !empty($stayData['entry_confirmed_at'])
            ) {
                $openTs   = strtotime((string) $sessionRow['last_open_at'] . ' UTC');
                $closeTs  = strtotime((string) $sessionRow['last_close_at'] . ' UTC');
                $absentTs = strtotime((string) $sessionRow['last_absent_since'] . ' UTC');

                if ($openTs !== false && $closeTs !== false && $absentTs !== false
                    && $closeTs >= $openTs
                ) {
                    $deadlineTs   = $absentTs + $exitGuardSeconds;
                    $exitDeadline = gmdate('Y-m-d\TH:i:s\Z', $deadlineTs);
                }
            }

            // F35: Active anomalies for this room (OPEN only, same as /live endpoint)
            $anomalyStmt = $this->pdo->prepare(
                "SELECT id, anomaly_type, severity, status, context_data, detected_at,
                        acknowledged_at, dismissed_at
                 FROM anomalies
                 WHERE room_id = :rid AND status = 'OPEN'
                 ORDER BY detected_at DESC
                 LIMIT 20"
            );
            $anomalyStmt->execute([':rid' => $roomId]);
            $anomalies = [];
            foreach ($anomalyStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $ar) {
                $ctx = null;
                if ($ar['context_data'] !== null) {
                    $decoded = json_decode((string) $ar['context_data'], true);
                    $ctx = is_array($decoded) ? $decoded : null;
                }
                $anomalies[] = [
                    'id'               => (int) $ar['id'],
                    'anomaly_type'     => (string) $ar['anomaly_type'],
                    'severity'         => (string) $ar['severity'],
                    'status'           => (string) $ar['status'],
                    'context_data'     => $ctx,
                    'detected_at'      => $ar['detected_at'],
                    'acknowledged_at'  => $ar['acknowledged_at'],
                    'dismissed_at'     => $ar['dismissed_at'],
                ];
            }

            $keyEpisode = $this->latestKeyEpisode($roomId, $iotData);

            return [
                'room_id'          => $roomId,
                'code'             => $roomRow['code'],
                'status'           => $roomRow['status'],
                'cooldown_until'   => $roomRow['cooldown_until'],
                'iot_session'      => $iotData,
                'occupancy'        => [
                    'state' => $iotData['occupancy_state'] ?? null,
                    'data' => $iotData['occupancy'] ?? null,
                    'entry_deadline_at' => $iotData['entry_deadline_at'] ?? null,
                    'vacancy_deadline_at' => $iotData['vacancy_deadline_at'] ?? null,
                    'uncertain_since' => $iotData['uncertain_since'] ?? null,
                    'radar_health' => $iotData['radar_health'] ?? null,
                ],
                'light'            => [
                    'desired' => $iotData['light_desired'] ?? null,
                    'reported' => $switchState['state'] ?? null,
                    'last_command' => $switchState['last_command'] ?? null,
                    'last_result' => $iotData['light_last_result'] ?? null,
                    'off_at' => $iotData['light_off_at'] ?? null,
                ],
                'active_stay'      => $stayData,
                'key_episode'      => $keyEpisode,
                'switch_state'     => $switchState,
                'exit_deadline'    => $exitDeadline,
                'gap_seconds'      => $gapSeconds,
                // Bug 1 (RF-47.2.4): guarda de ausencia sostenida de la SALIDA.
                'exit_guard_seconds' => $exitGuardSeconds,
                // F136: ventanas equivalentes a /live (antes el SSE las omitía).
                'entry_window_seconds' => $entryWindowSeconds,
                'exit_check_seconds'   => $exitCheckSeconds,
                'qr_status'        => $qrStatus,
                'recent_events'    => $recentEvents,
                'recent_presence'  => $recentPresence,
                // F136: el resultado operativo de la sesión manda sobre el meta.
                'presence_decision' => $presenceView['presence_outcome'] ?? $this->freshRadarDecision($roomId),
                'presence_mode' => $presenceView['presence_mode'],
                'presence_mode_override' => $presenceView['presence_mode_override'],
                'presence_outcome' => $presenceView['presence_outcome'],
                'presence_pending' => $presenceView['pending'],
                'presence_episode' => $presenceView['episode'],
                'radar' => $presenceView['radar'] ?? $presenceView['raw'],
                'radar_stale' => $presenceView['radar_stale'],
                'radar_room' => $presenceView['radar_room'],
                'anomalies'        => $anomalies,
            ];
        } catch (\Throwable $e) {
            // Log error but don't crash the stream
            error_log('[EventStreamController] fetchFullState error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Fetch recent access events for the room.
     *
     * @return list<array<string,mixed>>
     */
    private function fetchRecentEvents(int $roomId, int $limit): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, kind, result, reason, provider, correlation_id, meta_json, occurred_at
             FROM access_events
             WHERE room_id = :rid
             ORDER BY occurred_at DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':rid', $roomId, \PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        $events = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
            $meta = null;
            if ($row['meta_json'] !== null) {
                $decoded = json_decode((string) $row['meta_json'], true);
                $meta = is_array($decoded) ? $decoded : null;
            }
            $events[] = [
                'id'             => (int) $row['id'],
                'kind'           => (string) $row['kind'],
                'result'         => (string) $row['result'],
                'reason'         => $row['reason'],
                'provider'       => (string) $row['provider'],
                'correlation_id' => (string) $row['correlation_id'],
                'meta'           => $meta,
                'occurred_at'    => (string) $row['occurred_at'],
            ];
        }
        return $events;
    }

    /**
     * Fetch recent presence events for the room.
     *
     * @return list<array{sensor:string,value:string,provider:string,occurred_at:string}>
     */
    private function fetchRecentPresence(int $roomId, int $limit): array
    {
        // F48: solo hechos aplicados; los descartados no deben disparar la
        // coreografía del panel (misma regla que RoomLiveController).
        $stmt = $this->pdo->prepare(
            'SELECT sensor, value, provider, occurred_at
             FROM presence_events
             WHERE room_id = :rid AND applied = 1
             ORDER BY occurred_at DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':rid', $roomId, \PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return array_map(function (array $row): array {
            return [
                'sensor'      => $row['sensor'],
                'value'       => $row['value'],
                'provider'    => $row['provider'],
                'occurred_at' => $row['occurred_at'],
            ];
        }, $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * Fetch switch device state for the room (via pack).
     */
    private function fetchSwitchState(int $roomId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT d.id, d.external_id, d.meta_json
             FROM devices d
             INNER JOIN rooms r ON r.pack_id = d.pack_id
             WHERE r.id = :rid AND d.kind = 'SWITCH'
             LIMIT 1"
        );
        $stmt->execute([':rid' => $roomId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $meta = !empty($row['meta_json'])
            ? json_decode((string) $row['meta_json'], true)
            : [];

        // F197/RF-F197.8: misma proyección que `/live` y el panel.
        return array_merge([
            'id'                  => (int) $row['id'],
            'external_id'         => $row['external_id'],
            'last_error_category' => $meta['last_error_category'] ?? null,
        ], SwitchStateTruth::project($meta));
    }

    /**
     * Fetch QR credential status for the room.
     *
     * Mimics RoomLiveController::fetchQrStatus().
     */
    private function fetchQrStatus(int $roomId): array
    {
        $default = [
            'scannable' => false, 'consumed' => false, 'revoked' => false,
            'expired' => false, 'jti' => '', 'stay_id' => null,
            'first_used_at' => null, 'valid_until' => null,
            'arrival_deadline' => null, 'in_use' => false,
        ];

        $stmt = $this->pdo->prepare(
            'SELECT qc.id, qc.jti, qc.issued_at, qc.consumed_at, qc.revoked_at, qc.expires_at,
                    qc.first_used_at, qc.valid_until, qc.stay_id, qc.room_id,
                    s.duracion_minutos AS stay_duracion
             FROM qr_credentials qc
             INNER JOIN stays s ON s.id = qc.stay_id
             WHERE s.room_id = :rid AND s.status IN (\'RESERVED\',\'OCCUPIED\')
             ORDER BY qc.issued_at DESC LIMIT 1'
        );
        $stmt->execute([':rid' => $roomId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$row) {
            return $default;
        }

        $nowEpoch = Clock::nowUtc()->getTimestamp();
        $iatEpoch = self::sqlEpoch($row['issued_at'] ?? null) ?? $nowEpoch;
        // F205: expires_at is NULL with unlimited arrival; rebuild the token
        // with the same sentinel exp as issuance.
        $expEpoch = self::sqlEpoch($row['expires_at'] ?? null)
            ?? ($iatEpoch + QrWindows::TOKEN_EXP_FALLBACK_SECONDS);

        $firstUsedEpoch  = self::sqlEpoch($row['first_used_at'] ?? null)
            ?? self::sqlEpoch($row['consumed_at'] ?? null);
        $validUntilEpoch = self::sqlEpoch($row['valid_until'] ?? null);
        $arrivalMinutes  = Config::getInt('QR_ARRIVAL_WINDOW_MINUTES', 0) ?? 0;
        $stayDuration    = (int) ($row['stay_duracion'] ?? 0);

        $state   = QrWindows::evaluate(
            $iatEpoch, $firstUsedEpoch, $validUntilEpoch, $stayDuration, $arrivalMinutes, $nowEpoch
        );
        $expired = in_array(
            $state,
            [QrWindows::STATE_EXPIRED_ARRIVAL, QrWindows::STATE_EXPIRED_USAGE],
            true
        );

        $secret      = Config::getRequired('QR_SIGNING_SECRET');
        $qrTokenizer = new QrTokenizer($secret);
        $qrText      = $qrTokenizer->issue(
            (int) $row['room_id'],
            (int) $row['stay_id'],
            (string) $row['jti'],
            $iatEpoch,
            $expEpoch
        );

        $arrivalDeadlineEpoch = QrWindows::arrivalDeadline($iatEpoch, $arrivalMinutes);

        return [
            'scannable'  => !$row['consumed_at'] && !$row['revoked_at'] && !$expired,
            'consumed'   => (bool) $row['consumed_at'],
            'revoked'    => (bool) $row['revoked_at'],
            'expired'    => $expired,
            'jti'        => (string) $row['jti'],
            'stay_id'    => (int) $row['stay_id'],
            'expires_at' => $row['expires_at'],
            'qr_text'    => $qrText,
            // Fase 51 — additive fields for the new arrival/usage lifecycle.
            // F205: arrival_deadline is null when the arrival window is unlimited.
            'first_used_at'    => $row['first_used_at'] ?? null,
            'valid_until'      => $row['valid_until'] ?? null,
            'arrival_deadline' => $arrivalDeadlineEpoch !== null
                ? gmdate('Y-m-d H:i:s', $arrivalDeadlineEpoch) . '.000'
                : null,
            'in_use'           => $firstUsedEpoch !== null,
        ];
    }

    /**
     * F118.4: fase del episodio de ficha/NFC (server-authoritative).
     *
     * @param array<string,mixed> $iotData
     * @return array<string,mixed>
     */
    private function freshRadarDecision(int $roomId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT meta_json FROM presence_events
              WHERE room_id = :r AND provider = 'ZIGBEE2MQTT' AND sensor = 'PRESENCE'
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':r' => $roomId]);
        $meta = json_decode((string) ($stmt->fetchColumn() ?: ''), true);
        $decision = is_array($meta) && is_array($meta['radar_decision'] ?? null)
            ? $meta['radar_decision'] : null;
        if ($decision === null) {
            return null;
        }
        $age = RadarFreshness::ageSeconds(
            isset($decision['decided_at']) && is_string($decision['decided_at']) ? $decision['decided_at'] : null
        );
        $decision['age_seconds'] = $age;
        $decision['stale'] = RadarFreshness::decisionStale($decision);
        return $decision;
    }

    private function latestKeyEpisode(int $roomId, array $iotData): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT key_id, worker_id, credential_type, occurred_at
               FROM key_access_events
              WHERE room_id = :rid AND result = 'OK'
              ORDER BY occurred_at DESC, id DESC
              LIMIT 1"
        );
        $stmt->execute([':rid' => $roomId]);
        $key = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($key === false) {
            return KeyEpisodePolicy::derive(null, [], '', null, time());
        }

        $eventsStmt = $this->pdo->prepare(
            "SELECT sensor, value, occurred_at
               FROM presence_events
              WHERE room_id = :rid AND occurred_at >= :at AND applied = 1
                AND sensor IN ('PROXIMITY','PRESENCE')
              ORDER BY occurred_at ASC, id ASC
              LIMIT 1000"
        );
        $eventsStmt->execute([':rid' => $roomId, ':at' => (string) $key['occurred_at']]);
        $events = $eventsStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        return KeyEpisodePolicy::derive(
            $key,
            $events,
            (string) ($iotData['presence_state'] ?? 'UNKNOWN'),
            isset($iotData['last_absent_since']) ? (string) $iotData['last_absent_since'] : null,
            time(),
            (int) (Config::getInt('EXIT_MAX_VERIFY_SECONDS', 15) ?? 15)
        );
    }

    /** Parse a DB DATETIME(3) UTC string into an epoch, or null. */
    private static function sqlEpoch(?string $sql): ?int
    {
        if ($sql === null || $sql === '') {
            return null;
        }
        $ts = strtotime($sql . ' UTC');
        return $ts === false ? null : $ts;
    }

    /**
     * Resolve gap_seconds: room-level override takes precedence over room_type.
     */
    private function resolveGapSeconds(int $roomId, int $roomPresenceCheckSeconds): int
    {
        if ($roomPresenceCheckSeconds > 0) {
            return $roomPresenceCheckSeconds;
        }

        $stmt = $this->pdo->prepare(
            'SELECT rt.exit_presence_gap_seconds
             FROM rooms r
             INNER JOIN room_types rt ON rt.id = r.room_type_id
             WHERE r.id = :rid
             LIMIT 1'
        );
        $stmt->execute([':rid' => $roomId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($row !== false && isset($row['exit_presence_gap_seconds'])) {
            return (int) $row['exit_presence_gap_seconds'];
        }

        return 15;
    }

    /**
     * Client IP as seen by the stream (last hop of X-Forwarded-For, else REMOTE_ADDR).
     */
    private function clientIp(): string
    {
        $xff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if (is_string($xff) && trim($xff) !== '') {
            $parts = array_map('trim', explode(',', $xff));
            $last  = end($parts);
            if (is_string($last) && $last !== '') {
                return $last;
            }
        }
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }

    /**
     * Fase A: append one JSON line to api/logs/event-stream.log.
     *
     * Low volume BY DESIGN: only `open`/`close`/`reject` (never per event), so it
     * can stay enabled in production. Never breaks the stream on logging errors.
     */
    private function logSse(array $entry): void
    {
        try {
            $line = json_encode(
                array_merge(['ts' => gmdate('Y-m-d\TH:i:s\Z')], $entry),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            if ($line === false) {
                return;
            }
            $dir = dirname(__DIR__, 3) . '/logs';
            if (!is_dir($dir)) {
                return;
            }
            @file_put_contents($dir . '/event-stream.log', $line . "\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            // Never break the stream because of instrumentation.
        }
    }

    /**
     * Send an SSE event.
     */
    private function sendEvent(string $event, array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            $json = '{}';
        }
        echo "event: {$event}\n";
        echo "data: {$json}\n\n";
        flush();
    }

    /**
     * Send an SSE comment (keepalive, invisible to EventSource listeners).
     */
    private function sendComment(string $msg): void
    {
        echo ": {$msg}\n\n";
        flush();
    }
}

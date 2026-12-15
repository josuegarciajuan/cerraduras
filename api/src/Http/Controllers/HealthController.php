<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Infrastructure\Db\PdoFactory;
use App\Infrastructure\Sensors\ZigbeePipelineStatusService;
use App\Support\Clock;
use App\Support\Config;

/**
 * HealthController: exposes GET /api/v1/health and GET /api/v1/health/deep.
 *
 * - No authentication required (contracts.md §2.1).
 * - /health returns basic status + optional DB ping.
 * - /health/deep returns component-level status for monitoring.
 */
final class HealthController
{
    private ?ZigbeePipelineStatusService $pipelines = null;

    public function __construct(?ZigbeePipelineStatusService $pipelines = null)
    {
        $this->pipelines = $pipelines;
    }

    private function pipelineService(): ZigbeePipelineStatusService
    {
        return $this->pipelines ??= new ZigbeePipelineStatusService();
    }

    public function show(Request $request): Response
    {
        $health = [
            'status'  => 'ok',
            'version' => Config::get('APP_VERSION', '1.0.0-dev'),
            'time'    => Clock::nowIsoUtcMillis(),
            'app'     => Config::get('APP_NAME', 'api'),
        ];

        // Optional DB connectivity check (Fase 2 — T2.1)
        if (Config::getBool('HEALTH_DB_PING', false)) {
            try {
                $pdo = PdoFactory::make();
                $pdo->query('SELECT 1');
                $health['database'] = 'connected';
            } catch (\Throwable $e) {
                $health['database'] = 'error';
            }
        }

        return Response::json(200, $health);
    }

    /**
     * Deep health check: verifies each subsystem individually.
     * Used by monitoring dashboards and load balancers.
     *
     * GET /api/v1/health/deep (no auth)
     */
    public function deep(Request $request): Response
    {
        $checks = [];
        $allOk  = true;

        // 1. Database
        try {
            $pdo = PdoFactory::make();
            $pdo->query('SELECT 1');
            $checks['database'] = ['status' => 'ok'];
        } catch (\Throwable $e) {
            $checks['database'] = ['status' => 'error', 'message' => $e->getMessage()];
            $allOk = false;
        }

        // 2. Outbox failed items (T2.10 — alerta si hay FAILED items)
        try {
            $stmt = $pdo->query(
                "SELECT COUNT(*) AS cnt FROM outbox_vb6 WHERE status = 'FAILED' AND updated_at < NOW() - INTERVAL 1 HOUR"
            );
            $failedCount = (int) $stmt->fetchColumn();
            $checks['outbox_failed'] = [
                'status' => $failedCount === 0 ? 'ok' : 'warning',
                'count'  => $failedCount,
                'note'   => $failedCount > 0 ? "$failedCount items in FAILED state for >1h" : null,
            ];
            if ($failedCount > 0) { $allOk = false; }
        } catch (\Throwable $e) {
            $checks['outbox_failed'] = ['status' => 'error', 'message' => $e->getMessage()];
            $allOk = false;
        }

        // 2b. Outbox dead-letter queue (N6 — RF-60). Informative only: DEAD
        // items are poison messages (4xx from WS-VB6) parked for manual review;
        // they are never retried automatically and do NOT degrade the service.
        try {
            $stmt = $pdo->query(
                "SELECT COUNT(*) AS cnt FROM outbox_vb6 WHERE status = 'DEAD'"
            );
            $deadCount = (int) $stmt->fetchColumn();
            $checks['outbox_dead'] = [
                'status' => $deadCount === 0 ? 'ok' : 'warning',
                'count'  => $deadCount,
                'note'   => $deadCount > 0 ? "$deadCount mensajes en cola muerta; reintentar desde el panel" : null,
            ];
        } catch (\Throwable $e) {
            $checks['outbox_dead'] = ['status' => 'error', 'message' => $e->getMessage()];
        }

        // 3. Background workers (pgrep-based)
        $workerNames = [
            'exit-scan'        => 'php.*bin/exit-scan',
            'overstay-scan'    => 'php.*bin/overstay-scan',
            'anomaly-scanner'  => 'php.*bin/anomaly-scanner',
            'outbox-worker'    => 'php.*bin/outbox-worker',
            'pulsar-consumer'  => 'node.*index.js',
        ];

        foreach ($workerNames as $name => $pattern) {
            exec("pgrep -f '{$pattern}'", $output, $exitCode);
            $running = $exitCode === 0 && count($output) > 0;
            $checks['workers'][$name] = $running ? 'running' : 'stopped';
            if (!$running) { $allOk = false; }
        }

        // 4. WS-VB6 bridge
        $wsvb6Url = Config::get('WSVB6_BASE_URL', 'http://127.0.0.1:8081/ws-vb6/v1');
        $wsvb6Health = $wsvb6Url . '/health';
        $ctx = stream_context_create(['http' => ['timeout' => 3]]);
        $wsvb6Result = @file_get_contents($wsvb6Health, false, $ctx);
        $checks['ws_vb6'] = $wsvb6Result !== false ? 'reachable' : 'unreachable';
        if ($wsvb6Result === false) { $allOk = false; }

        // 5. Battery monitoring (Fase 3 — T3.2)
        // Alert if any PROXIMITY sensor (MC400D) has low battery (<20%)
        try {
            $totalStmt = $pdo->query(
                "SELECT COUNT(*) FROM devices WHERE kind = 'PROXIMITY' AND battery_pct IS NOT NULL"
            );
            $totalDevices = (int) $totalStmt->fetchColumn();

            $stmt = $pdo->query(
                "SELECT d.id, d.label, r.code AS room_code, d.battery_pct
                 FROM devices d
                 JOIN rooms r ON r.pack_id = d.pack_id
                 WHERE d.kind = 'PROXIMITY'
                   AND d.battery_pct IS NOT NULL
                   AND d.battery_pct < 20
                 ORDER BY d.battery_pct ASC"
            );
            $lowBattery = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $criticalCount = count(array_filter($lowBattery, fn($d) => ($d['battery_pct'] ?? 100) < 10));

            $checks['battery'] = [
                'status'        => $criticalCount > 0 ? 'error' : (count($lowBattery) > 0 ? 'warning' : 'ok'),
                'total_devices' => $totalDevices,
                'devices_low'   => $lowBattery,
            ];
            if ($criticalCount > 0 || count($lowBattery) > 0) { $allOk = false; }
        } catch (\Throwable $e) {
            $checks['battery'] = ['status' => 'error', 'message' => $e->getMessage()];
            $allOk = false;
        }

        // 5b. Zigbee local (F91/RF-149, F134): estado real de ingress y spool.
        // A `connected:true` from an old status file is not evidence that the
        // pipeline is alive; systemd state and freshness are evaluated too.
        try {
            $pipelines = $this->pipelineService()->all();
            $prod = $pipelines['prod'] ?? null;
            $enabled = false;
            $zigbeeStatus = 'disabled';
            $warnings = [];
            foreach ($pipelines as $profile => $pipeline) {
                if (($pipeline['enabled'] ?? false) !== true) {
                    continue;
                }
                $enabled = true;
                if ($zigbeeStatus === 'disabled') {
                    $zigbeeStatus = 'ok';
                }
                if (($pipeline['healthy'] ?? false) !== true) {
                    $zigbeeStatus = 'warning';
                    $warnings[] = $profile . ': ' . (string) ($pipeline['reason'] ?? 'unhealthy');
                    $allOk = false;
                }
                if ((int) ($pipeline['quarantine'] ?? 0) > 0) {
                    $zigbeeStatus = 'warning';
                    $warnings[] = $profile . ': ' . (int) $pipeline['quarantine'] . ' en cuarentena';
                }
            }
            $checks['zigbee'] = [
                'status' => $zigbeeStatus,
                'enabled' => $enabled,
                'ingress_enabled' => Config::getBool('ZIGBEE_INGRESS_ENABLED', false),
                'spool_enabled' => Config::getBool('ZIGBEE_SPOOL_ENABLED', false),
                'ingress_connected' => (bool) ($prod['connected'] ?? false),
                'spool_pending' => (int) ($prod['pending'] ?? 0),
                'spool_quarantine' => (int) ($prod['quarantine'] ?? 0),
                'last_processed_at' => $prod['last_processed_at'] ?? null,
                'updated_at' => $prod['status_updated_at'] ?? null,
                'status_age_seconds' => $prod['status_age_seconds'] ?? null,
                'last_event_age_seconds' => $prod['last_event_age_seconds'] ?? null,
                // F204: estado real de Zigbee2MQTT (bridge-watch), aditivo.
                'bridge_state' => $prod['bridge_state'] ?? null,
                'bridge_state_at' => $prod['bridge_state_at'] ?? null,
                'z2m_online' => isset($prod['bridge_state'])
                    && strtolower((string) $prod['bridge_state']) === 'online',
                'pipelines' => $pipelines,
                'warnings' => $warnings,
            ];
            // F153: dispositivos que la BD asigna a una antena y que la antena
            // no lista. Sale de la caché que refresca el worker de transferencias
            // (sin abrir MQTT aquí).
            try {
                $consistency = (new \App\Domain\Zigbee\ZigbeeAntennaConsistency(PdoFactory::make()))
                    ->all(['cache' => true]);
                $orphans = [];
                foreach ($consistency['antennas'] as $item) {
                    foreach (\App\Domain\Zigbee\ZigbeeAntennaConsistency::orphans($item) as $device) {
                        $orphans[] = [
                            'antenna' => (string) ($item['antenna']['code'] ?? ''),
                            'label' => (string) ($device['label'] ?? ''),
                            'ieee' => (string) ($device['ieee'] ?? ''),
                            'state' => (string) ($device['state'] ?? ''),
                        ];
                    }
                }
                $checks['zigbee']['consistency'] = [
                    'status' => $orphans === [] ? 'ok' : 'warning',
                    'orphans' => $orphans,
                    'antennas' => array_map(static function (array $item): array {
                        return [
                            'code' => (string) ($item['antenna']['code'] ?? ''),
                            'ok' => $item['ok'] ?? null,
                            'checked_at' => $item['checked_at'] ?? null,
                            'counts' => $item['counts'] ?? [],
                        ];
                    }, $consistency['antennas']),
                ];
                if ($orphans !== []) {
                    $checks['zigbee']['status'] = $checks['zigbee']['status'] === 'ok' ? 'warning' : $checks['zigbee']['status'];
                    $checks['zigbee']['warnings'][] = count($orphans) . ' dispositivo(s) sin antena real';
                }
            } catch (\Throwable $e) {
                $checks['zigbee']['consistency'] = ['status' => 'unknown', 'message' => $e->getMessage()];
            }
        } catch (\Throwable $e) {
            $checks['zigbee'] = ['status' => 'error', 'message' => $e->getMessage()];
            $allOk = false;
        }

        // F139.1: estado de la autoridad del radar. Solo lectura de ficheros y
        // configuración: no sondea dispositivos ni escribe.
        $checks['radar_authority'] = (function (): array {
            $mode = \App\Domain\Radar\RadarAuthority::mode();
            $rooms = \App\Domain\Radar\RadarAuthority::rooms();
            $out = [
                'enabled' => \App\Domain\Radar\RadarAuthority::enabled(),
                'mode' => $mode,
                'rooms' => $rooms,
                'store_dir' => \App\Domain\Radar\RadarStateStore::defaultDir(),
                'store_readable' => is_dir(\App\Domain\Radar\RadarStateStore::defaultDir()),
                // F142.1: modo solicitado vs aplicado. `enforce` sin allowlist
                // degrada a shadow; el health debe decirlo explícitamente.
                'distance_consistency' => \App\Domain\Radar\RadarDistanceConsistencyControl::healthBlock(),
                'snapshots' => [],
            ];
            if ($mode === \App\Domain\Radar\RadarAuthority::MODE_OFF) {
                return $out;
            }
            try {
                $provider = \App\Infrastructure\Sensors\RadarAssessmentProvider::make(\App\Infrastructure\Db\PdoFactory::make());
                foreach ($rooms as $roomId) {
                    $snapshot = $provider->forRoom($roomId);
                    $out['snapshots'][] = [
                        'room_id' => $roomId,
                        'revision' => $provider->revisionForRoom($roomId),
                        'level' => $snapshot['level'] ?? null,
                        'health' => $snapshot['health'] ?? null,
                        'last_frame_age_seconds' => $snapshot['last_frame_age_seconds'] ?? null,
                        'distance_consistency' => is_array($snapshot['distance_consistency'] ?? null)
                            ? ($snapshot['distance_consistency']['status'] ?? null) : null,
                        'mode' => \App\Domain\Radar\RadarDistanceConsistencyControl::effectiveMode($roomId),
                    ];
                }
            } catch (\Throwable $e) {
                $out['error'] = $e->getMessage();
            }
            return $out;
        })();

        // F141: cámaras del hotel. Informativo: no degrada el health global por
        // una cámara IP externa caída, pero se expone el estado operativo.
        try {
            $hotel = (new \App\Domain\HotelCameras\HotelCameraRepository($pdo))->healthSummary();
            $checks['hotel_cameras'] = [
                'status' => ((int) ($hotel['clips_failed'] ?? 0) > 0) ? 'warning' : 'ok',
                'summary' => $hotel,
                'worker_running' => trim((string) @shell_exec(
                    'pgrep -f ' . escapeshellarg('php.*bin/hotel-camera-recorder') . ' 2>/dev/null'
                )) !== '',
            ];
        } catch (\Throwable $e) {
            $checks['hotel_cameras'] = ['status' => 'unknown', 'message' => $e->getMessage()];
        }

        // F193: almacén remoto de clips. Solo lectura: una consulta local y una
        // llamada `df` al nodo (misma conexión SSH que usa la API).
        $checks['hotel_clip_storage'] = (function () use ($pdo): array {
            $mode = \App\Domain\HotelCameras\HotelClipStoreFactory::mode();
            $out = [
                'mode' => $mode,
                'status' => 'ok',
                'reachable' => null,
                'queued_clips' => 0,
                'queued_bytes' => 0,
                'failed' => 0,
                'remote_clips' => 0,
                'compressed_clips' => 0,
                'free_bytes' => null,
                'total_bytes' => null,
                'last_upload_at' => null,
                'last_compress_at' => null,
                'degraded' => false,
            ];
            try {
                $summary = (new \App\Domain\HotelCameras\HotelCameraRepository($pdo))->storageSummary();
                foreach (['queued_clips', 'queued_bytes', 'failed', 'remote', 'compressed'] as $k) {
                    $map = ['remote' => 'remote_clips', 'compressed' => 'compressed_clips'];
                    $out[$map[$k] ?? $k] = (int) ($summary[$k] ?? 0);
                }
                $out['last_upload_at'] = $summary['last_upload_at'] ?? null;
                $out['last_compress_at'] = $summary['last_compress_at'] ?? null;
            } catch (\Throwable $e) {
                $out['status'] = 'unknown';
                $out['error'] = $e->getMessage();
                return $out;
            }
            if ($mode === \App\Domain\HotelCameras\HotelClipStore::MODE_LOCAL) {
                $out['status'] = 'disabled';
                return $out;
            }
            $df = \App\Domain\HotelCameras\HotelClipStoreFactory::make(dirname(__DIR__, 2))->df();
            $out['reachable'] = $df !== null;
            if ($df !== null) {
                $out['free_bytes'] = $df['free_bytes'];
                $out['total_bytes'] = $df['total_bytes'];
                if ($df['total_bytes'] > 0 && ($df['free_bytes'] / $df['total_bytes']) < 0.15) {
                    $out['status'] = 'warning';
                    $out['reason'] = 'low_disk';
                }
            } else {
                $out['status'] = 'warning';
                $out['reason'] = 'store_unreachable';
            }
            $maxQueueMb = Config::getInt('HOTEL_CAMERA_UPLOAD_MAX_QUEUE_MB', 2048) ?? 2048;
            if ($out['queued_bytes'] > $maxQueueMb * 1024 * 1024) {
                $out['status'] = 'warning';
                $out['reason'] = 'upload_queue_over_limit';
            }
            if ($out['failed'] > 0) {
                $out['status'] = 'warning';
                $out['reason'] = $out['reason'] ?? 'upload_failed';
            }
            $out['degraded'] = $out['status'] !== 'ok';
            return $out;
        })();

        $httpStatus = 200;  // Always 200 — the 'status' field carries healthy/degraded
        return Response::json($httpStatus, [            'status' => $allOk ? 'healthy' : 'degraded',
            'time'   => Clock::nowIsoUtcMillis(),
            'checks' => $checks,
        ]);
    }
}

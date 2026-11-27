<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

/**
 * ZigbeePackTransferEnginePlanner — F150.
 *
 * Decide, sin tocar MQTT, BD ni ficheros, cuál es el siguiente paso de una
 * transferencia de pack y de cada dispositivo. La usan el motor y los tests.
 *
 * Fases globales:
 *   PREFLIGHT → WINDOW_OPENING → WAITING_DEVICES → ADOPTING → VERIFYING
 *   → SOURCE_CLEANUP → WINDOW_CLOSING → DONE
 *
 * Fases por dispositivo:
 *   PENDING → WAITING → JOINED → INTERVIEW → READY → RENAMED → ADOPTED
 *   → VERIFIED → CLEANED   (o FAILED / NOT_SEEN)
 */
final class ZigbeePackTransferEnginePlanner
{
    public const PHASE_PREFLIGHT = 'PREFLIGHT';
    public const PHASE_WINDOW_OPENING = 'WINDOW_OPENING';
    public const PHASE_WAITING = 'WAITING_DEVICES';
    public const PHASE_ADOPTING = 'ADOPTING';
    public const PHASE_VERIFYING = 'VERIFYING';
    public const PHASE_SOURCE_CLEANUP = 'SOURCE_CLEANUP';
    public const PHASE_WINDOW_CLOSING = 'WINDOW_CLOSING';
    public const PHASE_DONE = 'DONE';

    public const D_PENDING = 'PENDING';
    public const D_WAITING = 'WAITING';
    public const D_JOINED = 'JOINED';
    public const D_INTERVIEW = 'INTERVIEW';
    public const D_READY = 'READY';
    public const D_RENAMED = 'RENAMED';
    public const D_ADOPTED = 'ADOPTED';
    public const D_VERIFIED = 'VERIFIED';
    public const D_CLEANED = 'CLEANED';
    public const D_FAILED = 'FAILED';
    public const D_NOT_SEEN = 'NOT_SEEN';

    /**
     * F153.6: la retirada del origen espera a que esa antena vuelva a estar
     * conectada. No es un fallo ni un "origen limpio": no bloquea el cierre.
     */
    public const CLEANUP_AWAITING_SOURCE = 'AWAITING_SOURCE';

    /**
     * Siguiente paso de un dispositivo.
     *
     * @param array<string,mixed> $row fila de `zigbee_pack_transfer_devices`
     * @param array<string,mixed>|null $plan salida del planificador para ese IEEE
     * @param array{
     *   in_bridge?:bool,
     *   interview_complete?:bool,
     *   window_expired?:bool,
     *   force_close?:bool,
     *   device_seen?:bool,
     *   live?:bool,
     *   listed?:bool,
     *   left?:bool,
     *   physical_required?:bool,
     *   verify_expired?:bool,
     *   bridge_ok?:bool
     * } $opts
     * @return array{action:string,phase:string,status:?string,error_code:?string,error_message:?string,verify_state:?string}
     */
    public static function decideDevice(array $row, ?array $plan, array $opts): array
    {
        $status = strtoupper((string) ($row['status'] ?? 'PENDING'));
        $verifyState = strtoupper((string) ($row['verify_state'] ?? 'PENDING'));
        $inBridge = (bool) ($opts['in_bridge'] ?? false);
        $interviewComplete = (bool) ($opts['interview_complete'] ?? false);
        $expired = (bool) ($opts['window_expired'] ?? false);
        $forceClose = (bool) ($opts['force_close'] ?? false);
        $deviceSeen = (bool) ($opts['device_seen'] ?? false);
        $verifyExpired = (bool) ($opts['verify_expired'] ?? false);
        // Sin lectura de la antena no se puede concluir "no apareció".
        $bridgeOk = (bool) ($opts['bridge_ok'] ?? true);

        $base = [
            'action' => 'none',
            'phase' => (string) ($row['phase'] ?? self::D_PENDING),
            'status' => null,
            'error_code' => null,
            'error_message' => null,
            'verify_state' => null,
        ];

        if (in_array($status, ['FAILED', 'NOT_SEEN'], true)) {
            return $base;
        }

        if (in_array($status, ['ADOPTED', 'SKIPPED'], true)) {
            // F153: la verificación deja de ser "apareció" y pasa a ser "la
            // antena lo lista y el dispositivo ha hablado de verdad". Una
            // ausencia posterior (`device_leave`) manda sobre todo lo demás.
            $listed = (bool) ($opts['listed'] ?? false);
            $live = (bool) ($opts['live'] ?? $deviceSeen);
            $left = (bool) ($opts['left'] ?? false);
            $physical = (bool) ($opts['physical_required'] ?? false);

            if ($verifyState === 'LOST') {
                return $base;
            }
            if ($left) {
                return [
                    'action' => 'lost',
                    'phase' => self::D_ADOPTED,
                    'status' => null,
                    'error_code' => 'device_lost',
                    'error_message' => 'salió de la red después de vincularse',
                    'verify_state' => 'LOST',
                ];
            }
            if (in_array($verifyState, ['VERIFIED_LIVE', 'VERIFIED'], true)) {
                return $base;
            }
            if ($live) {
                return [
                    'action' => 'verify_live',
                    'phase' => self::D_VERIFIED,
                    'status' => null,
                    'error_code' => null,
                    'error_message' => null,
                    'verify_state' => 'VERIFIED_LIVE',
                ];
            }
            if ($listed && $physical) {
                // Dispositivo que duerme: no puede demostrarse por push. Se pide
                // una acción física y se queda esperando, sin darlo por bueno.
                if ($verifyState === 'AWAITING_PHYSICAL') {
                    return $base;
                }
                return [
                    'action' => 'await_physical',
                    'phase' => self::D_ADOPTED,
                    'status' => null,
                    'error_code' => 'awaiting_physical_proof',
                    'error_message' => 'abre y cierra el imán para confirmar que sigue emparejado',
                    'verify_state' => 'AWAITING_PHYSICAL',
                ];
            }
            if ($listed) {
                if ($verifyState === 'LISTED') {
                    return $base;
                }
                return [
                    'action' => 'listed',
                    'phase' => self::D_ADOPTED,
                    'status' => null,
                    'error_code' => null,
                    'error_message' => null,
                    'verify_state' => 'LISTED',
                ];
            }
            if ($verifyExpired) {
                return [
                    'action' => 'unverified',
                    'phase' => (string) ($row['phase'] ?? self::D_ADOPTED),
                    'status' => null,
                    'error_code' => null,
                    'error_message' => null,
                    'verify_state' => 'UNVERIFIED',
                ];
            }
            return $base;
        }

        if ($plan === null) {
            if ($inBridge) {
                return [
                    'action' => 'detected',
                    'phase' => self::D_JOINED,
                    'status' => 'DETECTED',
                    'error_code' => null,
                    'error_message' => null,
                    'verify_state' => null,
                ];
            }
            if (($expired || $forceClose) && $bridgeOk) {
                return [
                    'action' => 'not_seen',
                    'phase' => self::D_NOT_SEEN,
                    'status' => 'NOT_SEEN',
                    'error_code' => 'device_not_seen',
                    'error_message' => 'no apareció en la antena nueva durante la ventana de emparejamiento',
                    'verify_state' => null,
                ];
            }
            return ['action' => 'wait'] + $base;
        }

        $planStatus = strtolower((string) ($plan['status'] ?? ''));

        if ($planStatus === ZigbeePackTransferPlanner::ERROR) {
            return [
                'action' => 'fail',
                'phase' => self::D_FAILED,
                'status' => 'FAILED',
                'error_code' => (string) ($plan['error_code'] ?? 'plan_error'),
                'error_message' => (string) ($plan['error_message'] ?? 'error de planificación'),
                'verify_state' => null,
            ];
        }

        if ($planStatus === ZigbeePackTransferPlanner::SKIP) {
            return [
                'action' => 'already',
                'phase' => self::D_ADOPTED,
                'status' => 'SKIPPED',
                'error_code' => null,
                'error_message' => null,
                'verify_state' => null,
            ];
        }

        if ($planStatus === ZigbeePackTransferPlanner::WAIT) {
            if (!$inBridge) {
                if (($expired || $forceClose) && $bridgeOk) {
                    return [
                        'action' => 'not_seen',
                        'phase' => self::D_NOT_SEEN,
                        'status' => 'NOT_SEEN',
                        'error_code' => 'device_not_seen',
                        'error_message' => 'no apareció en la antena nueva durante la ventana de emparejamiento',
                        'verify_state' => null,
                    ];
                }
                return ['action' => 'wait'] + $base;
            }
            if (!$interviewComplete) {
                return [
                    'action' => 'interview_incomplete',
                    'phase' => self::D_INTERVIEW,
                    'status' => 'DETECTED',
                    'error_code' => 'interview_incomplete',
                    'error_message' => 'el dispositivo apareció pero aún no completó la entrevista',
                    'verify_state' => null,
                ];
            }
            // Entrevista terminada: el planificador volverá a decir ADOPT en la
            // siguiente pasada; aquí ya se puede actuar.
            $planStatus = ZigbeePackTransferPlanner::ADOPT;
        }

        if ($planStatus !== ZigbeePackTransferPlanner::ADOPT) {
            return ['action' => 'wait'] + $base;
        }

        $current = trim((string) ($plan['current_friendly'] ?? ''));
        $desired = trim((string) ($plan['desired_friendly'] ?? ''));
        if ($current !== '' && $desired !== '' && $current !== $desired) {
            return [
                'action' => 'rename',
                'phase' => self::D_READY,
                'status' => null,
                'error_code' => null,
                'error_message' => null,
                'verify_state' => null,
            ];
        }

        return [
            'action' => 'adopt',
            'phase' => self::D_READY,
            'status' => null,
            'error_code' => null,
            'error_message' => null,
            'verify_state' => null,
        ];
    }

    /**
     * Estado global de la transferencia.
     *
     * @param list<array<string,mixed>> $devices
     * @param array{
     *   window_expired?:bool,
     *   force_close?:bool,
     *   cleanup_pending?:bool,
     *   window_close_pending?:bool,
     *   verify_grace_expired?:bool
     * } $opts
     * @return array{status:string,phase:string,adopted:int,skipped:int,failed:int,pending:int,lost:int}
     */
    public static function decideTransfer(array $devices, array $opts): array
    {
        $adopted = 0;
        $skipped = 0;
        $failed = 0;
        $open = 0;
        $verifyPending = 0;
        $lost = 0;
        // F153.6: solo bloquea la limpieza que de verdad está intentándose. Un
        // origen desconectado (`AWAITING_SOURCE`) espera sin frenar el cierre.
        $cleanupBlocking = 0;

        foreach ($devices as $row) {
            $status = strtoupper((string) ($row['status'] ?? 'PENDING'));
            $verify = strtoupper((string) ($row['verify_state'] ?? 'PENDING'));
            if (array_key_exists('source_cleanup_state', $row)
                && in_array($status, ['ADOPTED', 'SKIPPED'], true)
                && in_array(
                    strtoupper((string) ($row['source_cleanup_state'] ?? '')),
                    ['PENDING', 'DEFERRED', 'UNCONFIRMED'],
                    true
                )
            ) {
                $cleanupBlocking++;
            }
            if ($status === 'ADOPTED') {
                $adopted++;
                if ($verify === 'LOST') {
                    $lost++;
                } elseif (!in_array($verify, ['VERIFIED_LIVE', 'VERIFIED'], true)) {
                    $verifyPending++;
                }
            } elseif ($status === 'SKIPPED') {
                $skipped++;
                if ($verify === 'LOST') {
                    $lost++;
                } elseif (!in_array($verify, ['VERIFIED_LIVE', 'VERIFIED'], true)) {
                    $verifyPending++;
                }
            } elseif (in_array($status, ['FAILED', 'NOT_SEEN'], true)) {
                $failed++;
            } else {
                $open++;
            }
        }

        $expired = (bool) ($opts['window_expired'] ?? false);
        $forceClose = (bool) ($opts['force_close'] ?? false);
        $cleanupPending = (bool) ($opts['cleanup_pending'] ?? false) || $cleanupBlocking > 0;
        $closePending = (bool) ($opts['window_close_pending'] ?? false);
        $graceExpired = (bool) ($opts['verify_grace_expired'] ?? false);

        // Con dispositivos aún abiertos y ventana vigente, se sigue esperando.
        if ($open > 0 && !$expired && !$forceClose) {
            return [
                'status' => 'IN_PROGRESS',
                'phase' => $adopted + $skipped > 0 ? self::PHASE_ADOPTING : self::PHASE_WAITING,
                'adopted' => $adopted,
                'skipped' => $skipped,
                'failed' => $failed,
                'pending' => $open,
                'lost' => $lost,
            ];
        }

        // Ventana cerrada (caducada o forzada): lo que no apareció queda fuera.
        if ($open > 0) {
            $failed += $open;
            $open = 0;
        }

        // F153: un dispositivo que salió de la red ya no está "vinculado".
        if ($lost > 0) {
            return [
                'status' => 'PARTIAL',
                'phase' => $closePending ? self::PHASE_DONE : self::PHASE_WINDOW_CLOSING,
                'adopted' => $adopted,
                'skipped' => $skipped,
                'failed' => $failed + $lost,
                'pending' => 0,
                'lost' => $lost,
            ];
        }

        if ($failed > 0) {
            return [
                'status' => 'PARTIAL',
                'phase' => $closePending ? self::PHASE_DONE : self::PHASE_WINDOW_CLOSING,
                'adopted' => $adopted,
                'skipped' => $skipped,
                'failed' => $failed,
                'pending' => 0,
                'lost' => 0,
            ];
        }

        if ($cleanupPending) {
            return [
                'status' => 'IN_PROGRESS',
                'phase' => self::PHASE_SOURCE_CLEANUP,
                'adopted' => $adopted,
                'skipped' => $skipped,
                'failed' => 0,
                'pending' => 0,
                'lost' => 0,
            ];
        }

        if ($verifyPending > 0) {
            // F153: sin dato real no se cierra como completado. Se queda
            // "pendiente de verificación" y la reverificación diferida decide.
            return [
                'status' => $graceExpired ? 'PARTIAL' : 'PENDING_VERIFICATION',
                'phase' => $graceExpired ? self::PHASE_DONE : self::PHASE_VERIFYING,
                'adopted' => $adopted,
                'skipped' => $skipped,
                'failed' => 0,
                'pending' => 0,
                'lost' => 0,
            ];
        }

        return [
            'status' => $closePending ? 'IN_PROGRESS' : 'COMPLETED',
            'phase' => $closePending ? self::PHASE_WINDOW_CLOSING : self::PHASE_DONE,
            'adopted' => $adopted,
            'skipped' => $skipped,
            'failed' => 0,
            'pending' => 0,
            'lost' => 0,
        ];
    }

    /**
     * F153: estado global tras una reverificación diferida.
     *
     * Se basa solo en las filas del dispositivo (puro). Un `LOST` manda:
     * la transferencia queda degradada aunque el resto esté perfecto.
     *
     * @param list<array<string,mixed>> $devices
     * @return array{status:string,phase:string,lost:int,unverified:int,total:int}
     */
    public static function decidePostCheck(array $devices, bool $graceExpired): array
    {
        $lost = 0;
        $unverified = 0;
        $total = 0;
        foreach ($devices as $row) {
            $status = strtoupper((string) ($row['status'] ?? ''));
            if (!in_array($status, ['ADOPTED', 'SKIPPED'], true)) {
                continue;
            }
            $total++;
            $verify = strtoupper((string) ($row['verify_state'] ?? 'PENDING'));
            if ($verify === 'LOST') {
                $lost++;
            } elseif (!in_array($verify, ['VERIFIED_LIVE', 'VERIFIED'], true)) {
                $unverified++;
            }
        }
        if ($lost > 0) {
            return ['status' => 'DEGRADED', 'phase' => self::PHASE_DONE, 'lost' => $lost, 'unverified' => $unverified, 'total' => $total];
        }
        if ($total > 0 && $unverified === 0) {
            return ['status' => 'COMPLETED', 'phase' => self::PHASE_DONE, 'lost' => 0, 'unverified' => 0, 'total' => $total];
        }
        return [
            'status' => $graceExpired ? 'PARTIAL' : 'PENDING_VERIFICATION',
            'phase' => $graceExpired ? self::PHASE_DONE : self::PHASE_VERIFYING,
            'lost' => 0,
            'unverified' => $unverified,
            'total' => $total,
        ];
    }

    /**
     * F153.1: veredicto de la limpieza de la antena de origen.
     *
     * Regla: la prueba de que ya no está es que la antena de origen no lo
     * liste. La confirmación del `device:remove` es un plus, no un requisito:
     * Zigbee2MQTT a veces no la devuelve aunque el dispositivo ya no esté.
     * Si no se puede releer el origen o sigue listándolo, se reintenta con un
     * tope para no inundar el registro.
     *
     * @return array{state:string,error:?string,message:string}
     */
    public static function decideCleanup(?bool $stillListed, bool $removeOk, int $attempts, int $maxAttempts = 5): array
    {
        $final = $attempts >= max(1, $maxAttempts);
        if ($stillListed === false) {
            return [
                'state' => 'DONE',
                'error' => null,
                'message' => $removeOk
                    ? 'retirado de la antena anterior (confirmado)'
                    : 'la antena anterior ya no lo lista; no confirmó la retirada',
            ];
        }
        if ($final) {
            return [
                'state' => 'FAILED',
                'error' => $stillListed === true
                    ? 'la antena de origen sigue listando el dispositivo tras ' . $attempts . ' intentos'
                    : 'no se pudo releer la antena de origen tras ' . $attempts . ' intentos',
                'message' => 'limpieza del origen abandonada tras ' . $attempts . ' intentos',
            ];
        }
        return [
            'state' => 'UNCONFIRMED',
            'error' => $stillListed === true
                ? 'la antena de origen todavía lista el dispositivo'
                : 'no se pudo releer la antena de origen',
            'message' => $stillListed === true
                ? 'no se pudo confirmar la retirada: la antena anterior aún lo lista'
                : 'retirada sin confirmar: no se pudo releer la antena anterior',
        ];
    }

    /**
     * Fase global cuando todavía no se está cerrando nada.
     *
     * @param list<array<string,mixed>> $devices
     */
    public static function initialPhase(array $devices): string    {
        foreach ($devices as $row) {
            $status = strtoupper((string) ($row['status'] ?? 'PENDING'));
            if (in_array($status, ['ADOPTED', 'SKIPPED'], true)) {
                return self::PHASE_ADOPTING;
            }
        }
        return self::PHASE_WAITING;
    }
}

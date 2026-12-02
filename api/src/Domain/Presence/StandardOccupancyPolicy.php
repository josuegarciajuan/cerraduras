<?php
declare(strict_types=1);

namespace App\Domain\Presence;

/**
 * StandardOccupancyPolicy — F138.
 *
 * Motor único de ocupación para TODAS las habitaciones STANDARD. No hay una
 * rama "hotelera" separada: QR, llave, ficha, puerta y radar alimentan el mismo
 * estado. Las estancias son contexto de negocio, no otra política.
 *
 * Principios:
 *   - DP1 PRESENT es la señal principal; no exige DP9.
 *   - DP9 es auxiliar: no crea ausencia ni apaga una sala ocupada.
 *   - Silencio/gap/config cambiada = incertidumbre, nunca vacío.
 *   - La puerta abierta mantiene el umbral.
 *   - OFF solo con VACANT_CONFIRMED y guarda.
 *
 * Clase pura: sin I/O, sin reloj global, sin BD. Los plazos se expresan en ms.
 */
final class StandardOccupancyPolicy
{
    public const STATE_VACANT_CONFIRMED      = 'VACANT_CONFIRMED';
    public const STATE_ACCESS_PENDING        = 'ACCESS_PENDING';
    public const STATE_DOOR_OPEN             = 'DOOR_OPEN';
    public const STATE_ENTRY_VERIFY          = 'ENTRY_VERIFY';
    public const STATE_OCCUPIED              = 'OCCUPIED';
    public const STATE_EXIT_VERIFY           = 'EXIT_VERIFY';
    public const STATE_OCCUPANCY_UNCERTAIN   = 'OCCUPANCY_UNCERTAIN';

    public const LIGHT_ON        = 'on';
    public const LIGHT_OFF       = 'off';
    public const LIGHT_CANCEL_OFF = 'cancel_off';
    public const LIGHT_NONE      = 'none';

    public const CYCLE_ENTRY = 'entry';
    public const CYCLE_EXIT  = 'exit';

    public const HEALTH_OK          = 'ok';
    public const HEALTH_STALE       = 'stale';
    public const HEALTH_GAP         = 'gap';
    public const HEALTH_UNAVAILABLE = 'unavailable';

    public const REASON_PRESENT                 = 'presence_detected';
    public const REASON_PRESENT_THRESHOLD       = 'presence_at_threshold';
    public const REASON_PRESENT_WITHOUT_CONTEXT = 'presence_without_context';
    public const REASON_ENTRY_ABSENT_PENDING    = 'entry_absent_pending';
    public const REASON_ENTRY_TIMEOUT           = 'entry_timeout_without_presence';
    public const REASON_EXIT_CONFIRMED          = 'exit_confirmed_by_absence';
    public const REASON_ABSENCE_NO_CYCLE        = 'absence_without_exit_cycle';
    public const REASON_DOOR_OPEN               = 'door_open';
    public const REASON_DOOR_CLOSED             = 'door_closed';
    public const REASON_HEARTBEAT               = 'heartbeat_noop';
    public const REASON_RADAR_STALE             = 'radar_unavailable';
    public const REASON_UNCERTAIN               = 'occupancy_uncertain';
    public const REASON_DOOR_CLOSED_UNKNOWN     = 'door_closed_presence_unknown';

    // F139 (v2): evidencia dentro de la ventana de cortesía.
    public const REASON_ACTIVITY_IN_WINDOW      = 'activity_in_courtesy_window';
    public const REASON_EXIT_WATCH              = 'exit_watch_pending';
    public const REASON_GHOST_IGNORED           = 'ghost_presence_ignored';
    public const REASON_GHOST_SUSTAINED         = 'ghost_presence_sustained';
    public const REASON_REVERTED                = 'occupancy_reverted';
    public const REASON_UNCERTAIN_RESOLVED      = 'uncertain_resolved_by_silence';
    public const REASON_UNCERTAIN_RESOLVED_DOOR = 'uncertain_resolved_by_door_cycle';
    // F179: el radar dejó de publicar y lo último que reportó fue ausencia.
    public const REASON_RADAR_SILENCE_ABSENT   = 'radar_silence_absence';
    // F179: incertidumbre sin entrada confirmada, resuelta por ciclo de puerta.
    public const REASON_ENTRY_CYCLE_CLEARED    = 'entry_cycle_cleared';
    public const REASON_RADAR_GAP               = 'radar_gap_invalidates_window';
    // F139: salida por fases (pendiente → residuo → calma → vacío).
    public const REASON_EXIT_RESIDUAL           = 'exit_residual_presence';
    public const REASON_EXIT_QUIET              = 'exit_quiet_window';
    public const REASON_EXIT_UNCONFIRMED        = 'exit_unconfirmed';
    public const REASON_EXIT_SILENCE_WAIT       = 'exit_silence_absence_pending';
    public const REASON_ACCESS_PENDING          = 'credential_pending';
    public const REASON_DEGRADED_DOOR           = 'door_sensor_untrusted';
    // F180: el sensor repitió el valor de puerta (rebote/república cacheada).
    // No es una transición y no puede cambiar el sentido del ciclo.
    public const REASON_DOOR_REPEAT              = 'door_repeat_ignored';
    // F202: puerta abierta durante mucho tiempo con ausencia sostenida del
    // radar. La sala está vacía aunque no haya ciclo de puerta.
    public const REASON_DOOR_OPEN_LONG_ABSENCE   = 'door_open_long_absence';

    /**
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public static function decide(array $in): array
    {
        if (self::isV2($in)) {
            return self::decideV2($in);
        }

        $state = self::normalizeState((string) ($in['state'] ?? ''));
        $presence = self::normalizePresence((string) ($in['presence'] ?? ''));
        $sensor = strtoupper((string) ($in['sensor'] ?? ''));
        $value = strtoupper((string) ($in['value'] ?? ''));
        $door = strtoupper((string) ($in['door_state'] ?? IotSession::DOOR_UNKNOWN));
        $cycle = strtolower((string) ($in['cycle_kind'] ?? ''));
        $now = (int) ($in['now_ms'] ?? 0);
        $entryWindow = max(1000, (int) ($in['entry_window_ms'] ?? 20000));
        $presenceGuard = max(0, (int) ($in['presence_guard_ms'] ?? 400));
        $vacancyGuard = max(1000, (int) ($in['vacancy_guard_ms'] ?? 10000));
        $activeStay = (bool) ($in['active_stay'] ?? false);
        $accessContext = (bool) ($in['access_context'] ?? false);
        $recentOpen = (bool) ($in['recent_open'] ?? false);
        $recentClose = (bool) ($in['recent_close'] ?? false);
        $entryConfirmed = (bool) ($in['entry_confirmed'] ?? false);
        $isRepeat = (bool) ($in['is_repeat'] ?? false);
        $doorRepeat = (bool) ($in['door_repeat'] ?? false);
        // F180: entrada acreditada por sensores (habitación sin estancia).
        $entryCredited = (bool) ($in['entry_evidence'] ?? false);

        $doorOpen = $door === IotSession::DOOR_OPEN;
        $hasContext = $activeStay || $accessContext || $doorOpen || $recentOpen;

        $out = self::base($state, $presence, $cycle, $in);
        $out['light'] = self::LIGHT_NONE;
        $out['reason'] = null;
        $out['confirmed_entry'] = false;
        $out['confirmed_exit'] = false;

        if ($sensor === PresenceEvent::SENSOR_PROXIMITY) {
            if ($value === PresenceEvent::VALUE_OPEN) {
                // F180: una apertura repetida (rebote del contacto) o una
                // apertura con la puerta ya abierta NO es una transición. Antes
                // se reclasificaba la entrada como salida y la habitación se
                // vaciaba sin que nadie hubiera salido (HOTEL1, 2026-11-25).
                if ($doorRepeat || $doorOpen || $state === self::STATE_DOOR_OPEN) {
                    $out['state'] = self::STATE_DOOR_OPEN;
                    $out['door_state'] = IotSession::DOOR_OPEN;
                    $out['cycle_kind'] = $cycle !== '' ? $cycle : null;
                    $out['light'] = self::LIGHT_CANCEL_OFF;
                    $out['entry_deadline_ms'] = null;
                    $out['vacancy_deadline_ms'] = null;
                    $out['uncertain_since_ms'] = null;
                    $out['reason'] = self::REASON_DOOR_REPEAT;
                    return $out;
                }
                // F180: el sentido del ciclo se decide al abrir y solo puede ser
                // salida si antes de abrir consta que había alguien dentro:
                // sala ocupada o incertidumbre con entrada acreditada.
                $cycle = in_array($state, [self::STATE_OCCUPIED, self::STATE_EXIT_VERIFY], true)
                    || ($state === self::STATE_OCCUPANCY_UNCERTAIN && ($entryConfirmed || $entryCredited))
                    ? self::CYCLE_EXIT : self::CYCLE_ENTRY;
                $out['state'] = self::STATE_DOOR_OPEN;
                $out['door_state'] = IotSession::DOOR_OPEN;
                $out['cycle_kind'] = $cycle;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['entry_deadline_ms'] = null;
                $out['vacancy_deadline_ms'] = null;
                $out['uncertain_since_ms'] = null;
                $out['reason'] = self::REASON_DOOR_OPEN;
                return $out;
            }
            if ($value === PresenceEvent::VALUE_CLOSED) {
                $out['door_state'] = IotSession::DOOR_CLOSED;
                if ($state === self::STATE_DOOR_OPEN || $state === self::STATE_ACCESS_PENDING) {
                    if ($presence === IotSession::PRESENCE_PRESENT) {
                        $out['state'] = self::STATE_OCCUPIED;
                        // Si el ciclo era de salida, se conserva durante una
                        // ventana corta: una ausencia inmediata tras cerrar es
                        // compatible con que la persona haya salido.
                        $out['cycle_kind'] = $cycle === self::CYCLE_EXIT ? self::CYCLE_EXIT : null;
                        $out['entry_deadline_ms'] = null;
                        $out['vacancy_deadline_ms'] = null;
                        $out['light'] = self::LIGHT_CANCEL_OFF;
                        $out['confirmed_entry'] = !$entryConfirmed;
                        $out['reason'] = self::REASON_DOOR_CLOSED;
                        return $out;
                    }
                    if ($cycle === self::CYCLE_EXIT || $state === self::STATE_EXIT_VERIFY) {
                        $out['state'] = self::STATE_EXIT_VERIFY;
                        $out['vacancy_deadline_ms'] = $now + $vacancyGuard;
                        $out['entry_deadline_ms'] = null;
                        $out['light'] = self::LIGHT_ON;
                        $out['reason'] = self::REASON_DOOR_CLOSED;
                        return $out;
                    }
                    if ($presence === IotSession::PRESENCE_ABSENT) {
                        $out['state'] = self::STATE_ENTRY_VERIFY;
                        $out['entry_deadline_ms'] = $now + $entryWindow;
                        $out['vacancy_deadline_ms'] = null;
                        $out['light'] = self::LIGHT_ON;
                        $out['reason'] = self::REASON_ENTRY_ABSENT_PENDING;
                        return $out;
                    }
                    $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                    $out['uncertain_since_ms'] = $now;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_DOOR_CLOSED_UNKNOWN;
                    return $out;
                }
                return $out;
            }
        }

        if ($sensor === PresenceEvent::SENSOR_PRESENCE) {
            if ($value === PresenceEvent::VALUE_PRESENT) {
                $out['presence'] = IotSession::PRESENCE_PRESENT;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                if ($isRepeat || $presence === IotSession::PRESENCE_PRESENT) {
                    if ($state === self::STATE_OCCUPIED
                        || $state === self::STATE_DOOR_OPEN
                        || $state === self::STATE_ENTRY_VERIFY
                        || $state === self::STATE_EXIT_VERIFY
                        || $state === self::STATE_ACCESS_PENDING
                    ) {
                        $out['reason'] = self::REASON_HEARTBEAT;
                        return $out;
                    }
                }
                if ($state === self::STATE_DOOR_OPEN) {
                    $out['reason'] = self::REASON_PRESENT_THRESHOLD;
                    return $out;
                }
                if (in_array($state, [self::STATE_ENTRY_VERIFY, self::STATE_EXIT_VERIFY, self::STATE_ACCESS_PENDING, self::STATE_OCCUPIED], true)) {
                    $out['state'] = self::STATE_OCCUPIED;
                    $out['entry_deadline_ms'] = null;
                    $out['vacancy_deadline_ms'] = null;
                    $out['uncertain_since_ms'] = null;
                    $out['cycle_kind'] = null;
                    $out['confirmed_entry'] = !$entryConfirmed;
                    $out['reason'] = self::REASON_PRESENT;
                    return $out;
                }
                if ($hasContext) {
                    $out['state'] = self::STATE_OCCUPIED;
                    $out['entry_deadline_ms'] = null;
                    $out['vacancy_deadline_ms'] = null;
                    $out['uncertain_since_ms'] = null;
                    $out['confirmed_entry'] = !$entryConfirmed;
                    $out['reason'] = self::REASON_PRESENT;
                    return $out;
                }
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $now;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['reason'] = self::REASON_PRESENT_WITHOUT_CONTEXT;
                return $out;
            }

            if ($value === PresenceEvent::VALUE_ABSENT) {
                $out['presence'] = IotSession::PRESENCE_ABSENT;
                if ($isRepeat || $presence === IotSession::PRESENCE_ABSENT) {
                    // Un heartbeat ABSENT no reinicia plazos ni confirma vacío.
                    if (in_array($state, [self::STATE_OCCUPIED, self::STATE_ENTRY_VERIFY, self::STATE_EXIT_VERIFY, self::STATE_DOOR_OPEN], true)) {
                        $out['light'] = self::LIGHT_ON;
                    }
                    $out['reason'] = self::REASON_HEARTBEAT;
                    return $out;
                }
                if ($state === self::STATE_ACCESS_PENDING) {
                    $out['state'] = self::STATE_ACCESS_PENDING;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_ACCESS_PENDING;
                    return $out;
                }

                if ($state === self::STATE_ENTRY_VERIFY) {
                    $out['entry_deadline_ms'] = $out['entry_deadline_ms'] ?? ($now + $entryWindow);
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_ENTRY_ABSENT_PENDING;
                    return $out;
                }
                if ($state === self::STATE_DOOR_OPEN) {
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_ENTRY_ABSENT_PENDING;
                    return $out;
                }
                if ($state === self::STATE_OCCUPIED) {
                    if ($cycle === self::CYCLE_EXIT && $recentClose) {
                        $out['state'] = self::STATE_EXIT_VERIFY;
                        $out['vacancy_deadline_ms'] = $now + $vacancyGuard;
                        $out['light'] = self::LIGHT_ON;
                        $out['reason'] = self::REASON_EXIT_CONFIRMED;
                        return $out;
                    }
                    // Sin ciclo de salida no se vacía: puede ser una persona
                    // inmóvil o un falso negativo del radar.
                    $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                    $out['uncertain_since_ms'] = $now;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_ABSENCE_NO_CYCLE;
                    return $out;
                }
                if ($state === self::STATE_EXIT_VERIFY) {
                    $out['vacancy_deadline_ms'] = $out['vacancy_deadline_ms'] ?? ($now + $vacancyGuard);
                    $out['light'] = self::LIGHT_ON;
                    return $out;
                }
                if ($state === self::STATE_VACANT_CONFIRMED) {
                    $out['light'] = self::LIGHT_OFF;
                    return $out;
                }
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_UNCERTAIN;
                return $out;
            }
        }

        return $out;
    }

    /**
     * Resuelve plazos sin un mensaje nuevo. Es el camino autónomo del worker.
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public static function resolve(array $in): array
    {
        if (self::isV2($in)) {
            return self::resolveV2($in);
        }

        $state = self::normalizeState((string) ($in['state'] ?? ''));
        $presence = self::normalizePresence((string) ($in['presence'] ?? ''));
        $door = strtoupper((string) ($in['door_state'] ?? IotSession::DOOR_UNKNOWN));
        $health = strtolower((string) ($in['radar_health'] ?? self::HEALTH_UNAVAILABLE));
        $now = (int) ($in['now_ms'] ?? 0);
        $entryDue = self::nullableInt($in['entry_deadline_ms'] ?? null);
        $vacancyDue = self::nullableInt($in['vacancy_deadline_ms'] ?? null);
        $uncertainSince = self::nullableInt($in['uncertain_since_ms'] ?? null);
        $entryConfirmed = (bool) ($in['entry_confirmed'] ?? false);
        // F180: entrada acreditada por sensores (no por estancia).
        $entryCredited = (bool) ($in['entry_evidence'] ?? false);
        $cycle = strtolower((string) ($in['cycle_kind'] ?? ''));
        $activeStay = (bool) ($in['active_stay'] ?? false);
        $accessContext = (bool) ($in['access_context'] ?? false);
        $accessPending = (bool) ($in['access_pending'] ?? false);
        $recentOpen = (bool) ($in['recent_open'] ?? false);
        $doorOpenAbsenceMs = max(0, (int) ($in['door_open_vacancy_ms'] ?? 0));
        $lastCloseMs = self::nullableInt($in['last_close_ms'] ?? null);
        $lastOpenMs = self::nullableInt($in['last_open_ms'] ?? null);
        $lastActivityMs = self::nullableInt($in['last_activity_ms'] ?? null);
        $exitGrace = max(0, (int) ($in['close_grace_ms'] ?? 3000));
        $exitWatch = max(5000, (int) ($in['exit_watch_ms'] ?? 90000));
        $entryWindowMs = max(1000, (int) ($in['entry_window_ms'] ?? 30000));
        // F179: la ausencia es fiable si el radar está sano O si llevamos mucho
        // tiempo sin recibir nada y su última lectura fue AUSENCIA.
        $radarSilentAbsent = (bool) ($in['radar_silent_absent'] ?? false);
        $absenceReliable = $health === self::HEALTH_OK || $radarSilentAbsent;
        $absenceReason = $health === self::HEALTH_OK
            ? null
            : ($radarSilentAbsent ? self::REASON_RADAR_SILENCE_ABSENT : self::REASON_RADAR_STALE);
        // F190: la ventana de ausencia por silencio debe poder madurar dentro de
        // la verificación de salida. Antes, un radar que enmudecía justo tras
        // cerrar la puerta convertía la salida en incertidumbre a los ~4 min y
        // ya no podía vaciar nunca (HOTEL? / PROTO2, 2026-11-28). Se espera a
        // que la ausencia por silencio sea evaluable en lugar de rendirse.
        $silenceMs = max(0, (int) ($in['radar_silence_absence_ms'] ?? 300_000));
        $hasContext = $activeStay || $accessContext || $door === IotSession::DOOR_OPEN || $recentOpen;

        $out = self::base($state, $presence, $cycle, $in);
        $out['light'] = self::LIGHT_NONE;
        $out['reason'] = null;
        $out['confirmed_entry'] = false;
        $out['confirmed_exit'] = false;

        if ($state === self::STATE_ENTRY_VERIFY) {
            if ($entryDue === null || $now < $entryDue) {
                $out['light'] = self::LIGHT_ON;
                return $out;
            }
            if ($presence === IotSession::PRESENCE_PRESENT) {
                $out['state'] = self::STATE_OCCUPIED;
                $out['entry_deadline_ms'] = null;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['confirmed_entry'] = !$entryConfirmed;
                $out['reason'] = self::REASON_PRESENT;
                return $out;
            }
            if (!$hasContext || !$absenceReliable || $door !== IotSession::DOOR_CLOSED) {
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $uncertainSince ?? $now;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = $absenceReason ?? self::REASON_UNCERTAIN;
                return $out;
            }
            $out['state'] = self::STATE_VACANT_CONFIRMED;
            $out['entry_deadline_ms'] = null;
            $out['vacancy_deadline_ms'] = null;
            $out['light'] = self::LIGHT_OFF;
            $out['reason'] = $absenceReason ?? self::REASON_ENTRY_TIMEOUT;
            return $out;
        }

        if ($state === self::STATE_EXIT_VERIFY) {
            // Autocuración: una verificación de salida sin plazo (estado viejo o
            // migración a medias) no puede quedarse esperando para siempre.
            if ($vacancyDue === null) {
                $out['state'] = self::STATE_EXIT_VERIFY;
                $out['exit_phase'] = 'pending';
                $out['exit_close_ms'] = $lastCloseMs ?? $now;
                $out['vacancy_deadline_ms'] = $now + $exitGrace;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_EXIT_WATCH;
                return $out;
            }
            if ($now < $vacancyDue) {
                $out['light'] = self::LIGHT_ON;
                return $out;
            }
            if ($presence === IotSession::PRESENCE_PRESENT) {
                $out['state'] = self::STATE_OCCUPIED;
                $out['vacancy_deadline_ms'] = null;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['reason'] = self::REASON_PRESENT;
                return $out;
            }
            $exit = self::exitFinalization(
                $presence,
                $door,
                $absenceReliable,
                $absenceReason,
                $radarSilentAbsent,
                $lastActivityMs,
                $lastCloseMs,
                $silenceMs,
                $now,
                $uncertainSince
            );
            if ($exit !== null) {
                return array_merge($out, $exit);
            }
            $out['state'] = self::STATE_VACANT_CONFIRMED;
            $out['entry_deadline_ms'] = null;
            $out['vacancy_deadline_ms'] = null;
            $out['light'] = self::LIGHT_OFF;
            $out['confirmed_exit'] = true;
            $out['reason'] = self::REASON_EXIT_CONFIRMED;
            return $out;
        }

        if ($state === self::STATE_OCCUPANCY_UNCERTAIN) {
            if ($presence === IotSession::PRESENCE_PRESENT && $hasContext) {
                $out['state'] = self::STATE_OCCUPIED;
                $out['uncertain_since_ms'] = null;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['confirmed_entry'] = !$entryConfirmed;
                $out['reason'] = self::REASON_PRESENT;
                return $out;
            }
            // F143: la incertidumbre no se resuelve por silencio puro (el radar
            // puede ser mudo con una persona dentro). Se cierra con un ciclo de
            // puerta real, sin actividad después del cierre y con ausencia
            // fiable. Es el mismo criterio que usan el histórico y `exit-scan`.
            $since = $uncertainSince ?? $lastActivityMs;
            $doorCycle = $since !== null
                && $lastOpenMs !== null
                && $lastCloseMs !== null
                && $lastOpenMs > $since
                && $lastCloseMs > $lastOpenMs
                && $lastCloseMs >= $since;
            $quietAfterClose = $lastActivityMs === null || $lastCloseMs === null
                || $lastActivityMs <= $lastCloseMs;
            // F179: la incertidumbre también puede haber nacido DEL MISMO ciclo
            // de puerta (entrada no confirmada: abrir y cerrar sin presencia).
            // Exigir después una apertura nueva la dejaba atascada para siempre
            // (HOTEL1, 2026-11-25). Sin entrada confirmada la incertidumbre no
            // protege a ningún ocupante: si la ausencia es fiable AHORA, el
            // ciclo que creó esa incertidumbre la resuelve.
            $entryCycle = !$entryConfirmed && !$entryCredited
                && $lastOpenMs !== null
                && $lastCloseMs !== null
                && $lastCloseMs > $lastOpenMs
                && $uncertainSince !== null
                && $uncertainSince >= $lastCloseMs
                && ($uncertainSince - $lastCloseMs) <= ($entryWindowMs + 60000)
                && $quietAfterClose;
            $withinWatch = $lastCloseMs !== null
                && ($now - $lastCloseMs) >= $exitGrace
                && ($now - $lastCloseMs) <= $exitWatch;
            if ($absenceReliable
                && $door === IotSession::DOOR_CLOSED
                && $presence !== IotSession::PRESENCE_PRESENT
                && (($doorCycle && $withinWatch && $quietAfterClose) || $entryCycle)
            ) {
                $out['state'] = self::STATE_VACANT_CONFIRMED;
                $out['entry_deadline_ms'] = null;
                $out['vacancy_deadline_ms'] = null;
                $out['uncertain_since_ms'] = null;
                $out['light'] = self::LIGHT_OFF;
                $out['confirmed_exit'] = true;
                $out['reason'] = $doorCycle
                    ? self::REASON_UNCERTAIN_RESOLVED_DOOR
                    : self::REASON_ENTRY_CYCLE_CLEARED;
                return $out;
            }
            $out['light'] = self::LIGHT_ON;
            $out['reason'] = self::REASON_UNCERTAIN;
            return $out;
        }

        if ($state === self::STATE_OCCUPIED) {
            if ($health !== self::HEALTH_OK) {
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $uncertainSince ?? $now;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_RADAR_STALE;
                return $out;
            }
            $out['light'] = self::LIGHT_CANCEL_OFF;
            return $out;
        }

        if ($state === self::STATE_DOOR_OPEN) {
            // Autocuración: si el sensor ya dice CLOSED y la sesión quedó en
            // umbral (p. ej. por un reset o un reinicio), se resuelve con la
            // evidencia actual en vez de quedarse abierta para siempre.
            if ($door === IotSession::DOOR_CLOSED) {
                if ($presence === IotSession::PRESENCE_PRESENT) {
                    $out['state'] = self::STATE_OCCUPIED;
                    $out['light'] = self::LIGHT_CANCEL_OFF;
                    $out['reason'] = self::REASON_DOOR_CLOSED;
                    return $out;
                }
                $out['state'] = self::STATE_ENTRY_VERIFY;
                $out['entry_deadline_ms'] = $now + max(5000, $entryWindowMs);
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_ENTRY_ABSENT_PENDING;
                return $out;
            }
            // F202: puerta abierta con ausencia sostenida. Si el radar está sano
            // y no hay presencia ni actividad reciente, la sala está vacía
            // aunque no haya ciclo de puerta. Sin estancia activa ni acceso
            // pendiente: un huésped dormido con radar ciego queda protegido.
            if ($door === IotSession::DOOR_OPEN
                && $presence !== IotSession::PRESENCE_PRESENT
                && !$activeStay
                && !$accessPending
                && $health === self::HEALTH_OK
                && $doorOpenAbsenceMs > 0
            ) {
                $base = max($lastActivityMs ?? 0, $lastOpenMs ?? 0);
                if ($base > 0) {
                    $reviewAt = $base + $doorOpenAbsenceMs;
                    if ($now >= $reviewAt) {
                        $out['state'] = self::STATE_VACANT_CONFIRMED;
                        $out['entry_deadline_ms'] = null;
                        $out['vacancy_deadline_ms'] = null;
                        $out['light'] = self::LIGHT_OFF;
                        $out['confirmed_exit'] = true;
                        $out['vacated_ms'] = $now;
                        $out['reason'] = self::REASON_DOOR_OPEN_LONG_ABSENCE;
                        return $out;
                    }
                    if ($vacancyDue === null || $vacancyDue > $reviewAt) {
                        $out['vacancy_deadline_ms'] = $reviewAt;
                        $out['light'] = self::LIGHT_ON;
                        return $out;
                    }
                }
            }
            if ($vacancyDue !== null && $now >= $vacancyDue) {
                // La revisión venció pero no se pudo confirmar: no repetir cada
                // tick; se reintenta en un minuto.
                $out['vacancy_deadline_ms'] = $now + 60_000;
            }
            $out['light'] = self::LIGHT_ON;
            return $out;
        }

        if ($state === self::STATE_VACANT_CONFIRMED) {
            $out['light'] = self::LIGHT_OFF;
            $out['reason'] = self::REASON_ENTRY_TIMEOUT;
            return $out;
        }

        $out['light'] = self::LIGHT_ON;
        return $out;
    }

    /**
     * F139 — decisión v2: evidencia por ciclo de puerta y ventana de cortesía.
     *
     * Diferencias con v1 (F138):
     *   - el cierre abre una ventana de vigilancia en lugar de vaciar por silencio;
     *   - la actividad de toda la ventana cuenta, no solo el estado al cerrar;
     *   - un fantasma en una sala vacía sin puerta no pasa a UNCERTAIN ni enciende;
     *   - salir de VACANT confirmado es reversible dentro de una ventana.
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    private static function decideV2(array $in): array
    {
        $state = self::normalizeState((string) ($in['state'] ?? ''));
        $presence = self::normalizePresence((string) ($in['presence'] ?? ''));
        $sensor = strtoupper((string) ($in['sensor'] ?? ''));
        $value = strtoupper((string) ($in['value'] ?? ''));
        $door = strtoupper((string) ($in['door_state'] ?? IotSession::DOOR_UNKNOWN));
        $cycle = strtolower((string) ($in['cycle_kind'] ?? ''));
        $now = (int) ($in['now_ms'] ?? 0);
        $entryWindow = max(1000, (int) ($in['entry_window_ms'] ?? 30000));
        $exitWatch = max(5000, (int) ($in['exit_watch_ms'] ?? 90000));
        $exitGrace = max(0, (int) ($in['exit_grace_ms'] ?? 3000));
        $exitM = max(30000, (int) ($in['exit_unconfirmed_ms'] ?? 180000));
        $quietShort = max(5000, (int) ($in['quiet_short_ms'] ?? 30000));
        $quietLong = max($quietShort, (int) ($in['quiet_long_ms'] ?? 180000));
        $quietDegraded = max($quietLong, (int) ($in['quiet_degraded_ms'] ?? 1200000));
        $exitPhase = (string) ($in['exit_phase'] ?? '');
        $exitCloseMs = self::nullableInt($in['exit_close_ms'] ?? null);
        $accessPending = (bool) ($in['access_pending'] ?? false);
        $doorTrusted = (bool) ($in['door_trusted'] ?? true);
        $riskHigh = (bool) ($in['risk_high'] ?? false);
        $nightFlag = (bool) ($in['night'] ?? false);
        $quiet = $doorTrusted ? ($riskHigh || $nightFlag ? $quietLong : $quietShort) : $quietDegraded;
        $occurredMs = self::nullableInt($in['occurred_ms'] ?? null);
        $doorSuspectMs = max(600000, (int) ($in['door_open_suspect_ms'] ?? 10800000));
        $recheckMs = max(5000, (int) ($in['exit_recheck_ms'] ?? 15000));
        $revertWindow = max(1000, (int) ($in['revert_window_ms'] ?? 300000));
        $ghostSustain = max(1000, (int) ($in['ghost_sustain_ms'] ?? 20000));
        $exitCycleMax = max(5000, (int) ($in['exit_cycle_max_ms'] ?? 30000));
        $activeStay = (bool) ($in['active_stay'] ?? false);
        $doorOpen = $door === IotSession::DOOR_OPEN;
        $recentOpen = (bool) ($in['recent_open'] ?? false);
        $entryConfirmed = (bool) ($in['entry_confirmed'] ?? false);
        // F180: entrada acreditada por sensores (habitación sin estancia).
        $entryCredited = (bool) ($in['entry_evidence'] ?? false);
        $isRepeat = (bool) ($in['is_repeat'] ?? false);
        $lastCloseMs = self::nullableInt($in['last_close_ms'] ?? null);
        $lastOpenMs = self::nullableInt($in['last_open_ms'] ?? null);
        $lastActivityMs = self::nullableInt($in['last_activity_ms'] ?? null);
        $vacatedMs = self::nullableInt($in['vacated_ms'] ?? null);
        $ghostSince = self::nullableInt($in['ghost_since_ms'] ?? null);
        $accessPending = (bool) ($in['access_pending'] ?? false);
        $doorRepeat = (bool) ($in['door_repeat'] ?? false);
        $hasContext = $activeStay || $recentOpen || $doorOpen || $accessPending;

        $out = self::base($state, $presence, $cycle, $in);
        $out['light'] = self::LIGHT_NONE;
        $out['reason'] = null;
        $out['confirmed_entry'] = false;
        $out['confirmed_exit'] = false;
        $out['vacated_ms'] = $vacatedMs;
        $out['ghost_since_ms'] = $ghostSince;

        if ($sensor === PresenceEvent::SENSOR_PROXIMITY) {
            if ($value === PresenceEvent::VALUE_OPEN) {
                // F180: una apertura repetida (rebote del contacto) o con la
                // puerta ya abierta conserva el ciclo vigente; no lo invierte.
                if ($doorRepeat || $doorOpen || $state === self::STATE_DOOR_OPEN) {
                    $out['state'] = self::STATE_DOOR_OPEN;
                    $out['door_state'] = IotSession::DOOR_OPEN;
                    $out['cycle_kind'] = $cycle !== '' ? $cycle : null;
                    $out['light'] = self::LIGHT_CANCEL_OFF;
                    $out['entry_deadline_ms'] = null;
                    $out['uncertain_since_ms'] = null;
                    $out['ghost_since_ms'] = null;
                    $out['reason'] = self::REASON_DOOR_REPEAT;
                    return $out;
                }
                $cycle = in_array($state, [self::STATE_OCCUPIED, self::STATE_EXIT_VERIFY], true)
                    || ($state === self::STATE_OCCUPANCY_UNCERTAIN && ($entryConfirmed || $entryCredited))
                    ? self::CYCLE_EXIT : self::CYCLE_ENTRY;
                $out['state'] = self::STATE_DOOR_OPEN;
                $out['door_state'] = IotSession::DOOR_OPEN;
                $out['cycle_kind'] = $cycle;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['entry_deadline_ms'] = null;
                // F139.1/RF-459: una puerta abierta demasiado tiempo es un
                // sensor que pudo perder el CLOSED. Se programa su revisión
                // para que `exit-scan` la resuelva sin otro evento.
                $openAt = $occurredMs ?? $now;
                $out['vacancy_deadline_ms'] = $openAt + $doorSuspectMs;
                $out['uncertain_since_ms'] = null;
                $out['ghost_since_ms'] = null;
                $out['exit_phase'] = null;
                $out['exit_close_ms'] = null;
                $out['reason'] = self::REASON_DOOR_OPEN;
                return $out;
            }
            if ($value === PresenceEvent::VALUE_CLOSED) {
                $out['door_state'] = IotSession::DOOR_CLOSED;
                $wasOpen = $state === self::STATE_DOOR_OPEN || $state === self::STATE_ACCESS_PENDING;
                $exitCycle = $cycle === self::CYCLE_EXIT || $state === self::STATE_EXIT_VERIFY;

                if ($presence === IotSession::PRESENCE_PRESENT) {
                    // Presencia ya conocida: la entrada se consolida; si el
                    // ciclo era de salida se mantiene una ventana corta.
                    $out['state'] = self::STATE_OCCUPIED;
                    $out['cycle_kind'] = $exitCycle ? self::CYCLE_EXIT : null;
                    $out['entry_deadline_ms'] = null;
                    $out['vacancy_deadline_ms'] = null;
                    $out['light'] = self::LIGHT_CANCEL_OFF;
                    $out['confirmed_entry'] = !$entryConfirmed;
                    $out['reason'] = self::REASON_DOOR_CLOSED;
                    return $out;
                }

                if ($exitCycle || $state === self::STATE_OCCUPIED) {
                    // F139.1/RF-457: el cierre corriente manda. Reutilizar el
                    // `last_close_at` anterior corrompía G, M y la detección de
                    // actividad posterior al cierre.
                    $closeAt = $occurredMs ?? $now;
                    $out['state'] = self::STATE_EXIT_VERIFY;
                    $out['exit_phase'] = 'pending';
                    $out['exit_close_ms'] = $closeAt;
                    $out['vacancy_deadline_ms'] = $closeAt + $exitGrace;
                    $out['entry_deadline_ms'] = null;
                    $out['light'] = $recentOpen ? self::LIGHT_ON : self::LIGHT_CANCEL_OFF;
                    $out['reason'] = self::REASON_EXIT_WATCH;
                    return $out;
                }

                // Evidencia de entrada: cualquier actividad entre la apertura y
                // el cierre, aunque el estado ya haya vuelto a ABSENT (entrada
                // rápida). Sin ella se espera la ventana de cortesía.
                $entryEvidence = $lastActivityMs !== null
                    && (($lastOpenMs !== null && $lastActivityMs >= $lastOpenMs)
                        || ($lastCloseMs !== null && $lastActivityMs >= ($lastCloseMs - 2000)));
                if ($entryEvidence && !$exitCycle) {
                    $out['state'] = self::STATE_OCCUPIED;
                    $out['entry_deadline_ms'] = null;
                    $out['vacancy_deadline_ms'] = null;
                    $out['light'] = self::LIGHT_CANCEL_OFF;
                    $out['confirmed_entry'] = !$entryConfirmed;
                    $out['reason'] = self::REASON_ACTIVITY_IN_WINDOW;
                    return $out;
                }

                if ($wasOpen || $state === self::STATE_ENTRY_VERIFY) {
                    // Posible entrada: se espera la ventana completa antes de
                    // concluir que no entró nadie. La ventana se cuenta desde
                    // el cierre corriente, no desde el escaneo.
                    $closeAt = $occurredMs ?? $now;
                    $out['state'] = self::STATE_ENTRY_VERIFY;
                    $out['entry_deadline_ms'] = $closeAt + $entryWindow;
                    $out['vacancy_deadline_ms'] = null;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_ENTRY_ABSENT_PENDING;
                    return $out;
                }

                return $out;
            }
        }

        if ($sensor === PresenceEvent::SENSOR_PRESENCE) {
            if ($value === PresenceEvent::VALUE_PRESENT) {
                $out['presence'] = IotSession::PRESENCE_PRESENT;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['ghost_since_ms'] = null;

                if ($state === self::STATE_VACANT_CONFIRMED && $accessPending) {
                    // Credencial aceptada y puerta aún sin abrir: puede ser
                    // quien espera fuera. No se declara entrada ni fantasma.
                    $out['state'] = self::STATE_ACCESS_PENDING;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_ACCESS_PENDING;
                    return $out;
                }

                if ($state === self::STATE_VACANT_CONFIRMED) {
                    $revertible = $vacatedMs !== null && ($now - $vacatedMs) <= $revertWindow;
                    if ($revertible || $doorOpen || $recentOpen) {
                        $out['state'] = self::STATE_OCCUPIED;
                        $out['entry_deadline_ms'] = null;
                        $out['vacancy_deadline_ms'] = null;
                        $out['uncertain_since_ms'] = null;
                        $out['confirmed_entry'] = !$entryConfirmed;
                        $out['reason'] = $revertible ? self::REASON_REVERTED : self::REASON_PRESENT;
                        return $out;
                    }
                    // Fantasma: sin puerta ni ventana de reversión no se enciende
                    // ni se protege. Se ignora, salvo que se sostenga.
                    $since = $ghostSince ?? $now;
                    $out['ghost_since_ms'] = $since;
                    if ($now - $since < $ghostSustain) {
                        $out['state'] = self::STATE_VACANT_CONFIRMED;
                        $out['light'] = self::LIGHT_OFF;
                        $out['reason'] = self::REASON_GHOST_IGNORED;
                        return $out;
                    }
                    $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                    $out['uncertain_since_ms'] = $now;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_GHOST_SUSTAINED;
                    return $out;
                }

                if ($isRepeat || $presence === IotSession::PRESENCE_PRESENT) {
                    if (in_array($state, [
                        self::STATE_OCCUPIED,
                        self::STATE_DOOR_OPEN,
                        self::STATE_ENTRY_VERIFY,
                        self::STATE_EXIT_VERIFY,
                        self::STATE_ACCESS_PENDING,
                    ], true)) {
                        $out['reason'] = self::REASON_HEARTBEAT;
                        return $out;
                    }
                }

                if ($state === self::STATE_DOOR_OPEN) {
                    $out['reason'] = self::REASON_PRESENT_THRESHOLD;
                    return $out;
                }

                if (in_array($state, [
                    self::STATE_ENTRY_VERIFY,
                    self::STATE_EXIT_VERIFY,
                    self::STATE_ACCESS_PENDING,
                    self::STATE_OCCUPIED,
                    self::STATE_OCCUPANCY_UNCERTAIN,
                ], true) || $hasContext) {
                    $out['state'] = self::STATE_OCCUPIED;
                    $out['entry_deadline_ms'] = null;
                    $out['vacancy_deadline_ms'] = null;
                    $out['uncertain_since_ms'] = null;
                    $out['cycle_kind'] = null;
                    $out['confirmed_entry'] = !$entryConfirmed;
                    $out['reason'] = self::REASON_PRESENT;
                    return $out;
                }

                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $now;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_PRESENT_WITHOUT_CONTEXT;
                return $out;
            }

            if ($value === PresenceEvent::VALUE_ABSENT) {
                $out['presence'] = IotSession::PRESENCE_ABSENT;
                if ($isRepeat || $presence === IotSession::PRESENCE_ABSENT) {
                    if (in_array($state, [
                        self::STATE_OCCUPIED,
                        self::STATE_ENTRY_VERIFY,
                        self::STATE_EXIT_VERIFY,
                        self::STATE_DOOR_OPEN,
                    ], true)) {
                        $out['light'] = self::LIGHT_ON;
                    }
                    $out['reason'] = self::REASON_HEARTBEAT;
                    return $out;
                }

                if ($state === self::STATE_VACANT_CONFIRMED) {
                    $out['light'] = self::LIGHT_OFF;
                    return $out;
                }

                if ($state === self::STATE_ACCESS_PENDING || $state === self::STATE_ENTRY_VERIFY) {
                    $out['state'] = self::STATE_ENTRY_VERIFY;
                    $out['entry_deadline_ms'] = $out['entry_deadline_ms'] ?? ($now + $entryWindow);
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_ENTRY_ABSENT_PENDING;
                    return $out;
                }

                if ($state === self::STATE_DOOR_OPEN) {
                    $out['light'] = self::LIGHT_ON;
                    return $out;
                }

                if ($state === self::STATE_EXIT_VERIFY) {
                    $out['light'] = self::LIGHT_ON;
                    return $out;
                }

                if ($state === self::STATE_OCCUPIED && $exitPhase === 'unconfirmed') {
                    // F139.1/RF-458: M no vacía, pero una ausencia válida
                    // posterior reanuda la salida en vez de quedarse atrapada
                    // en incertidumbre.
                    $out['state'] = self::STATE_EXIT_VERIFY;
                    $out['exit_phase'] = 'quiet';
                    $out['vacancy_deadline_ms'] = $now + $quiet;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_EXIT_QUIET;
                    return $out;
                }

                if ($state === self::STATE_OCCUPIED) {
                    $sinceClose = $lastCloseMs !== null ? ($now - $lastCloseMs) : PHP_INT_MAX;
                    if ($cycle === self::CYCLE_EXIT && $sinceClose <= $exitCycleMax) {
                        $out['state'] = self::STATE_EXIT_VERIFY;
                        $out['vacancy_deadline_ms'] = $lastCloseMs !== null
                            ? $lastCloseMs + $exitWatch
                            : $now + $exitWatch;
                        $out['light'] = self::LIGHT_ON;
                        $out['reason'] = self::REASON_EXIT_CONFIRMED;
                        return $out;
                    }
                    // Sin ciclo: no se vacía. Puede ser una persona inmóvil.
                    $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                    $out['uncertain_since_ms'] = $now;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_ABSENCE_NO_CYCLE;
                    return $out;
                }

                $out['light'] = self::LIGHT_ON;
                return $out;
            }
        }

        return $out;
    }

    /**
     * F139 — resolución de plazos v2.
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    private static function resolveV2(array $in): array
    {
        $state = self::normalizeState((string) ($in['state'] ?? ''));
        $presence = self::normalizePresence((string) ($in['presence'] ?? ''));
        $door = strtoupper((string) ($in['door_state'] ?? IotSession::DOOR_UNKNOWN));
        $health = strtolower((string) ($in['radar_health'] ?? self::HEALTH_UNAVAILABLE));
        $now = (int) ($in['now_ms'] ?? 0);
        // F190: misma ventana de ausencia por silencio que v1.
        $radarSilentAbsent = (bool) ($in['radar_silent_absent'] ?? false);
        $silenceMs = max(0, (int) ($in['radar_silence_absence_ms'] ?? 300_000));
        $entryDue = self::nullableInt($in['entry_deadline_ms'] ?? null);
        $vacancyDue = self::nullableInt($in['vacancy_deadline_ms'] ?? null);
        $uncertainSince = self::nullableInt($in['uncertain_since_ms'] ?? null);
        $entryConfirmed = (bool) ($in['entry_confirmed'] ?? false);
        $cycle = strtolower((string) ($in['cycle_kind'] ?? ''));
        $activeStay = (bool) ($in['active_stay'] ?? false);
        $recentOpen = (bool) ($in['recent_open'] ?? false);
        $lastCloseMs = self::nullableInt($in['last_close_ms'] ?? null);
        $lastOpenMs = self::nullableInt($in['last_open_ms'] ?? null);
        $lastActivityMs = self::nullableInt($in['last_activity_ms'] ?? null);
        $vacatedMs = self::nullableInt($in['vacated_ms'] ?? null);
        $grace = max(0, (int) ($in['close_grace_ms'] ?? 3000));
        $exitGrace = max(0, (int) ($in['exit_grace_ms'] ?? 3000));
        $exitWatch = max(5000, (int) ($in['exit_watch_ms'] ?? 90000));
        $exitM = max(30000, (int) ($in['exit_unconfirmed_ms'] ?? 180000));
        $quietShort = max(5000, (int) ($in['quiet_short_ms'] ?? 30000));
        $quietLong = max($quietShort, (int) ($in['quiet_long_ms'] ?? 180000));
        $quietDegraded = max($quietLong, (int) ($in['quiet_degraded_ms'] ?? 1200000));
        $exitPhase = (string) ($in['exit_phase'] ?? '');
        $exitCloseMs = self::nullableInt($in['exit_close_ms'] ?? null);
        $entryWindowMs = max(1000, (int) ($in['entry_window_ms'] ?? 30000));
        $doorSuspectMs = max(600000, (int) ($in['door_open_suspect_ms'] ?? 10800000));
        $doorOpenAbsenceMs = max(0, (int) ($in['door_open_vacancy_ms'] ?? 0));
        $recheckMs = max(5000, (int) ($in['exit_recheck_ms'] ?? 15000));
        $accessPending = (bool) ($in['access_pending'] ?? false);
        $doorTrusted = (bool) ($in['door_trusted'] ?? true);
        $riskHigh = (bool) ($in['risk_high'] ?? false);
        $nightFlag = (bool) ($in['night'] ?? false);
        $quiet = $doorTrusted ? ($riskHigh || $nightFlag ? $quietLong : $quietShort) : $quietDegraded;
        $hasContext = $activeStay || $recentOpen || $door === IotSession::DOOR_OPEN || $accessPending;

        $out = self::base($state, $presence, $cycle, $in);
        $out['light'] = self::LIGHT_NONE;
        $out['reason'] = null;
        $out['confirmed_entry'] = false;
        $out['confirmed_exit'] = false;
        $out['vacated_ms'] = $vacatedMs;
        $out['ghost_since_ms'] = self::nullableInt($in['ghost_since_ms'] ?? null);
        $out['exit_phase'] = (string) ($in['exit_phase'] ?? '');
        $out['exit_close_ms'] = self::nullableInt($in['exit_close_ms'] ?? null);

        // Actividad posterior al cierre (ignorando el margen del que sale).
        $activityAfterClose = $lastActivityMs !== null
            && $lastCloseMs !== null
            && $lastActivityMs >= ($lastCloseMs + $grace);
        // F202: la actividad solo cancela la salida si ocurrió DENTRO de la
        // calma. La presencia que se cierra con el propio ABSENT (ventana de
        // 5 s del radar) dejaba «actividad después del cierre» y cancelaba la
        // salida 20 min después; la espera de calma ya la cubría.
        $quietStartMs = $vacancyDue !== null ? ($vacancyDue - $quiet) : null;
        $activityInQuiet = $activityAfterClose
            && $quietStartMs !== null
            && $lastActivityMs !== null
            && $lastActivityMs > $quietStartMs;

        if ($state === self::STATE_ENTRY_VERIFY) {
            if ($entryDue === null || $now < $entryDue) {
                $out['light'] = self::LIGHT_ON;
                return $out;
            }
            if ($presence === IotSession::PRESENCE_PRESENT) {
                $out['state'] = self::STATE_OCCUPIED;
                $out['entry_deadline_ms'] = null;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['confirmed_entry'] = !$entryConfirmed;
                $out['reason'] = self::REASON_PRESENT;
                return $out;
            }
            if ($activityAfterClose) {
                $out['state'] = self::STATE_OCCUPIED;
                $out['entry_deadline_ms'] = null;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['confirmed_entry'] = !$entryConfirmed;
                $out['reason'] = self::REASON_ACTIVITY_IN_WINDOW;
                return $out;
            }
            if ($health !== self::HEALTH_OK) {
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $uncertainSince ?? $now;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = $health === self::HEALTH_STALE ? self::REASON_RADAR_STALE : self::REASON_RADAR_GAP;
                return $out;
            }
            if ($door !== IotSession::DOOR_CLOSED) {
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $uncertainSince ?? $now;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_UNCERTAIN;
                return $out;
            }
            $out['state'] = self::STATE_VACANT_CONFIRMED;
            $out['entry_deadline_ms'] = null;
            $out['vacancy_deadline_ms'] = null;
            $out['light'] = self::LIGHT_OFF;
            $out['vacated_ms'] = $now;
            $out['reason'] = self::REASON_ENTRY_TIMEOUT;
            return $out;
        }

        if ($state === self::STATE_EXIT_VERIFY) {
            if ($vacancyDue === null) {
                $out['state'] = self::STATE_EXIT_VERIFY;
                $out['exit_phase'] = 'pending';
                $out['exit_close_ms'] = $lastCloseMs ?? $now;
                $out['vacancy_deadline_ms'] = $now + $exitGrace;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_EXIT_WATCH;
                return $out;
            }
            if ($now < $vacancyDue) {
                $out['light'] = self::LIGHT_ON;
                return $out;
            }
            $out['exit_phase'] = $exitPhase;
            $out['exit_close_ms'] = $exitCloseMs;

            // Fin del margen del que sale.
            if ($exitPhase === '' || $exitPhase === 'pending') {
                if ($presence === IotSession::PRESENCE_PRESENT) {
                    $out['state'] = self::STATE_EXIT_VERIFY;
                    $out['exit_phase'] = 'residual';
                    $out['vacancy_deadline_ms'] = $now + $recheckMs;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_EXIT_RESIDUAL;
                    return $out;
                }
                $out['state'] = self::STATE_EXIT_VERIFY;
                $out['exit_phase'] = 'quiet';
                $out['vacancy_deadline_ms'] = $now + $quiet;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_EXIT_QUIET;
                return $out;
            }

            // El radar sigue viendo a alguien: se espera su liberación.
            if ($exitPhase === 'residual') {
                if ($presence === IotSession::PRESENCE_PRESENT) {
                    $closeAt = $exitCloseMs ?? $now;
                    if (($now - $closeAt) >= $exitM) {
                        // M no vacía: informa de que no se ha podido resolver.
                        $out['state'] = self::STATE_OCCUPIED;
                        $out['vacancy_deadline_ms'] = null;
                        $out['light'] = self::LIGHT_CANCEL_OFF;
                        $out['reason'] = self::REASON_EXIT_UNCONFIRMED;
                        $out['exit_phase'] = 'unconfirmed';
                        return $out;
                    }
                    $out['state'] = self::STATE_EXIT_VERIFY;
                    $out['exit_phase'] = 'residual';
                    $out['vacancy_deadline_ms'] = $now + $recheckMs;
                    $out['light'] = self::LIGHT_ON;
                    $out['reason'] = self::REASON_EXIT_RESIDUAL;
                    return $out;
                }
                $out['state'] = self::STATE_EXIT_VERIFY;
                $out['exit_phase'] = 'quiet';
                $out['vacancy_deadline_ms'] = $now + $quiet;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_EXIT_QUIET;
                return $out;
            }

            // Calma superada: solo ahora se puede declarar vacío.
            if ($presence === IotSession::PRESENCE_PRESENT) {
                $out['state'] = self::STATE_OCCUPIED;
                $out['vacancy_deadline_ms'] = null;
                $out['exit_phase'] = null;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['reason'] = self::REASON_PRESENT;
                return $out;
            }
            if ($activityInQuiet) {
                $out['state'] = self::STATE_OCCUPIED;
                $out['vacancy_deadline_ms'] = null;
                $out['exit_phase'] = null;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['reason'] = self::REASON_ACTIVITY_IN_WINDOW;
                return $out;
            }
            if (!$doorTrusted && $nightFlag) {
                // Sin sensor de puerta fiable no se vacía de noche por silencio.
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $uncertainSince ?? $now;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_DEGRADED_DOOR;
                return $out;
            }
            $exit = self::exitFinalization(
                $presence,
                $door,
                $health === self::HEALTH_OK || $radarSilentAbsent,
                $health === self::HEALTH_OK
                    ? null
                    : ($radarSilentAbsent ? self::REASON_RADAR_SILENCE_ABSENT : self::REASON_RADAR_STALE),
                $radarSilentAbsent,
                null,
                $lastCloseMs,
                $silenceMs,
                $now,
                $uncertainSince
            );
            if ($exit !== null) {
                return array_merge($out, $exit);
            }
            $out['state'] = self::STATE_VACANT_CONFIRMED;
            $out['entry_deadline_ms'] = null;
            $out['vacancy_deadline_ms'] = null;
            $out['exit_phase'] = null;
            $out['light'] = self::LIGHT_OFF;
            $out['confirmed_exit'] = true;
            $out['vacated_ms'] = $now;
            $out['reason'] = self::REASON_EXIT_CONFIRMED;
            return $out;
        }

        if ($state === self::STATE_ACCESS_PENDING) {
            if ($accessPending) {
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_ACCESS_PENDING;
                return $out;
            }
            if ($presence === IotSession::PRESENCE_PRESENT) {
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $uncertainSince ?? $now;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_UNCERTAIN;
                return $out;
            }
            // Caducó sin abrir ni detectar a nadie: el acceso no se usó.
            $out['state'] = self::STATE_VACANT_CONFIRMED;
            $out['light'] = self::LIGHT_OFF;
            $out['reason'] = self::REASON_ENTRY_TIMEOUT;
            return $out;
        }

        if ($state === self::STATE_OCCUPANCY_UNCERTAIN) {
            if ($presence === IotSession::PRESENCE_PRESENT && $hasContext) {
                $out['state'] = self::STATE_OCCUPIED;
                $out['uncertain_since_ms'] = null;
                $out['light'] = self::LIGHT_CANCEL_OFF;
                $out['confirmed_entry'] = !$entryConfirmed;
                $out['reason'] = self::REASON_PRESENT;
                return $out;
            }
            $since = $uncertainSince ?? $lastActivityMs;
            // F143: no se vacía por silencio puro. Hace falta un ciclo de
            // puerta real posterior a la incertidumbre y sin actividad después
            // del cierre; el radar puede estar mudo con una persona dentro.
            $doorCycle = $since !== null
                && $lastOpenMs !== null
                && $lastCloseMs !== null
                && $lastOpenMs > $since
                && $lastCloseMs > $lastOpenMs
                && $lastCloseMs >= $since;
            $quietAfterClose = $lastActivityMs === null || $lastCloseMs === null
                || $lastActivityMs <= $lastCloseMs;
            if ($health === self::HEALTH_OK
                && $door === IotSession::DOOR_CLOSED
                && $presence !== IotSession::PRESENCE_PRESENT
                && $doorCycle
                && $quietAfterClose
                && $lastCloseMs !== null
                && ($now - $lastCloseMs) >= $exitGrace
                && ($now - $lastCloseMs) <= $exitWatch
            ) {
                $out['state'] = self::STATE_VACANT_CONFIRMED;
                $out['uncertain_since_ms'] = null;
                $out['light'] = self::LIGHT_OFF;
                $out['vacated_ms'] = $now;
                $out['reason'] = self::REASON_UNCERTAIN_RESOLVED_DOOR;
                return $out;
            }
            $out['light'] = self::LIGHT_ON;
            $out['reason'] = self::REASON_UNCERTAIN;
            return $out;
        }

        if ($state === self::STATE_OCCUPIED) {
            if ($health !== self::HEALTH_OK) {
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $uncertainSince ?? $now;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_RADAR_STALE;
                return $out;
            }
            $out['light'] = self::LIGHT_CANCEL_OFF;
            return $out;
        }

        if ($state === self::STATE_DOOR_OPEN) {
            // F202: puerta abierta con ausencia sostenida. Si el radar está
            // sano y no hay presencia ni actividad reciente, la sala está vacía
            // aunque no haya ciclo de puerta. Sin estancia activa ni acceso
            // pendiente: un huésped dormido con radar ciego queda protegido.
            // La revisión se programa una sola vez en `vacancy_deadline`.
            $absenceBase = max($lastActivityMs ?? 0, $lastOpenMs ?? 0);
            $absenceDue = ($doorOpenAbsenceMs > 0 && $absenceBase > 0)
                ? ($absenceBase + $doorOpenAbsenceMs) : null;
            $suspectDue = $lastOpenMs !== null ? ($lastOpenMs + $doorSuspectMs) : null;
            $absenceDueNow = $absenceDue !== null && $now >= $absenceDue;
            $suspectDueNow = $suspectDue !== null && $now >= $suspectDue;

            if ($door === IotSession::DOOR_OPEN
                && $absenceDueNow
                && $presence !== IotSession::PRESENCE_PRESENT
                && !$activeStay
                && !$accessPending
                && $health === self::HEALTH_OK
            ) {
                $out['state'] = self::STATE_VACANT_CONFIRMED;
                $out['entry_deadline_ms'] = null;
                $out['vacancy_deadline_ms'] = null;
                $out['light'] = self::LIGHT_OFF;
                $out['confirmed_exit'] = true;
                $out['vacated_ms'] = $now;
                $out['reason'] = self::REASON_DOOR_OPEN_LONG_ABSENCE;
                return $out;
            }

            // Autocuración: una puerta «abierta» durante horas sin reporte de
            // cierre es un sensor que pudo perder el evento. No se vacía; pasa
            // a incertidumbre protegida.
            if ($door === IotSession::DOOR_OPEN
                && ($suspectDueNow
                    || ($absenceDue === null && $vacancyDue !== null && $now >= $vacancyDue))
            ) {
                $out['state'] = self::STATE_OCCUPANCY_UNCERTAIN;
                $out['uncertain_since_ms'] = $uncertainSince ?? $now;
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_DEGRADED_DOOR;
                return $out;
            }

            if ($door === IotSession::DOOR_OPEN) {
                // Programa la revisión más cercana, o reintenta en un minuto si
                // la revisión venció sin poder confirmar (radar no sano,
                // estancia activa…).
                $nextReview = null;
                if ($absenceDue !== null) {
                    // Si venció sin confirmarse (radar no sano, estancia…), se
                    // reintenta en un minuto en lugar de esperar al sospechoso.
                    $nextReview = $absenceDueNow ? ($now + 60_000) : $absenceDue;
                }
                if ($suspectDue !== null) {
                    $nextReview = $nextReview === null ? $suspectDue : min($nextReview, $suspectDue);
                }
                if ($nextReview !== null && $vacancyDue !== $nextReview) {
                    $out['vacancy_deadline_ms'] = $nextReview;
                }
                $out['light'] = self::LIGHT_ON;
                return $out;
            }
            if ($door === IotSession::DOOR_CLOSED) {
                if ($presence === IotSession::PRESENCE_PRESENT) {
                    $out['state'] = self::STATE_OCCUPIED;
                    $out['light'] = self::LIGHT_CANCEL_OFF;
                    $out['reason'] = self::REASON_DOOR_CLOSED;
                    return $out;
                }
                $out['state'] = self::STATE_ENTRY_VERIFY;
                $out['entry_deadline_ms'] = $now + max(5000, $entryWindowMs);
                $out['light'] = self::LIGHT_ON;
                $out['reason'] = self::REASON_ENTRY_ABSENT_PENDING;
                return $out;
            }
            $out['light'] = self::LIGHT_ON;
            return $out;
        }

        if ($state === self::STATE_VACANT_CONFIRMED) {
            $out['light'] = self::LIGHT_OFF;
            $out['reason'] = self::REASON_ENTRY_TIMEOUT;
            return $out;
        }

        $out['light'] = self::LIGHT_ON;
        return $out;
    }

    /**
     * F190 — finalización de una verificación de salida.
     *
     * Devuelve la decisión que sustituye al bloque genérico, o `null` cuando la
     * ausencia ya es fiable y el llamante puede confirmar el vacío.
     *
     * Si el radar enmudeció y su última lectura fue ausencia, no se convierte
     * la salida en incertidumbre: se espera a que la ventana de ausencia por
     * silencio madure. Así una salida real con puerta cerrada y último DP1
     * ABSENT termina en vacío en vez de quedar atrapada para siempre.
     *
     * @return array<string,mixed>|null
     */
    private static function exitFinalization(
        string $presence,
        string $door,
        bool $absenceReliable,
        ?string $absenceReason,
        bool $radarSilentAbsent,
        ?int $lastActivityMs,
        ?int $lastCloseMs,
        int $silenceMs,
        int $now,
        ?int $uncertainSince
    ): ?array {
        if ($door !== IotSession::DOOR_CLOSED) {
            return [
                'state' => self::STATE_OCCUPANCY_UNCERTAIN,
                'uncertain_since_ms' => $uncertainSince ?? $now,
                'light' => self::LIGHT_ON,
                'reason' => $absenceReason ?? self::REASON_UNCERTAIN,
            ];
        }
        if ($absenceReliable) {
            return null;
        }
        $activityAfterClose = $lastActivityMs !== null
            && $lastCloseMs !== null
            && $lastActivityMs > $lastCloseMs;
        if ($activityAfterClose) {
            return [
                'state' => self::STATE_OCCUPANCY_UNCERTAIN,
                'uncertain_since_ms' => $uncertainSince ?? $now,
                'light' => self::LIGHT_ON,
                'reason' => self::REASON_ACTIVITY_IN_WINDOW,
            ];
        }
        $base = $lastCloseMs ?? $now;
        $silenceDue = $base + $silenceMs;
        if ($silenceMs > 0
            && !$radarSilentAbsent
            && $presence !== IotSession::PRESENCE_PRESENT
            && $now < $silenceDue
        ) {
            return [
                'state' => self::STATE_EXIT_VERIFY,
                'vacancy_deadline_ms' => $silenceDue,
                'exit_phase' => 'quiet',
                'exit_close_ms' => $base,
                'light' => self::LIGHT_ON,
                'reason' => self::REASON_EXIT_SILENCE_WAIT,
            ];
        }
        return [
            'state' => self::STATE_OCCUPANCY_UNCERTAIN,
            'uncertain_since_ms' => $uncertainSince ?? $now,
            'light' => self::LIGHT_ON,
            'reason' => $absenceReason ?? self::REASON_UNCERTAIN,
        ];
    }

    /** @param array<string,mixed> $in */
    private static function isV2(array $in): bool
    {
        return strtolower((string) ($in['policy'] ?? '')) === StandardOccupancyConfig::POLICY_V2;
    }

    /** @param array<string,mixed> $in */
    private static function base(string $state, string $presence, string $cycle, array $in): array
    {
        return [
            'state' => $state,
            'presence' => $presence,
            'door_state' => strtoupper((string) ($in['door_state'] ?? IotSession::DOOR_UNKNOWN)),
            'cycle_kind' => $cycle !== '' ? $cycle : null,
            'entry_deadline_ms' => self::nullableInt($in['entry_deadline_ms'] ?? null),
            'vacancy_deadline_ms' => self::nullableInt($in['vacancy_deadline_ms'] ?? null),
            'uncertain_since_ms' => self::nullableInt($in['uncertain_since_ms'] ?? null),
            'light' => self::LIGHT_NONE,
            'reason' => null,
            'confirmed_entry' => false,
            'confirmed_exit' => false,
        ];
    }

    private static function normalizeState(string $state): string
    {
        $state = strtoupper(trim($state));
        return in_array($state, [
            self::STATE_VACANT_CONFIRMED,
            self::STATE_ACCESS_PENDING,
            self::STATE_DOOR_OPEN,
            self::STATE_ENTRY_VERIFY,
            self::STATE_OCCUPIED,
            self::STATE_EXIT_VERIFY,
            self::STATE_OCCUPANCY_UNCERTAIN,
        ], true) ? $state : self::STATE_VACANT_CONFIRMED;
    }

    private static function normalizePresence(string $presence): string
    {
        $presence = strtoupper(trim($presence));
        return in_array($presence, [
            IotSession::PRESENCE_PRESENT,
            IotSession::PRESENCE_ABSENT,
            IotSession::PRESENCE_UNKNOWN,
        ], true) ? $presence : IotSession::PRESENCE_UNKNOWN;
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        return is_numeric($value) ? (int) $value : null;
    }
}

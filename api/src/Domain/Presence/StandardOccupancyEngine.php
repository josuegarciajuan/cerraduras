<?php
declare(strict_types=1);

namespace App\Domain\Presence;

use App\Domain\Radar\RadarAuthority;
use App\Domain\Radar\RadarOccupancySignal;
use App\Domain\Rooms\RoomType;
use App\Domain\Stays\Stay;
use DateTimeImmutable;
use DateTimeZone;

/**
 * StandardOccupancyEngine — F138.
 *
 * Aplica StandardOccupancyPolicy a una sesión bloqueada. No hace I/O ni publica
 * MQTT: traduce hechos a estado persistible y devuelve la acción de luz para
 * que IotSessionService la ejecute post-commit.
 */
final class StandardOccupancyEngine
{
    public const LIGHT_ON  = StandardOccupancyPolicy::LIGHT_ON;
    public const LIGHT_OFF = StandardOccupancyPolicy::LIGHT_OFF;
    public const LIGHT_NONE = StandardOccupancyPolicy::LIGHT_NONE;

    /**
     * @param array<string,mixed> $event
     * @return array<string,mixed>
     */
    public static function apply(
        IotSession $session,
        array $event,
        ?Stay $activeStay,
        RoomType $roomType,
        DateTimeImmutable $now
    ): array {
        $sensor = strtoupper((string) ($event['sensor'] ?? ''));
        $value = strtoupper((string) ($event['value'] ?? ''));
        $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
        if (is_array($event['radar'] ?? null)) {
            $meta['radar'] = $event['radar'];
        }

        // F142.2: la barrera de alcance F130/F133 ya decidió, con DP9 de este
        // episodio, si el eco está dentro de `maximum_range`. Cuando dice
        // `out_of_range`, el valor del sensor no puede volver a convertirse en
        // presencia: se procesa como ausencia operativa.
        $rangeGate = is_array($meta['range_gate'] ?? null) ? $meta['range_gate'] : null;
        $rangeStatus = strtolower(trim((string) ($rangeGate['status'] ?? '')));
        $outOfRange = $rangeStatus === RadarOperationalRangeDecision::STATUS_OUT_OF_RANGE;
        if ($sensor === PresenceEvent::SENSOR_PRESENCE && $outOfRange) {
            $value = PresenceEvent::VALUE_ABSENT;
        }

        // F139.1/RF-449/450: en una sala con autoridad F139.1, la señal la dicta
        // el estado único del radar. `event.value` queda como auditoría. Un
        // assessment `unknown` no cambia la presencia: solo degrada la salud,
        // de modo que la política protege y nunca vacía por silencio.
        $radarSignal = null;
        if ($sensor === PresenceEvent::SENSOR_PRESENCE
            && is_array($event['radar'] ?? null)
            && RadarAuthority::enforces((int) $session->roomId)
        ) {
            $radarSignal = RadarOccupancySignal::fromArray($event['radar']);
            $meta['radar']['authority'] = true;
            if ($outOfRange) {
                // La barrera de alcance manda sobre la señal agregada del radar.
                $value = PresenceEvent::VALUE_ABSENT;
            } elseif (!$radarSignal->isUnknown()) {
                $value = $radarSignal->signal;
            } else {
                $current = strtoupper((string) $session->presenceState);
                $value = in_array($current, [PresenceEvent::VALUE_PRESENT, PresenceEvent::VALUE_ABSENT], true)
                    ? $current
                    : PresenceEvent::VALUE_ABSENT;
            }
        }
        $evtUtc = self::toMysqlUtc((string) ($event['occurred_at'] ?? ''));
        $nowMs = (int) $now->format('Uv');
        $evtMs = self::toMs($evtUtc) ?? $nowMs;

        $policy = StandardOccupancyConfig::policyFor($session->roomId);
        if ($policy === StandardOccupancyConfig::POLICY_V2) {
            $entryWindow = StandardOccupancyConfig::entryWindowSeconds() * 1000;
        } else {
            $entryWindow = max(5, min(300, (int) $roomType->presenceEntryWindowSeconds)) * 1000;
        }
        $presenceGuard = self::envInt('STANDARD_PRESENCE_GUARD_MS', 400, 0, 3000);
        $vacancyGuard = self::envInt('STANDARD_VACANCY_GUARD_SECONDS', 10, 1, 120) * 1000;
        $hourLocal = (int) $now->setTimezone(new \DateTimeZone(
            (string) (\App\Support\Config::get('STANDARD_V2_TIMEZONE') ?? 'Europe/Madrid')
        ))->format('G');
        $night = StandardOccupancyConfig::isNight($hourLocal);

        // F139: contexto de acceso y confianza en el sensor de puerta.
        $accessUntilMs = self::toMs($session->accessPendingUntil);
        $lastAccessMs = self::toMs($session->lastAccessAt);
        $accessPending = $accessUntilMs !== null && $accessUntilMs > $nowMs;
        $vacatedData = is_array($session->occupancyData) ? ($session->occupancyData['vacated_ms'] ?? null) : null;
        $riskHigh = $lastAccessMs !== null && ($vacatedData === null || $lastAccessMs > (int) $vacatedData);
        $doorTrusted = true;
        $openMsForTrust = self::toMs($session->lastOpenAt);
        $doorEventMs = self::toMs($session->lastDoorEventAt);
        if ($session->doorState === IotSession::DOOR_OPEN
            && $openMsForTrust !== null
            && ($nowMs - $openMsForTrust) > (StandardOccupancyConfig::doorOpenSuspectSeconds() * 1000)) {
            $doorTrusted = false;
        }
        if ($lastAccessMs !== null && $accessUntilMs !== null && $nowMs > $accessUntilMs
            && ($doorEventMs === null || $doorEventMs < $lastAccessMs)) {
            $doorTrusted = false;
        }

        // F138: un mensaje recuperado del spool puede ser histórico. Nunca
        // debe reescribir la frescura ni la ocupación actual.
        $lastAt = $sensor === PresenceEvent::SENSOR_PRESENCE
            ? $session->lastPresenceEventAt
            : $session->lastDoorEventAt;
        $lastMs = self::toMs($lastAt);
        if ($lastMs !== null && $evtMs < $lastMs) {
            return self::staleResult($session, 'stale');
        }
        $maxAge = self::envInt('STANDARD_EVENT_MAX_AGE_SECONDS', 600, 60, 3600) * 1000;
        if ($maxAge > 0 && ($nowMs - $evtMs) > $maxAge) {
            return self::staleResult($session, 'too_old');
        }

        $currentState = $session->occupancyState;
        if ($currentState === null || $currentState === '') {
            if ($session->doorState === IotSession::DOOR_OPEN) {
                $currentState = StandardOccupancyPolicy::STATE_DOOR_OPEN;
            } elseif ($session->presenceState === IotSession::PRESENCE_PRESENT) {
                $currentState = StandardOccupancyPolicy::STATE_OCCUPIED;
            } else {
                $currentState = StandardOccupancyPolicy::STATE_VACANT_CONFIRMED;
            }
        }

        $activeStay = $activeStay !== null && $activeStay->isActive() ? $activeStay : null;
        $recentOpen = false;
        if ($session->lastOpenAt !== null) {
            $openMs = self::toMs($session->lastOpenAt);
            $recentOpen = $openMs !== null && ($nowMs - $openMs) <= $entryWindow;
        }
        $recentClose = false;
        if ($session->lastCloseAt !== null) {
            $closeMs = self::toMs($session->lastCloseAt);
            $exitCycleMax = self::exitCycleLinkMs($night);
            $recentClose = $closeMs !== null && ($nowMs - $closeMs) <= $exitCycleMax;
        }
        $entryConfirmed = $activeStay !== null && $activeStay->entryConfirmedAt !== null;
        // F180: la entrada también queda acreditada por evidencia física. Antes
        // solo contaba `stays.entry_confirmed_at`, así que en una habitación sin
        // reserva (ficha/NFC) nadie estaba "dentro" para el motor y una ausencia
        // podía vaciarla. La evidencia se guarda mientras la sala siga ocupada y
        // se borra al confirmar el vacío.
        $entryEvidenceMs = is_array($session->occupancyData)
            && is_numeric($session->occupancyData['entry_evidence_ms'] ?? null)
            ? (int) $session->occupancyData['entry_evidence_ms'] : null;
        $cycle = isset($session->occupancyData['cycle_kind'])
            && is_string($session->occupancyData['cycle_kind'])
            ? (string) $session->occupancyData['cycle_kind'] : '';
        $health = self::healthFor($session, $sensor, $meta, $nowMs);
        // F179: un radar que lleva mucho tiempo sin publicar nada no se puede
        // usar para inventar presencia; si lo último que dijo fue AUSENCIA y hay
        // un ciclo de puerta reciente, la ausencia es evidencia suficiente.
        $radarSilentAbsent = self::radarSilenceAbsent($meta);
        $isRepeat = $sensor === PresenceEvent::SENSOR_PRESENCE
            && $value === $session->presenceState;
        // Un reporte periódico del contacto repite el valor ya vigente (el
        // SNZB-04P republica su estado cacheado cada ~1 h). No es una apertura
        // nueva: la luz no debe volver a encenderse por un simple refresco
        // (incidente HOTEL4 2026-11-23). `lastDoorValue` aún no se ha mutado.
        $doorRepeat = $sensor === PresenceEvent::SENSOR_PROXIMITY
            && (($session->lastDoorValue !== null && $value === (string) $session->lastDoorValue)
                // Sesión sembrada por bootstrap: `door_state` ya refleja el
                // valor y este reporte no es una transición.
                || ($session->lastDoorValue === null && $value === (string) $session->doorState));

        // F139: la actividad sale de la evaluación única del radar (presencia
        // sostenida o distancia nueva en zona). Una república cacheada no crea
        // actividad por sí sola.
        if ($sensor === PresenceEvent::SENSOR_PRESENCE) {
            // F202: solo un PRESENT es actividad. El nivel del radar en una
            // trama ABSENT es el eco de la presencia que acaba de terminar
            // (ventana de 5 s); marcarlo como actividad cancelaba la salida
            // ~4 min después (PROTO2 2026-12-01).
            if ($value === PresenceEvent::VALUE_PRESENT) {
                $session->lastActivityAt = $evtUtc;
            }
        }

        $input = [
            'state' => $currentState,
            'presence' => $session->presenceState,
            'sensor' => $sensor,
            'value' => $value,
            'door_state' => $session->doorState,
            'cycle_kind' => $cycle,
            'now_ms' => $nowMs,
            'occurred_ms' => $evtMs,
            'entry_window_ms' => $entryWindow,
            'presence_guard_ms' => $presenceGuard,
            'vacancy_guard_ms' => $vacancyGuard,
            'active_stay' => $activeStay !== null,
            'access_context' => $activeStay !== null,
            'recent_open' => $recentOpen,
            'recent_close' => $recentClose,
            'entry_confirmed' => $entryConfirmed,
            'is_repeat' => $isRepeat,
            // F180: una repetición del valor de puerta no cambia el ciclo.
            'door_repeat' => $doorRepeat,
            // F180: entrada acreditada por sensores (sin estancia). Se usa para
            // el sentido del ciclo y para no vaciar una sala ocupada, pero no
            // altera `confirmed_entry` (que sigue siendo de la estancia).
            'entry_evidence' => $entryEvidenceMs !== null,
            'radar_health' => $health,
            'radar_silent_absent' => $radarSilentAbsent,
            'policy' => $policy,
            'night' => $night,
            'exit_watch_ms' => StandardOccupancyConfig::exitWatchSeconds($night) * 1000,
            'close_grace_ms' => StandardOccupancyConfig::closeGraceSeconds() * 1000,
            'revert_window_ms' => StandardOccupancyConfig::revertWindowSeconds() * 1000,
            'ghost_sustain_ms' => StandardOccupancyConfig::ghostSustainSeconds() * 1000,
            'uncertain_resolve_ms' => StandardOccupancyConfig::uncertainResolveSeconds() * 1000,
            'exit_cycle_max_ms' => self::exitCycleLinkMs($night),
            'last_close_ms' => self::toMs($session->lastCloseAt),
            'last_open_ms' => self::toMs($session->lastOpenAt),
            'last_activity_ms' => self::toMs($session->lastActivityAt),
            'vacated_ms' => $vacatedData,
            'ghost_since_ms' => is_array($session->occupancyData) ? ($session->occupancyData['ghost_since_ms'] ?? null) : null,
            'exit_grace_ms' => StandardOccupancyConfig::exitGraceSeconds() * 1000,
            'exit_unconfirmed_ms' => StandardOccupancyConfig::exitUnconfirmedSeconds() * 1000,
            'exit_recheck_ms' => 15_000,
            'quiet_short_ms' => StandardOccupancyConfig::quietShortSeconds() * 1000,
            'quiet_long_ms' => StandardOccupancyConfig::quietLongSeconds() * 1000,
            'quiet_degraded_ms' => StandardOccupancyConfig::quietDegradedSeconds() * 1000,
            'exit_phase' => is_array($session->occupancyData) ? ($session->occupancyData['exit_phase'] ?? '') : '',
            'exit_close_ms' => is_array($session->occupancyData) ? ($session->occupancyData['exit_close_ms'] ?? null) : null,
            'access_pending' => $accessPending,
            'door_trusted' => $doorTrusted,
            'risk_high' => $riskHigh,
            'door_open_suspect_ms' => StandardOccupancyConfig::doorOpenSuspectSeconds() * 1000,
            'door_open_vacancy_ms' => StandardOccupancyConfig::doorOpenVacancySeconds() * 1000,
        ];
        $decision = StandardOccupancyPolicy::decide($input);

        $previousState = $currentState;
        $previousPresence = $session->presenceState;

        // Puerta: el hecho físico se refleja siempre, aunque la ocupación quede
        // en incertidumbre.
        if ($sensor === PresenceEvent::SENSOR_PROXIMITY) {
            $session->lastDoorEventAt = $evtUtc;
            $session->lastDoorValue = $value;
            if ($value === PresenceEvent::VALUE_OPEN) {
                $session->doorState = IotSession::DOOR_OPEN;
                // F202: una república cacheada del contacto no reinicia el
                // reloj de «puerta abierta demasiado tiempo». Si no, el sensor
                // que repite OPEN cada hora impide el auto-saneo de 3 h.
                if (!$doorRepeat) {
                    $session->lastOpenAt = $evtUtc;
                }
            } elseif ($value === PresenceEvent::VALUE_CLOSED) {
                $session->doorState = IotSession::DOOR_CLOSED;
                $session->lastCloseAt = $evtUtc;
            }
        }

        // Presencia: se conserva el valor real del sensor; la ocupación decide
        // por separado si protege o vacía.
        if ($sensor === PresenceEvent::SENSOR_PRESENCE) {
            $session->lastPresenceEventAt = $evtUtc;
            $session->lastPresenceValue = $value;
            if ($value === PresenceEvent::VALUE_PRESENT) {
                $session->lastAbsentSince = null;
            } elseif ($value === PresenceEvent::VALUE_ABSENT
                && $previousPresence !== IotSession::PRESENCE_ABSENT
            ) {
                $session->lastAbsentSince = $evtUtc;
            }
        }

        $session->presenceState = (string) ($decision['presence'] ?? $session->presenceState);
        $session->occupancyState = (string) ($decision['state'] ?? $currentState);

        // F180: la entrada confirmada por sensores se recuerda mientras la sala
        // siga ocupada. Es la prueba de "hay alguien dentro" cuando no hay
        // estancia, y la que impide vaciar por una simple ausencia del radar.
        if ($session->occupancyState === StandardOccupancyPolicy::STATE_OCCUPIED) {
            if ($previousState !== StandardOccupancyPolicy::STATE_OCCUPIED || $entryEvidenceMs === null) {
                $entryEvidenceMs = $evtMs;
            }
        } elseif ($session->occupancyState === StandardOccupancyPolicy::STATE_VACANT_CONFIRMED) {
            $entryEvidenceMs = null;
        }
        $session->entryDeadlineAt = self::fromMs($decision['entry_deadline_ms'] ?? null);
        $session->vacancyDeadlineAt = self::fromMs($decision['vacancy_deadline_ms'] ?? null);
        $session->uncertainSince = self::fromMs($decision['uncertain_since_ms'] ?? null);
        $session->radarHealth = $health;

        $light = (string) ($decision['light'] ?? self::LIGHT_NONE);
        if ($light === self::LIGHT_ON || $light === StandardOccupancyPolicy::LIGHT_CANCEL_OFF) {
            $session->lightDesired = 'ON';
            $session->lightOffAt = null;
        } elseif ($light === self::LIGHT_OFF) {
            $session->lightDesired = 'OFF';
            $delay = self::envInt('STANDARD_LIGHT_OFF_DELAY_SECONDS', 1, 0, 10);
            $session->lightOffAt = $now->modify('+' . $delay . ' seconds')->format('Y-m-d H:i:s.v');
        } elseif ($light === self::LIGHT_NONE
            && $session->occupancyState === StandardOccupancyPolicy::STATE_VACANT_CONFIRMED
            && $health === StandardOccupancyPolicy::HEALTH_OK
            && $session->lightDesired !== 'OFF'
        ) {
            // Un heartbeat de una sala ya vacía no debe dejar la luz encendida
            // indefinidamente. Solo ocurre con radar sano y estado vacío.
            $session->lightDesired = 'OFF';
            $delay = self::envInt('STANDARD_LIGHT_OFF_DELAY_SECONDS', 1, 0, 10);
            $session->lightOffAt = $now->modify('+' . $delay . ' seconds')->format('Y-m-d H:i:s.v');
        }

        $previousOcc = is_array($session->occupancyData) ? $session->occupancyData : [];
        // F142.2: la barrera de alcance se conserva entre eventos y resoluciones
        // de plazo. Solo se reemplaza cuando llega un veredicto nuevo.
        $effectiveRangeGate = $rangeGate
            ?? (is_array($previousOcc['range_gate'] ?? null) ? $previousOcc['range_gate'] : null);
        $effectiveRangeStatus = $rangeStatus !== '' ? $rangeStatus : ($previousOcc['range_status'] ?? null);
        $effectiveConvertedFrom = $rangeGate !== null
            ? ($outOfRange && $sensor === PresenceEvent::SENSOR_PRESENCE ? PresenceEvent::VALUE_PRESENT : null)
            : ($previousOcc['range_gate_converted_from'] ?? null);

        $session->occupancyData = array_merge(
            $previousOcc,
            [
                'reason' => $decision['reason'] ?? null,
                'cycle_kind' => $decision['cycle_kind'] ?? null,
                'entry_evidence_ms' => $entryEvidenceMs,
                'vacated_ms' => $decision['vacated_ms'] ?? null,
                'ghost_since_ms' => $decision['ghost_since_ms'] ?? null,
                'exit_phase' => $decision['exit_phase'] ?? null,
                'exit_close_ms' => $decision['exit_close_ms'] ?? null,
                'door_trusted' => $doorTrusted,
                'radar_signal' => $radarSignal?->signal,
                'radar_level' => $radarSignal?->level,
                'radar_zone' => $radarSignal?->zone,
                'radar_revision' => $radarSignal?->revision,
                'sensor_presence' => $sensor === PresenceEvent::SENSOR_PRESENCE ? $value : null,
                'last_dp1_at' => $sensor === PresenceEvent::SENSOR_PRESENCE ? $evtUtc : null,
                'last_dp9_at' => is_array($meta['distance_report'] ?? null)
                    && ($meta['distance_report']['received_at'] ?? '') !== ''
                    ? (string) $meta['distance_report']['received_at'] : null,
                'last_dp9_m' => is_array($meta['distance_report'] ?? null)
                    && is_numeric($meta['distance_report']['distance_m'] ?? null)
                    ? (float) $meta['distance_report']['distance_m'] : null,
                // F142.2: la barrera de alcance se conserva entre resoluciones
                // de plazo; el panel la muestra aunque el último evento sea un
                // heartbeat o una resolución de `exit-scan`.
                'range_gate' => $effectiveRangeGate,
                'range_status' => $effectiveRangeStatus,
                'range_gate_converted_from' => $effectiveConvertedFrom,
                // F179: la ausencia se aceptó por silencio del radar con última
                // lectura ABSENT (no por una trama de presencia dentro de plazo).
                'radar_silence_absence' => $radarSilentAbsent,
                'presence_guard_ms' => $presenceGuard,
                'vacancy_guard_ms' => $vacancyGuard,
                'entry_window_ms' => $entryWindow,
                'updated_at' => $now->format('Y-m-d\TH:i:s.v\Z'),
            ]
        );

        $session->presenceOutcome = [
            'state' => $session->occupancyState,
            'occupancy_state' => $session->occupancyState,
            'reason' => $decision['reason'] ?? null,
            'outcome' => $session->occupancyState === StandardOccupancyPolicy::STATE_OCCUPIED
                ? 'applied'
                : ($session->occupancyState === StandardOccupancyPolicy::STATE_VACANT_CONFIRMED
                    ? 'vacant'
                    : 'protected'),
            'effective_presence' => $session->presenceState,
            'sensor_presence' => $sensor === PresenceEvent::SENSOR_PRESENCE ? $value : $session->lastPresenceValue,
            'light' => $session->lightDesired,
            'light_desired' => $session->lightDesired,
            'cycle_kind' => $decision['cycle_kind'] ?? null,
            'radar_health' => $health,
            'radar_level' => $radarSignal?->level,
            'radar_zone' => $radarSignal?->zone,
            'radar_revision' => $radarSignal?->revision,
            'decided_at' => $now->format('Y-m-d\TH:i:s.v\Z'),
            'event_at' => $evtUtc,
            'source' => 'standard_occupancy',
            // F179: la ausencia se aceptó por silencio del radar con última
            // lectura ABSENT (no por una trama de presencia dentro de plazo).
            'radar_silence_absence' => $radarSilentAbsent,
            // F142.2: barrera de alcance aplicada a este evento. El panel la
            // publica sin reinterpretarla.
            'range_gate' => $effectiveRangeGate,
            'range_status' => $effectiveRangeStatus,
            'converted_from' => $effectiveConvertedFrom,
        ];

        $stateChanged = $previousState !== $session->occupancyState
            || $previousPresence !== $session->presenceState;

        return [
            'applied' => $stateChanged || $sensor === PresenceEvent::SENSOR_PROXIMITY,
            'state_changed' => $stateChanged,
            'previous_occupancy_state' => $previousState,
            'occupancy_state' => $session->occupancyState,
            'presence_state' => $session->presenceState,
            'light' => $light,
            'door_repeat' => $doorRepeat,
            'reason' => $decision['reason'] ?? null,
            'confirmed_entry' => (bool) ($decision['confirmed_entry'] ?? false),
            'confirmed_exit' => (bool) ($decision['confirmed_exit'] ?? false),
            'radar_health' => $health,
        ];
    }

    /** @return array<string,mixed> */
    private static function staleResult(IotSession $session, string $reason): array
    {
        return [
            'applied' => false,
            'state_changed' => false,
            'occupancy_state' => $session->occupancyState,
            'presence_state' => $session->presenceState,
            'light' => self::LIGHT_NONE,
            'reason' => $reason,
            'confirmed_entry' => false,
            'confirmed_exit' => false,
            'radar_health' => $session->radarHealth,
        ];
    }

    /** @param array<string,mixed> $meta */
    private static function healthFor(IotSession $session, string $sensor, array $meta, int $nowMs): string
    {
        // F139.1: en salas con autoridad, la salud sale SIEMPRE del estado del
        // radar; `stale` y `unknown` protegen, nunca vacían.
        if ($sensor === PresenceEvent::SENSOR_PRESENCE
            && is_array($meta['radar'] ?? null)
            && (bool) ($meta['radar']['authority'] ?? false)
        ) {
            $health = strtolower((string) ($meta['radar']['health'] ?? ''));
            return match ($health) {
                StandardOccupancyPolicy::HEALTH_OK => StandardOccupancyPolicy::HEALTH_OK,
                StandardOccupancyPolicy::HEALTH_STALE => StandardOccupancyPolicy::HEALTH_STALE,
                default => StandardOccupancyPolicy::HEALTH_UNAVAILABLE,
            };
        }

        // F179: la salud la dicta el estado VIVO del radar para cualquier
        // evento, no solo para la presencia. Un evento de puerta calculaba
        // antes la frescura con la última fila de `presence_events` (que solo
        // se escribe en transiciones) y la daba por `stale` aunque el radar
        // estuviera publicando cada ~1,7 s. Eso dejaba la habitación en
        // OCCUPANCY_UNCERTAIN tras abrir y cerrar con el radar en ausencia.
        if (is_array($meta['radar'] ?? null)) {
            $radarHealth = strtolower((string) ($meta['radar']['health'] ?? ''));
            if (in_array($radarHealth, [StandardOccupancyPolicy::HEALTH_OK, StandardOccupancyPolicy::HEALTH_STALE], true)) {
                return $radarHealth;
            }
            // Sin salud utilizable en el snapshot no se inventa: se sigue con
            // la frescura persistida (protege).
        }
        if ($sensor === PresenceEvent::SENSOR_PRESENCE
            && is_array($meta['presence_report'] ?? null)
        ) {
            return StandardOccupancyPolicy::HEALTH_OK;
        }
        $last = $session->lastPresenceEventAt;
        if ($last === null || trim($last) === '') {
            // Sin radar registrado no se puede evaluar; no se inventa presencia.
            return StandardOccupancyPolicy::HEALTH_UNAVAILABLE;
        }
        $lastMs = self::toMs($last);
        if ($lastMs === null) {
            return StandardOccupancyPolicy::HEALTH_UNAVAILABLE;
        }
        $staleMs = self::envInt('RADAR_PRESENCE_STALE_SECONDS', 30, 5, 300) * 1000;
        return ($nowMs - $lastMs) > $staleMs
            ? StandardOccupancyPolicy::HEALTH_STALE
            : StandardOccupancyPolicy::HEALTH_OK;
    }

    /**
     * F179: el radar lleva `RADAR_SILENCE_ABSENCE_SECONDS` sin publicar NADA y
     * lo último que reportó fue ausencia. En ese caso la ausencia se acepta como
     * evidencia (con ciclo de puerta), en lugar de dejar la sala protegida para
     * siempre. Si lo último conocido era presencia, o no hay dato, se protege.
     *
     * @param array<string,mixed> $meta
     */
    private static function radarSilenceAbsent(array $meta): bool
    {
        $radar = is_array($meta['radar'] ?? null) ? $meta['radar'] : null;
        if ($radar === null) {
            return false;
        }
        $threshold = self::envInt('RADAR_SILENCE_ABSENCE_SECONDS', 300, 0, 7200);
        if ($threshold <= 0) {
            return false;
        }
        if (!is_numeric($radar['last_frame_age_seconds'] ?? null)) {
            return false;
        }
        if ((int) $radar['last_frame_age_seconds'] < $threshold) {
            return false;
        }
        $lastPresence = strtoupper((string) ($radar['last_presence_value'] ?? ''));
        return $lastPresence === PresenceEvent::VALUE_ABSENT;
    }

    /**
     * F139: una DP9 positiva dentro del alcance configurado es evidencia de
     * actividad aunque DP1 no haya cambiado en esa trama.
     *
     * @param array<string,mixed> $meta
     */
    private static function distanceActivity(array $meta, IotSession $session): bool
    {
        $distance = null;
        if (is_array($meta['distance_report'] ?? null)
            && is_numeric($meta['distance_report']['distance_m'] ?? null)
        ) {
            $distance = (float) $meta['distance_report']['distance_m'];
        }
        if ($distance === null || $distance <= 0) {
            return false;
        }
        $range = null;
        if (is_array($meta['settings'] ?? null) && is_numeric($meta['settings']['maximum_range'] ?? null)) {
            $range = (float) $meta['settings']['maximum_range'];
        }
        if ($range !== null && $range > 0) {
            return $distance <= $range + 0.2;
        }
        return true;
    }

    /**
     * F143: un ciclo de salida no puede caducar antes de la ventana de salida.
     * El valor configurado (30 s por defecto) era más corto que el fading del
     * radar y que la latencia humana, así que una ausencia real llegaba cuando
     * el ciclo ya se había descartado.
     */
    private static function exitCycleLinkMs(bool $night): int
    {
        $configured = StandardOccupancyConfig::exitCycleMaxSeconds() * 1000;
        $watch = StandardOccupancyConfig::exitWatchSeconds($night) * 1000;
        return max($configured, $watch);
    }

    private static function envInt(string $key, int $default, int $min, int $max): int
    {
        $raw = \App\Support\Config::get($key);
        if ($raw === null || $raw === '' || !is_numeric($raw)) {
            return $default;
        }
        return max($min, min($max, (int) $raw));
    }

    private static function toMysqlUtc(string $value): string
    {
        if ($value === '') {
            return gmdate('Y-m-d H:i:s') . '.000';
        }
        $dt = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    private static function toMs(?string $value): ?int
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $normalized = rtrim(str_replace('T', ' ', trim($value)), 'Z');
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s.u', $normalized, new DateTimeZone('UTC'));
        if ($dt === false) {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normalized, new DateTimeZone('UTC'));
        }
        if ($dt === false) {
            return null;
        }
        return (int) $dt->format('Uv');
    }

    private static function fromMs(mixed $ms): ?string
    {
        if ($ms === null || $ms === '' || !is_numeric($ms)) {
            return null;
        }
        $seconds = intdiv((int) $ms, 1000);
        $millis = (int) $ms % 1000;
        return gmdate('Y-m-d H:i:s', $seconds) . '.' . str_pad((string) $millis, 3, '0', STR_PAD_LEFT);
    }
}

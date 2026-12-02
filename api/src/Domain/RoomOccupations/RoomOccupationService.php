<?php
declare(strict_types=1);

namespace App\Domain\RoomOccupations;

use App\Infrastructure\Db\PdoFactory;
use App\Support\Clock;
use PDO;
use Throwable;

/**
 * F143 — escritor y lector de ocupaciones físicas.
 *
 * Concurrencia:
 *   - Cada mutación bloquea la fila de `rooms` y la ocupación activa.
 *   - `uniq_ro_active_room` impide dos ocupaciones abiertas por sala incluso
 *     si dos procesos compiten.
 *   - Los eventos usan `source_key` único, por lo que reintentos y eventos
 *     duplicados no generan filas nuevas.
 *
 * La ocupación nunca se inventa a partir de datos históricos: solo los eventos
 * que pasan por este servicio crean ocupaciones correlacionadas.
 */
final class RoomOccupationService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? PdoFactory::make();
    }

    // ---------------------------------------------------------------- writes

    /**
     * Credencial aceptada (QR de estancia, llave, ficha o QR maestro).
     *
     * @param array<string,mixed> $context
     * @return array{occupation_id:?int,event_id:?int,participant_id:?int,created:bool}
     */
    public function recordCredentialAccepted(
        int $roomId,
        string $credentialType,
        string $correlationId,
        array $context = []
    ): array {
        if (!self::enabled() || $roomId <= 0) {
            return $this->emptyResult();
        }
        $sourceKey = 'cred:' . ($correlationId !== '' ? $correlationId : ('r' . $roomId . '-' . self::nowMs()));

        return $this->transaction(function () use ($roomId, $credentialType, $correlationId, $context, $sourceKey): array {
            $existing = $this->eventBySourceKey($sourceKey);
            if ($existing !== null) {
                return [
                    'occupation_id' => (int) $existing['occupation_id'],
                    'event_id' => (int) $existing['id'],
                    'participant_id' => $existing['participant_id'] !== null ? (int) $existing['participant_id'] : null,
                    'created' => false,
                ];
            }

            $this->lockRoom($roomId);
            $now = self::nowSql();
            $occupation = $this->findActiveForUpdate($roomId);
            $created = false;
            if ($occupation === null) {
                // F201: una credencial no caduca a los 20-40 s. Se espera a que
                // la puerta abra; si no se usa, la espera es acotada.
                $cycle = RoomOccupationConfig::cycleEnabled();
                $deadline = $cycle ? null : $this->entryDeadline($roomId, $now);
                $cycleState = null;
                $cycleStarted = null;
                if ($cycle) {
                    $initial = EntryCyclePolicy::initialForCredential(
                        $now,
                        RoomOccupationConfig::credentialWaitSeconds()
                    );
                    $deadline = $initial['deadline_at'];
                    $cycleState = $initial['state'];
                    $cycleStarted = $initial['started_at'];
                }
                $occupationId = $this->insertOccupation(
                    $roomId,
                    OccupationStatus::ENTRY_PENDING,
                    'CREDENTIAL',
                    $now,
                    $deadline,
                    null,
                    $cycleState,
                    $cycleStarted
                );
                $occupation = $this->findById($occupationId);
                $created = true;
            } else {
                $status = (string) $occupation['status'];
                if ($status === OccupationStatus::VACANCY_VERIFY || $status === OccupationStatus::UNCERTAIN) {
                    $this->updateStatus(
                        (int) $occupation['id'],
                        OccupationStatus::OCCUPIED,
                        $now,
                        'credential_reentry',
                        false
                    );
                    $occupation = $this->findById((int) $occupation['id']);
                }
            }

            $participant = OccupationParticipantResolver::resolve($credentialType, $context);
            $participantId = $this->upsertParticipant((int) $occupation['id'], $participant, $now);

            $eventId = $this->insertEvent([
                'occupation_id' => (int) $occupation['id'],
                'participant_id' => $participantId,
                'event_type' => OccupationEventType::CREDENTIAL_ACCEPTED,
                'direction' => OccupationEventType::DIRECTION_ENTRY,
                'source' => OccupationEventType::SOURCE_CREDENTIAL,
                'confidence' => OccupationEventType::CONFIDENCE_CONFIRMED,
                'source_key' => $sourceKey,
                'correlation_id' => $correlationId !== '' ? $correlationId : null,
                'occurred_at' => $now,
                'meta_json' => ['credential_type' => $credentialType],
            ]);

            return [
                'occupation_id' => (int) $occupation['id'],
                'event_id' => $eventId,
                'participant_id' => $participantId,
                'created' => $created,
            ];
        });
    }

    /**
     * Movimiento de puerta sin dirección demostrable (compatibilidad F143).
     *
     * @deprecated F199: usa `recordDoorState(..., 'OPEN')`, que deja el estado
     * físico real en el tipo de evento.
     *
     * @return array{occupation_id:?int,event_id:?int}
     */
    public function recordDoorMovement(
        int $roomId,
        string $occurredAt,
        string $sourceKey,
        ?int $presenceEventId = null
    ): array {
        return $this->recordDoorState($roomId, $occurredAt, 'OPEN', $sourceKey, $presenceEventId);
    }

    /**
     * F199 — estado físico de la puerta con su dirección real.
     *
     * `OPEN` abre o reutiliza la ocupación de la sala (F143). `CLOSED` solo se
     * adjunta a una ocupación activa: cerrar una puerta no demuestra por sí
     * solo que alguien haya estado dentro, así que **nunca** crea una ocupación
     * nueva. El sentido (entrada/salida) sigue siendo desconocido: el sensor
     * solo prueba que la puerta se abrió o se cerró.
     *
     * @param string $state `OPEN` o `CLOSED` (cualquier otro valor es `OPEN`).
     * @return array{occupation_id:?int,event_id:?int}
     */
    public function recordDoorState(
        int $roomId,
        string $occurredAt,
        string $state,
        string $sourceKey,
        ?int $presenceEventId = null
    ): array {
        if (!self::enabled() || $roomId <= 0) {
            return ['occupation_id' => null, 'event_id' => null];
        }
        $closed = strtoupper($state) === 'CLOSED';
        $key = 'door:' . ($sourceKey !== '' ? $sourceKey : ('r' . $roomId . '-' . self::nowMs()));

        return $this->transaction(function () use ($roomId, $occurredAt, $key, $presenceEventId, $closed): array {
            $existing = $this->eventBySourceKey($key);
            if ($existing !== null) {
                return [
                    'occupation_id' => (int) $existing['occupation_id'],
                    'event_id' => (int) $existing['id'],
                ];
            }
            $this->lockRoom($roomId);
            $now = self::nowSql();
            $occupation = $this->findActiveForUpdate($roomId);
            $cycleEnabled = RoomOccupationConfig::cycleEnabled();
            if ($occupation === null) {
                if ($closed) {
                    // Un cierre no crea ocupación: no hay evidencia de entrada.
                    return ['occupation_id' => null, 'event_id' => null];
                }
                $deadline = $cycleEnabled ? null : $this->entryDeadline($roomId, $occurredAt);
                $cycleState = null;
                $cycleStarted = null;
                if ($cycleEnabled) {
                    $initial = EntryCyclePolicy::initialForDoorOpen(
                        $occurredAt,
                        RoomOccupationConfig::openCapSeconds()
                    );
                    $deadline = $initial['deadline_at'];
                    $cycleState = $initial['state'];
                    $cycleStarted = $initial['started_at'];
                }
                $occupationId = $this->insertOccupation(
                    $roomId,
                    OccupationStatus::ENTRY_PENDING,
                    'SENSORS',
                    $occurredAt,
                    $deadline,
                    null,
                    $cycleState,
                    $cycleStarted
                );
                $occupation = $this->findById($occupationId);
                $participantId = $this->upsertParticipant(
                    $occupationId,
                    OccupationParticipantResolver::sensorOnly(),
                    $occurredAt
                );
            } else {
                $participantId = $this->upsertParticipant(
                    (int) $occupation['id'],
                    OccupationParticipantResolver::sensorOnly(),
                    $occurredAt
                );
                // F201: la ocupación provisional sigue viva mientras la puerta
                // está abierta. El cierre cambia el plazo a la guarda corta y
                // la confirmación del motor reutiliza esta misma fila.
                if ($cycleEnabled && (string) $occupation['status'] === OccupationStatus::ENTRY_PENDING) {
                    if ($closed) {
                        $cycle = EntryCyclePolicy::onDoorClose(
                            $occurredAt,
                            $this->closeGuardForRoom($roomId)
                        );
                        $this->updateEntryCycle(
                            (int) $occupation['id'],
                            $cycle['state'],
                            $occupation['entry_cycle_started_at'] ?? null,
                            $cycle['deadline_at'],
                            $occurredAt
                        );
                    } else {
                        $cycle = EntryCyclePolicy::onDoorOpen(
                            (string) ($occupation['entry_cycle_state'] ?? ''),
                            $occupation['entry_cycle_started_at'] ?? null,
                            $occurredAt,
                            RoomOccupationConfig::openCapSeconds()
                        );
                        $this->updateEntryCycle(
                            (int) $occupation['id'],
                            $cycle['state'],
                            $cycle['started_at'],
                            $cycle['deadline_at'],
                            $occurredAt
                        );
                    }
                }
            }
            $eventId = $this->insertEvent([
                'occupation_id' => (int) $occupation['id'],
                'participant_id' => $participantId,
                'event_type' => $closed
                    ? OccupationEventType::DOOR_CLOSED
                    : OccupationEventType::DOOR_OPENED,
                'direction' => OccupationEventType::DIRECTION_UNKNOWN,
                'source' => OccupationEventType::SOURCE_DOOR,
                'confidence' => OccupationEventType::CONFIDENCE_CONFIRMED,
                'source_key' => $key,
                'presence_event_id' => $presenceEventId,
                'occurred_at' => $occurredAt !== '' ? $occurredAt : $now,
                'meta_json' => [
                    'note' => $closed ? 'door_closed' : 'door_opened',
                    'door_state' => $closed ? 'CLOSED' : 'OPEN',
                ],
            ]);
            return ['occupation_id' => (int) $occupation['id'], 'event_id' => $eventId];
        });
    }

    /**
     * Presencia/entrada confirmada por el motor.
     *
     * @return array{occupation_id:?int,event_id:?int}
     */
    public function recordOccupancyConfirmed(
        int $roomId,
        string $occurredAt,
        string $sourceKey
    ): array {
        if (!self::enabled() || $roomId <= 0) {
            return ['occupation_id' => null, 'event_id' => null];
        }
        $key = 'present:' . ($sourceKey !== '' ? $sourceKey : ('r' . $roomId . '-' . self::nowMs()));

        return $this->transaction(function () use ($roomId, $occurredAt, $key): array {
            $existing = $this->eventBySourceKey($key);
            if ($existing !== null) {
                return ['occupation_id' => (int) $existing['occupation_id'], 'event_id' => (int) $existing['id']];
            }
            $this->lockRoom($roomId);
            $now = self::nowSql();
            $at = $occurredAt !== '' ? $occurredAt : $now;
            $occupation = $this->findActiveForUpdate($roomId);
            $cycleEnabled = RoomOccupationConfig::cycleEnabled();
            // F202: solo se registra «presencia confirmada» cuando la ocupación
            // nace o cuando una entrada pendiente se confirma. Las vueltas de
            // INCERTIDUMBRE a OCUPADO (radar que pierde a una persona quieta)
            // no son entradas nuevas: antes generaban decenas de filas
            // «Presencia confirmada · Entrada» en una sola ocupación.
            $insertEvent = false;
            if ($occupation === null) {
                $occupationId = $this->insertOccupation(
                    $roomId,
                    OccupationStatus::OCCUPIED,
                    'SENSORS',
                    $at,
                    null,
                    $at,
                    $cycleEnabled ? EntryCyclePolicy::STATE_CONFIRMED : null,
                    $cycleEnabled ? $at : null,
                    $cycleEnabled ? $at : null
                );
                $occupation = $this->findById($occupationId);
                $participantId = $this->upsertParticipant(
                    $occupationId,
                    OccupationParticipantResolver::sensorOnly(),
                    $at
                );
                $insertEvent = true;
            } else {
                $participantId = $this->upsertParticipant(
                    (int) $occupation['id'],
                    OccupationParticipantResolver::sensorOnly(),
                    $at
                );
                $previousStatus = (string) $occupation['status'];
                if ($previousStatus === OccupationStatus::ENTRY_PENDING) {
                    $this->updateStatus((int) $occupation['id'], OccupationStatus::OCCUPIED, $at, 'presence_confirmed', false);
                    $insertEvent = true;
                } elseif (in_array($previousStatus, [OccupationStatus::UNCERTAIN, OccupationStatus::VACANCY_VERIFY], true)) {
                    $this->updateStatus((int) $occupation['id'], OccupationStatus::OCCUPIED, $at, 'presence_confirmed', false);
                }
                if ($cycleEnabled && $previousStatus !== OccupationStatus::OCCUPIED) {
                    $this->confirmEntryCycle((int) $occupation['id'], $at);
                }
            }
            if (!$insertEvent) {
                return ['occupation_id' => (int) $occupation['id'], 'event_id' => null];
            }
            $eventId = $this->insertEvent([
                'occupation_id' => (int) $occupation['id'],
                'participant_id' => $participantId,
                'event_type' => OccupationEventType::PRESENCE_CONFIRMED,
                'direction' => OccupationEventType::DIRECTION_ENTRY,
                'source' => OccupationEventType::SOURCE_PRESENCE,
                'confidence' => OccupationEventType::CONFIDENCE_CONFIRMED,
                'source_key' => $key,
                'occurred_at' => $at,
            ]);
            return ['occupation_id' => (int) $occupation['id'], 'event_id' => $eventId];
        });
    }

    /** @return array{occupation_id:?int,event_id:?int} */
    public function recordVacancyVerifyStarted(int $roomId, string $cycleKey, string $occurredAt): array
    {
        if (!self::enabled() || $roomId <= 0 || $cycleKey === '') {
            return ['occupation_id' => null, 'event_id' => null];
        }
        $key = 'vacancy:start:' . $roomId . ':' . $cycleKey;

        return $this->transaction(function () use ($roomId, $key, $occurredAt, $cycleKey): array {
            $existing = $this->eventBySourceKey($key);
            if ($existing !== null) {
                return ['occupation_id' => (int) $existing['occupation_id'], 'event_id' => (int) $existing['id']];
            }
            $this->lockRoom($roomId);
            $occupation = $this->findActiveForUpdate($roomId);
            if ($occupation === null) {
                return ['occupation_id' => null, 'event_id' => null];
            }
            $at = $occurredAt !== '' ? $occurredAt : self::nowSql();
            if ((string) $occupation['status'] === OccupationStatus::ENTRY_PENDING) {
                // Nunca se confirmó presencia: la ventana termina aquí, sin
                // inventar una salida de una ocupación que no llegó a existir.
                $cycleState = isset($occupation['entry_cycle_state']) ? (string) $occupation['entry_cycle_state'] : null;
                $cycleReason = RoomOccupationConfig::cycleEnabled()
                    ? EntryCyclePolicy::expirationReason($cycleState)
                    : 'exit_without_entry';
                $this->close((int) $occupation['id'], OccupationStatus::ENTRY_NOT_CONFIRMED, $at, 'exit_without_entry');
                if (RoomOccupationConfig::cycleEnabled()) {
                    $this->pdo->prepare(
                        'UPDATE room_occupations SET entry_cycle_state = :s WHERE id = :id'
                    )->execute([':s' => EntryCyclePolicy::STATE_EXPIRED, ':id' => (int) $occupation['id']]);
                }
                $this->insertEvent([
                    'occupation_id' => (int) $occupation['id'],
                    'event_type' => OccupationEventType::ENTRY_TIMEOUT,
                    'direction' => OccupationEventType::DIRECTION_UNKNOWN,
                    'source' => OccupationEventType::SOURCE_ENGINE,
                    'confidence' => OccupationEventType::CONFIDENCE_CONFIRMED,
                    'source_key' => 'timeout-exit:' . $occupation['id'],
                    'occurred_at' => $at,
                    'meta_json' => [
                        'cycle_key' => $cycleKey,
                        'cycle_state' => $cycleState,
                        'reason' => $cycleReason,
                    ],
                ]);
                return ['occupation_id' => (int) $occupation['id'], 'event_id' => null];
            }
            if (OccupationStatus::canTransition((string) $occupation['status'], OccupationStatus::VACANCY_VERIFY)) {
                $stmt = $this->pdo->prepare(
                    'UPDATE room_occupations
                        SET status = :s, vacancy_started_at = :at, updated_at = UTC_TIMESTAMP(3)
                      WHERE id = :id'
                );
                $stmt->execute([':s' => OccupationStatus::VACANCY_VERIFY, ':at' => $at, ':id' => $occupation['id']]);
            }
            $eventId = $this->insertEvent([
                'occupation_id' => (int) $occupation['id'],
                'event_type' => OccupationEventType::VACANCY_VERIFY_STARTED,
                'direction' => OccupationEventType::DIRECTION_EXIT,
                'source' => OccupationEventType::SOURCE_ENGINE,
                'confidence' => OccupationEventType::CONFIDENCE_INFERRED,
                'source_key' => $key,
                'occurred_at' => $at,
                'meta_json' => ['cycle_key' => $cycleKey],
            ]);
            return ['occupation_id' => (int) $occupation['id'], 'event_id' => $eventId];
        });
    }

    /**
     * @param array<string,mixed> $context Motivo y estados de la cancelación
     *        (`reason`, `previous_state`, `current_state`, `presence`, `radar_health`).
     * @return array{occupation_id:?int,event_id:?int}
     */
    public function recordVacancyVerifyCancelled(
        int $roomId,
        string $cycleKey,
        string $occurredAt,
        array $context = []
    ): array {
        if (!self::enabled() || $roomId <= 0 || $cycleKey === '') {
            return ['occupation_id' => null, 'event_id' => null];
        }
        $key = 'vacancy:cancel:' . $roomId . ':' . $cycleKey;

        return $this->transaction(function () use ($roomId, $key, $occurredAt, $cycleKey, $context): array {
            $existing = $this->eventBySourceKey($key);
            if ($existing !== null) {
                return ['occupation_id' => (int) $existing['occupation_id'], 'event_id' => (int) $existing['id']];
            }
            $this->lockRoom($roomId);
            $occupation = $this->findActiveForUpdate($roomId);
            if ($occupation === null) {
                return ['occupation_id' => null, 'event_id' => null];
            }
            $at = $occurredAt !== '' ? $occurredAt : self::nowSql();
            if (OccupationStatus::canTransition((string) $occupation['status'], OccupationStatus::OCCUPIED)) {
                $stmt = $this->pdo->prepare(
                    'UPDATE room_occupations
                        SET status = :s, vacancy_started_at = NULL, updated_at = UTC_TIMESTAMP(3)
                      WHERE id = :id'
                );
                $stmt->execute([':s' => OccupationStatus::OCCUPIED, ':id' => $occupation['id']]);
            }
            $eventId = $this->insertEvent([
                'occupation_id' => (int) $occupation['id'],
                'event_type' => OccupationEventType::VACANCY_VERIFY_CANCELLED,
                'direction' => OccupationEventType::DIRECTION_UNKNOWN,
                'source' => OccupationEventType::SOURCE_ENGINE,
                'confidence' => OccupationEventType::CONFIDENCE_CONFIRMED,
                'source_key' => $key,
                'occurred_at' => $at,
                'meta_json' => array_merge(['cycle_key' => $cycleKey], $context),
            ]);
            return ['occupation_id' => (int) $occupation['id'], 'event_id' => $eventId];
        });
    }

    /**
     * @param string $reason Motivo del cierre (`vacancy_confirmed` o
     *        `door_open_long_absence`, F202).
     * @return array{occupation_id:?int,event_id:?int}
     */
    public function recordVacancyConfirmed(
        int $roomId,
        string $cycleKey,
        string $occurredAt,
        string $reason = 'vacancy_confirmed'
    ): array {
        if (!self::enabled() || $roomId <= 0 || $cycleKey === '') {
            return ['occupation_id' => null, 'event_id' => null];
        }
        $key = 'vacancy:done:' . $roomId . ':' . $cycleKey;

        return $this->transaction(function () use ($roomId, $key, $occurredAt, $cycleKey, $reason): array {
            $existing = $this->eventBySourceKey($key);
            if ($existing !== null) {
                return ['occupation_id' => (int) $existing['occupation_id'], 'event_id' => (int) $existing['id']];
            }
            $this->lockRoom($roomId);
            $occupation = $this->findActiveForUpdate($roomId);
            if ($occupation === null) {
                return ['occupation_id' => null, 'event_id' => null];
            }
            if ((string) $occupation['status'] === OccupationStatus::ENTRY_PENDING) {
                // Una entrada que nunca se confirmó no puede cerrarse como
                // COMPLETED: la cierra el vencimiento de entrada (F143).
                return ['occupation_id' => (int) $occupation['id'], 'event_id' => null];
            }
            $at = $occurredAt !== '' ? $occurredAt : self::nowSql();
            $this->close((int) $occupation['id'], OccupationStatus::COMPLETED, $at, $reason);
            $eventId = $this->insertEvent([
                'occupation_id' => (int) $occupation['id'],
                'event_type' => OccupationEventType::VACANCY_CONFIRMED,
                'direction' => OccupationEventType::DIRECTION_EXIT,
                'source' => OccupationEventType::SOURCE_ENGINE,
                'confidence' => OccupationEventType::CONFIDENCE_CONFIRMED,
                'source_key' => $key,
                'occurred_at' => $at,
                'meta_json' => ['cycle_key' => $cycleKey, 'close_reason' => $reason],
            ]);
            return ['occupation_id' => (int) $occupation['id'], 'event_id' => $eventId];
        });
    }

    public function closeManually(int $roomId, string $reason = 'manual', ?string $actor = null): bool
    {
        if (!self::enabled() || $roomId <= 0) {
            return false;
        }
        return $this->transaction(function () use ($roomId, $reason, $actor): bool {
            $this->lockRoom($roomId);
            $occupation = $this->findActiveForUpdate($roomId);
            if ($occupation === null) {
                return false;
            }
            $at = self::nowSql();
            $this->close((int) $occupation['id'], OccupationStatus::MANUALLY_CLOSED, $at, $reason);
            $this->insertEvent([
                'occupation_id' => (int) $occupation['id'],
                'event_type' => OccupationEventType::MANUAL_CLOSE,
                'direction' => OccupationEventType::DIRECTION_UNKNOWN,
                'source' => OccupationEventType::SOURCE_MANUAL,
                'confidence' => OccupationEventType::CONFIDENCE_CONFIRMED,
                'source_key' => 'manual:' . $occupation['id'] . ':' . self::nowMs(),
                'occurred_at' => $at,
                'meta_json' => ['reason' => $reason, 'actor' => $actor],
            ]);
            return true;
        });
    }

    /**
     * Cierra ocupaciones pendientes cuya ventana de entrada venció.
     * Devuelve cuántas cerró.
     */
    public function expirePending(int $limit = 100): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $stmt = $this->pdo->prepare(
            "SELECT id, room_id, entry_deadline_at, entry_cycle_state
               FROM room_occupations
              WHERE status = :s
                AND entry_deadline_at IS NOT NULL
                AND entry_deadline_at <= UTC_TIMESTAMP(3)
              ORDER BY entry_deadline_at ASC
              LIMIT :lim"
        );
        $stmt->bindValue(':s', OccupationStatus::ENTRY_PENDING);
        $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $closed = 0;
        foreach ($rows as $row) {
            $closed += $this->transaction(function () use ($row): int {
                $this->lockRoom((int) $row['room_id']);
                $occ = $this->findActiveForUpdate((int) $row['room_id']);
                if ($occ === null || (string) $occ['status'] !== OccupationStatus::ENTRY_PENDING) {
                    return 0;
                }
                $at = self::nowSql();
                // Otra transacción (una presencia o un cierre) pudo ampliar el
                // plazo mientras esperábamos el bloqueo. No se cierra entonces.
                $deadline = $occ['entry_deadline_at'] ?? null;
                if ($deadline === null || (string) $deadline > $at) {
                    return 0;
                }
                $cycleState = isset($occ['entry_cycle_state']) ? (string) $occ['entry_cycle_state'] : null;
                $reason = RoomOccupationConfig::cycleEnabled()
                    ? EntryCyclePolicy::expirationReason($cycleState)
                    : 'entry_timeout';
                $this->close((int) $occ['id'], OccupationStatus::ENTRY_NOT_CONFIRMED, $at, $reason);
                if (RoomOccupationConfig::cycleEnabled()) {
                    $this->pdo->prepare(
                        'UPDATE room_occupations SET entry_cycle_state = :s WHERE id = :id'
                    )->execute([':s' => EntryCyclePolicy::STATE_EXPIRED, ':id' => (int) $occ['id']]);
                }
                $this->insertEvent([
                    'occupation_id' => (int) $occ['id'],
                    'event_type' => OccupationEventType::ENTRY_TIMEOUT,
                    'direction' => OccupationEventType::DIRECTION_UNKNOWN,
                    'source' => OccupationEventType::SOURCE_ENGINE,
                    'confidence' => OccupationEventType::CONFIDENCE_CONFIRMED,
                    'source_key' => 'timeout:' . $occ['id'],
                    'occurred_at' => $at,
                    'meta_json' => [
                        'cycle_state' => $cycleState,
                        'reason' => $reason,
                    ],
                ]);
                return 1;
            });
        }
        return $closed;
    }

    public function linkCameraEvent(int $occupationEventId, int $cameraEventId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE room_occupation_events
                SET hotel_camera_event_id = :ce
              WHERE id = :id AND (hotel_camera_event_id IS NULL OR hotel_camera_event_id = :ce2)'
        );
        $stmt->execute([':ce' => $cameraEventId, ':id' => $occupationEventId, ':ce2' => $cameraEventId]);
    }

    public function linkCameraEventByCycle(string $cycleKey, int $cameraEventId): void
    {
        if ($cycleKey === '') {
            return;
        }
        $stmt = $this->pdo->prepare(
            "UPDATE room_occupation_events
                SET hotel_camera_event_id = :ce
              WHERE source_key LIKE :prefix LIMIT 1"
        );
        $stmt->execute([':ce' => $cameraEventId, ':prefix' => 'vacancy:%:%:' . $cycleKey]);
    }

    // ---------------------------------------------------------------- reads

    /**
     * @param array{from?:?string,to?:?string,status?:?string,origin?:?string,with_video?:bool,limit?:int,cursor?:?string} $filters
     * @return array{items:list<array<string,mixed>>,next_cursor:?string}
     */
    public function listForRoom(int $roomId, array $filters = []): array
    {
        $this->expirePending(200);
        $limit = max(1, min(100, (int) ($filters['limit'] ?? 50)));
        $where = ['o.room_id = :room'];
        $params = [':room' => $roomId];

        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        if (is_string($from) && $from !== '') {
            $where[] = 'o.opened_at >= :from';
            $params[':from'] = $from . ' 00:00:00.000';
        }
        if (is_string($to) && $to !== '') {
            $where[] = 'o.opened_at <= :to';
            $params[':to'] = $to . ' 23:59:59.999';
        }
        if ($from === null && $to === null) {
            // Por defecto: abiertas + las cerradas de hoy (UTC).
            $where[] = "(o.active_marker = 1 OR o.opened_at >= UTC_DATE())";
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $where[] = 'o.status = :status';
            $params[':status'] = $status;
        }
        $origin = trim((string) ($filters['origin'] ?? ''));
        if ($origin !== '') {
            $where[] = 'o.origin = :origin';
            $params[':origin'] = $origin;
        }
        if (!empty($filters['with_video'])) {
            $where[] = 'EXISTS (SELECT 1 FROM room_occupation_events e2
                                JOIN hotel_camera_events ce2 ON ce2.id = e2.hotel_camera_event_id
                                JOIN hotel_camera_event_targets t2 ON t2.event_id = ce2.id
                                JOIN hotel_camera_clips cl2 ON cl2.id = t2.clip_id
                                WHERE e2.occupation_id = o.id AND cl2.status = "SAVED")';
        }

        $cursor = $filters['cursor'] ?? null;
        if (is_string($cursor) && $cursor !== '') {
            [$cursorAt, $cursorId] = array_pad(explode('|', $cursor, 2), 2, '0');
            $where[] = '(o.opened_at < :cursor_at OR (o.opened_at = :cursor_at2 AND o.id < :cursor_id))';
            $params[':cursor_at'] = $cursorAt;
            $params[':cursor_at2'] = $cursorAt;
            $params[':cursor_id'] = (int) $cursorId;
        }

        $sql = 'SELECT o.*, r.code AS room_code, rt.name AS room_type
                  FROM room_occupations o
                  JOIN rooms r ON r.id = o.room_id
                  LEFT JOIN room_types rt ON rt.id = r.room_type_id
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY (o.active_marker IS NULL) ASC, o.opened_at DESC, o.id DESC
                 LIMIT ' . ($limit + 1);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            $rows = array_slice($rows, 0, $limit);
        }

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->formatOccupation($row);
        }
        $next = null;
        if ($hasMore && $rows !== []) {
            $last = end($rows);
            $next = (string) $last['opened_at'] . '|' . (int) $last['id'];
        }
        return ['items' => $items, 'next_cursor' => $next];
    }

    /** @return array<string,mixed>|null */
    public function detail(int $occupationId): ?array
    {
        $this->expirePending(200);
        $stmt = $this->pdo->prepare(
            'SELECT o.*, r.code AS room_code, rt.name AS room_type
               FROM room_occupations o
               JOIN rooms r ON r.id = o.room_id
               LEFT JOIN room_types rt ON rt.id = r.room_type_id
              WHERE o.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $occupationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $base = $this->formatOccupation($row);
        $base['participants'] = $this->participants($occupationId);
        $base['events'] = $this->eventsWithClips($occupationId);
        $base['legacy_events'] = $this->legacyEvents((int) $row['room_id'], (string) $row['opened_at'], $row['closed_at'] ?? null);
        return $base;
    }

    /**
     * Contadores agregados para el listado de habitaciones.
     *
     * @param list<int> $roomIds
     * @return array<int,array{active:bool,today_count:int,attention_count:int}>
     */
    public function summaryForRooms(array $roomIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $roomIds), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $in = implode(',', $ids);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['active' => false, 'today_count' => 0, 'attention_count' => 0];
        }
        $stmt = $this->pdo->query(
            "SELECT room_id,
                    SUM(CASE WHEN active_marker = 1 THEN 1 ELSE 0 END) AS active_count,
                    SUM(CASE WHEN opened_at >= UTC_DATE() THEN 1 ELSE 0 END) AS today_count,
                    SUM(CASE WHEN status IN ('ENTRY_NOT_CONFIRMED','UNCERTAIN','MANUALLY_CLOSED') THEN 1 ELSE 0 END) AS attention_count
               FROM room_occupations
              WHERE room_id IN ({$in})
              GROUP BY room_id"
        );
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $id = (int) $row['room_id'];
            $out[$id] = [
                'active' => ((int) $row['active_count']) > 0,
                'today_count' => (int) $row['today_count'],
                'attention_count' => (int) $row['attention_count'],
            ];
        }
        return $out;
    }

    // ------------------------------------------------------------- formatting

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function formatOccupation(array $row): array
    {
        $id = (int) $row['id'];
        $status = (string) $row['status'];
        $opened = (string) $row['opened_at'];
        $closed = $row['closed_at'] !== null ? (string) $row['closed_at'] : null;
        $participants = $this->participants($id);
        $counts = $this->eventCounts($id);
        $video = $this->videoSummary($id);
        $labels = array_map(static fn(array $p): string => (string) ($p['display_label'] ?: $p['participant_type']), $participants);

        $attention = [];
        if ($status === OccupationStatus::ENTRY_NOT_CONFIRMED) {
            $attention[] = 'entry_not_confirmed';
        }
        if ($status === OccupationStatus::MANUALLY_CLOSED) {
            $attention[] = 'manual_close';
        }
        if ($status === OccupationStatus::UNCERTAIN) {
            $attention[] = 'uncertain';
        }
        if ($video['state'] === 'NO_CAMERA' && $opened !== '') {
            $attention[] = 'no_camera';
        }

        return [
            'id' => $id,
            'room_id' => (int) $row['room_id'],
            'room_code' => $row['room_code'] ?? null,
            'room_type' => $row['room_type'] ?? null,
            'status' => $status,
            'status_label' => OccupationStatus::label($status),
            'origin' => (string) $row['origin'],
            'opened_at' => $opened,
            'confirmed_at' => $row['confirmed_at'],
            'vacancy_started_at' => $row['vacancy_started_at'],
            'closed_at' => $closed,
            'duration_seconds' => self::secondsBetween($opened, $closed ?? self::nowSql()),
            'open' => OccupationStatus::isOpen($status),
            'participant_labels' => $labels,
            'participants' => $participants,
            'counts' => $counts,
            'video' => $video,
            'attention' => $attention,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function participants(int $occupationId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, participant_key, participant_type, stay_id, worker_id,
                    worker_session_id, access_key_id, role_id, display_label_snapshot,
                    first_seen_at, last_seen_at
               FROM room_occupation_participants
              WHERE occupation_id = :id
              ORDER BY first_seen_at ASC, id ASC'
        );
        $stmt->execute([':id' => $occupationId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['display_label'] = (string) ($row['display_label_snapshot'] ?? '');
        }
        unset($row);
        return $rows;
    }

    /** @return array{entries:int,movements:int,presence:int,exit_attempts:int} */
    private function eventCounts(int $occupationId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                SUM(CASE WHEN event_type = :cred THEN 1 ELSE 0 END) AS entries,
                -- F199: solo las aperturas cuentan como movimiento; el cierre
                -- acompaña a la apertura del mismo ciclo y no duplica la cifra.
                SUM(CASE WHEN event_type IN (:move, :opened) THEN 1 ELSE 0 END) AS movements,
                SUM(CASE WHEN event_type = :pres THEN 1 ELSE 0 END) AS presence_events,
                SUM(CASE WHEN event_type IN (:vstart,:vcancel,:vdone) THEN 1 ELSE 0 END) AS exit_attempts
               FROM room_occupation_events WHERE occupation_id = :id'
        );
        $stmt->execute([
            ':cred' => OccupationEventType::CREDENTIAL_ACCEPTED,
            ':move' => OccupationEventType::DOOR_MOVEMENT,
            ':opened' => OccupationEventType::DOOR_OPENED,
            ':pres' => OccupationEventType::PRESENCE_CONFIRMED,
            ':vstart' => OccupationEventType::VACANCY_VERIFY_STARTED,
            ':vcancel' => OccupationEventType::VACANCY_VERIFY_CANCELLED,
            ':vdone' => OccupationEventType::VACANCY_CONFIRMED,
            ':id' => $occupationId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'entries' => (int) ($row['entries'] ?? 0),
            'movements' => (int) ($row['movements'] ?? 0),
            'presence' => (int) ($row['presence_events'] ?? 0),
            'exit_attempts' => (int) ($row['exit_attempts'] ?? 0),
        ];
    }

    /** @return array<string,mixed> */
    private function videoSummary(int $occupationId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT cl.status, COUNT(*) AS c
               FROM room_occupation_events e
               JOIN hotel_camera_events ce ON ce.id = e.hotel_camera_event_id
               JOIN hotel_camera_event_targets t ON t.event_id = ce.id
               JOIN hotel_camera_clips cl ON cl.id = t.clip_id
              WHERE e.occupation_id = :id
              GROUP BY cl.status"
        );
        $stmt->execute([':id' => $occupationId]);
        $byStatus = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $byStatus[(string) $row['status']] = (int) $row['c'];
        }
        $total = array_sum($byStatus);
        if ($total === 0) {
            return ['state' => 'NO_CAMERA', 'clips' => 0, 'saved' => 0, 'poster_url' => null];
        }
        $saved = $byStatus['SAVED'] ?? 0;
        $poster = null;
        if ($saved > 0) {
            $p = $this->pdo->prepare(
                "SELECT cl.id, cl.poster_path
                   FROM room_occupation_events e
                   JOIN hotel_camera_events ce ON ce.id = e.hotel_camera_event_id
                   JOIN hotel_camera_event_targets t ON t.event_id = ce.id
                   JOIN hotel_camera_clips cl ON cl.id = t.clip_id
                  WHERE e.occupation_id = :id AND cl.status = 'SAVED'
                  ORDER BY (e.event_type = 'VACANCY_CONFIRMED') DESC, e.occurred_at ASC, cl.id ASC
                  LIMIT 1"
            );
            $p->execute([':id' => $occupationId]);
            $prow = $p->fetch(PDO::FETCH_ASSOC);
            if ($prow !== false && !empty($prow['poster_path'])) {
                $poster = '/api/v1/hotel-camera-clips/' . (int) $prow['id'] . '/poster';
            }
        }
        return [
            'state' => $saved > 0 ? 'SAVED' : ((($byStatus['RECORDING'] ?? 0) + ($byStatus['PENDING'] ?? 0)) > 0 ? 'PENDING' : 'FAILED'),
            'clips' => $total,
            'saved' => $saved,
            'poster_url' => $poster,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function eventsWithClips(int $occupationId): array
    {
        // F199.1: el estado físico de la puerta se toma también del evento de
        // presencia vinculado, para que una fila histórica `DOOR_MOVEMENT`
        // pueda decir «Puerta abierta/cerrada» aunque no se haya migrado.
        $stmt = $this->pdo->prepare(
            'SELECT e.id, participant_id, event_type, direction, source, confidence,
                    source_key, access_event_id, key_access_event_id, presence_event_id,
                    hotel_camera_event_id, correlation_id, e.occurred_at, e.meta_json,
                    pe.sensor AS presence_sensor, pe.value AS presence_value
               FROM room_occupation_events e
               LEFT JOIN presence_events pe ON pe.id = e.presence_event_id
              WHERE e.occupation_id = :id
              ORDER BY e.occurred_at ASC, e.id ASC'
        );
        $stmt->execute([':id' => $occupationId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$src) {
            $src['door_state'] = self::doorStateOf(
                (string) $src['event_type'],
                isset($src['presence_sensor']) ? (string) $src['presence_sensor'] : null,
                isset($src['presence_value']) ? (string) $src['presence_value'] : null
            );
            unset($src['presence_sensor'], $src['presence_value']);
        }
        unset($src);
        $cameraIds = array_values(array_filter(array_map(
            static fn(array $r): int => (int) ($r['hotel_camera_event_id'] ?? 0),
            $rows
        )));
        $clipsByEvent = $this->clipsForCameraEvents($cameraIds);
        $lastExitClips = [];
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['meta'] = $row['meta_json'] !== null ? json_decode((string) $row['meta_json'], true) : null;
            $ceId = (int) ($row['hotel_camera_event_id'] ?? 0);
            $row['clips'] = $clipsByEvent[$ceId] ?? [];
            if ($row['event_type'] === OccupationEventType::VACANCY_VERIFY_STARTED && $row['clips'] !== []) {
                $lastExitClips = $row['clips'];
            }
            // El vídeo de salida se grabó al iniciar la verificación. Se
            // muestra también en el cierre para que la última fila de la
            // cronología tenga su vídeo, sin duplicar el clip.
            if ($row['event_type'] === OccupationEventType::VACANCY_CONFIRMED && $row['clips'] === []) {
                $row['clips'] = $lastExitClips;
            }
        }
        unset($row);
        return $rows;
    }

    /**
     * F199.1 — estado físico que declara un evento de puerta.
     *
     * Los tipos nuevos lo llevan implícito. Las filas históricas
     * (`DOOR_MOVEMENT`) lo sacan del evento de presencia vinculado, que es la
     * misma evidencia que usó el motor para decidir. Si no hay evidencia,
     * `null`: nunca se inventa el estado.
     */
    public static function doorStateOf(string $eventType, ?string $presenceSensor, ?string $presenceValue): ?string
    {
        $type = strtoupper($eventType);
        if ($type === OccupationEventType::DOOR_OPENED) {
            return 'OPEN';
        }
        if ($type === OccupationEventType::DOOR_CLOSED) {
            return 'CLOSED';
        }
        if ($type !== OccupationEventType::DOOR_MOVEMENT) {
            return null;
        }
        if (strtoupper((string) $presenceSensor) !== 'PROXIMITY') {
            return null;
        }
        $value = strtoupper((string) $presenceValue);
        return in_array($value, ['OPEN', 'CLOSED'], true) ? $value : null;
    }

    /**
     * @param list<int> $cameraEventIds
     * @return array<int,list<array<string,mixed>>>
     */
    private function clipsForCameraEvents(array $cameraEventIds): array
    {
        if ($cameraEventIds === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $cameraEventIds));
        $stmt = $this->pdo->query(
            "SELECT t.event_id, cl.*, c.label AS camera_label
               FROM hotel_camera_event_targets t
               JOIN hotel_camera_clips cl ON cl.id = t.clip_id
               JOIN hotel_cameras c ON c.id = cl.camera_id
              WHERE t.event_id IN ({$in})
              ORDER BY t.event_id ASC, cl.id ASC"
        );
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $eventId = (int) $row['event_id'];
            $out[$eventId][] = self::formatClip($row);
        }
        return $out;
    }

    /**
     * Eventos F141 previos al modelo, sin ocupación asociada.
     *
     * @return list<array<string,mixed>>
     */
    private function legacyEvents(int $roomId, string $openedAt, ?string $closedAt): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, event_type, event_status, `trigger`, credential_type,
                    occurred_at, correlation_id
               FROM hotel_camera_events
              WHERE room_id = :room
                AND occupation_id IS NULL
                AND occurred_at >= :from
                AND (:to IS NULL OR occurred_at <= :to2)
              ORDER BY occurred_at DESC
              LIMIT 50"
        );
        $stmt->execute([
            ':room' => $roomId,
            ':from' => $openedAt,
            ':to' => $closedAt,
            ':to2' => $closedAt,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $cameraIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
        $clips = $this->clipsForCameraEvents($cameraIds);
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['clips'] = $clips[(int) $row['id']] ?? [];
            $row['legacy'] = true;
        }
        unset($row);
        return $rows;
    }

    /** @param array<string,mixed> $clip @return array<string,mixed> */
    private static function formatClip(array $clip): array
    {
        $id = (int) $clip['id'];
        $status = (string) $clip['status'];
        $playable = $status === 'SAVED';
        return [
            'id' => $id,
            'camera_id' => (int) $clip['camera_id'],
            'camera_label' => $clip['camera_label'] ?? null,
            'status' => $status,
            'duration_s' => $clip['duration_s'] !== null ? (int) $clip['duration_s'] : null,
            'size_bytes' => $clip['size_bytes'] !== null ? (int) $clip['size_bytes'] : null,
            'audio_present' => $clip['audio_present'] === null ? null : ((int) $clip['audio_present'] === 1),
            'error' => $clip['error'] ?? null,
            'video_url' => $playable ? '/api/v1/hotel-camera-clips/' . $id . '/video' : null,
            'poster_url' => $playable && !empty($clip['poster_path'])
                ? '/api/v1/hotel-camera-clips/' . $id . '/poster'
                : null,
        ];
    }

    // ------------------------------------------------------------ DB helpers

    private function lockRoom(int $roomId): void
    {
        $stmt = $this->pdo->prepare('SELECT id FROM rooms WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $roomId]);
        if ($stmt->fetchColumn() === false) {
            throw new \RuntimeException('room_not_found');
        }
    }

    /** @return array<string,mixed>|null */
    private function findActiveForUpdate(int $roomId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM room_occupations
              WHERE room_id = :room AND active_marker = 1
              LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':room' => $roomId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    private function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM room_occupations WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    private function eventBySourceKey(string $sourceKey): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, occupation_id, participant_id FROM room_occupation_events WHERE source_key = :k LIMIT 1'
        );
        $stmt->execute([':k' => $sourceKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function insertOccupation(
        int $roomId,
        string $status,
        string $origin,
        string $openedAt,
        ?string $entryDeadline,
        ?string $confirmedAt = null,
        ?string $cycleState = null,
        ?string $cycleStartedAt = null,
        ?string $cycleLastEvidenceAt = null
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO room_occupations
                (room_id, status, origin, opened_at, confirmed_at, entry_deadline_at,
                 entry_cycle_state, entry_cycle_started_at, entry_cycle_last_evidence_at,
                 active_marker)
             VALUES (:room, :status, :origin, :opened, :confirmed, :deadline,
                     :cycle, :cycle_started, :cycle_evidence, 1)'
        );
        $stmt->execute([
            ':room' => $roomId,
            ':status' => $status,
            ':origin' => $origin,
            ':opened' => $openedAt,
            ':confirmed' => $confirmedAt,
            ':deadline' => $entryDeadline,
            ':cycle' => $cycleState,
            ':cycle_started' => $cycleStartedAt,
            ':cycle_evidence' => $cycleLastEvidenceAt,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** F201: actualiza el ciclo de entrada de una ocupación provisional. */
    private function updateEntryCycle(
        int $id,
        string $state,
        ?string $startedAt,
        ?string $deadlineAt,
        ?string $lastEvidenceAt
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE room_occupations
                SET entry_cycle_state = :state,
                    entry_cycle_started_at = COALESCE(:started, entry_cycle_started_at),
                    entry_deadline_at = :deadline,
                    entry_cycle_last_evidence_at = COALESCE(:evidence, entry_cycle_last_evidence_at),
                    updated_at = UTC_TIMESTAMP(3)
              WHERE id = :id'
        );
        $stmt->execute([
            ':state' => $state,
            ':started' => $startedAt,
            ':deadline' => $deadlineAt,
            ':evidence' => $lastEvidenceAt,
            ':id' => $id,
        ]);
    }

    /** F201: el motor confirma la entrada; la ocupación deja de caducar. */
    private function confirmEntryCycle(int $id, string $at): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE room_occupations
                SET entry_cycle_state = :state,
                    entry_deadline_at = NULL,
                    entry_cycle_last_evidence_at = :at,
                    updated_at = UTC_TIMESTAMP(3)
              WHERE id = :id'
        );
        $stmt->execute([
            ':state' => EntryCyclePolicy::STATE_CONFIRMED,
            ':at' => $at,
            ':id' => $id,
        ]);
    }

    /** F201: guarda de cierre, nunca menor que la ventana de entrada de la sala. */
    private function closeGuardForRoom(int $roomId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(rt.presence_entry_window_seconds, 40) AS secs
               FROM rooms r LEFT JOIN room_types rt ON rt.id = r.room_type_id
              WHERE r.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $roomId]);
        $secs = $stmt->fetchColumn();
        $roomGuard = is_numeric($secs) ? max(5, (int) $secs) : 40;
        return max(RoomOccupationConfig::closeGuardSeconds(), $roomGuard);
    }

    private function updateStatus(int $id, string $status, string $at, string $reason, bool $close): void
    {
        if ($close) {
            $this->close($id, $status, $at, $reason);
            return;
        }
        $stmt = $this->pdo->prepare(
            'UPDATE room_occupations
                SET status = :s,
                    confirmed_at = CASE WHEN :is_occ = 1 AND confirmed_at IS NULL THEN :at2 ELSE confirmed_at END,
                    vacancy_started_at = CASE WHEN :clear_vac = 1 THEN NULL ELSE vacancy_started_at END,
                    updated_at = UTC_TIMESTAMP(3)
              WHERE id = :id'
        );
        $stmt->execute([
            ':s' => $status,
            ':is_occ' => $status === OccupationStatus::OCCUPIED ? 1 : 0,
            ':at2' => $at,
            ':clear_vac' => $status === OccupationStatus::OCCUPIED ? 1 : 0,
            ':id' => $id,
        ]);
    }

    private function close(int $id, string $status, string $at, string $reason): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE room_occupations
                SET status = :s, closed_at = :at, close_reason = :reason,
                    active_marker = NULL, updated_at = UTC_TIMESTAMP(3)
              WHERE id = :id AND active_marker = 1'
        );
        $stmt->execute([':s' => $status, ':at' => $at, ':reason' => $reason, ':id' => $id]);
    }

    /** @param array<string,mixed> $participant */
    private function upsertParticipant(int $occupationId, array $participant, string $at): int
    {
        $find = $this->pdo->prepare(
            'SELECT id FROM room_occupation_participants
              WHERE occupation_id = :occ AND participant_key = :k LIMIT 1'
        );
        $find->execute([':occ' => $occupationId, ':k' => $participant['participant_key']]);
        $existing = $find->fetchColumn();
        if ($existing !== false) {
            $upd = $this->pdo->prepare(
                'UPDATE room_occupation_participants
                    SET last_seen_at = :at,
                        display_label_snapshot = COALESCE(:label, display_label_snapshot),
                        worker_session_id = COALESCE(:ws, worker_session_id),
                        access_key_id = COALESCE(:key, access_key_id)
                  WHERE id = :id'
            );
            $upd->execute([
                ':at' => $at,
                ':label' => $participant['display_label'],
                ':ws' => $participant['worker_session_id'],
                ':key' => $participant['access_key_id'],
                ':id' => (int) $existing,
            ]);
            return (int) $existing;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO room_occupation_participants
                (occupation_id, participant_key, participant_type, stay_id, worker_id,
                 worker_session_id, access_key_id, role_id, display_label_snapshot,
                 first_seen_at, last_seen_at)
             VALUES (:occ, :key, :type, :stay, :worker, :ws, :ak, :role, :label, :at, :at2)'
        );
        $stmt->execute([
            ':occ' => $occupationId,
            ':key' => $participant['participant_key'],
            ':type' => $participant['participant_type'],
            ':stay' => $participant['stay_id'],
            ':worker' => $participant['worker_id'],
            ':ws' => $participant['worker_session_id'],
            ':ak' => $participant['access_key_id'],
            ':role' => $participant['role_id'],
            ':label' => $participant['display_label'],
            ':at' => $at,
            ':at2' => $at,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    private function insertEvent(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO room_occupation_events
                (occupation_id, participant_id, event_type, direction, source, confidence,
                 source_key, access_event_id, key_access_event_id, presence_event_id,
                 hotel_camera_event_id, correlation_id, occurred_at, meta_json)
             VALUES (:occ, :part, :type, :dir, :src, :conf, :skey, :ae, :kae, :pe,
                     :ce, :corr, :at, :meta)'
        );
        $stmt->execute([
            ':occ' => $data['occupation_id'],
            ':part' => $data['participant_id'] ?? null,
            ':type' => $data['event_type'],
            ':dir' => $data['direction'] ?? OccupationEventType::DIRECTION_UNKNOWN,
            ':src' => $data['source'] ?? OccupationEventType::SOURCE_ENGINE,
            ':conf' => $data['confidence'] ?? OccupationEventType::CONFIDENCE_UNKNOWN,
            ':skey' => $data['source_key'],
            ':ae' => $data['access_event_id'] ?? null,
            ':kae' => $data['key_access_event_id'] ?? null,
            ':pe' => $data['presence_event_id'] ?? null,
            ':ce' => $data['hotel_camera_event_id'] ?? null,
            ':corr' => $data['correlation_id'] ?? null,
            ':at' => $data['occurred_at'] ?? self::nowSql(),
            ':meta' => isset($data['meta_json']) ? json_encode($data['meta_json'], JSON_UNESCAPED_SLASHES) : null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function entryDeadline(int $roomId, string $fromSql): string
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(rt.presence_entry_window_seconds, 40) AS secs
               FROM rooms r LEFT JOIN room_types rt ON rt.id = r.room_type_id
              WHERE r.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $roomId]);
        $secs = $stmt->fetchColumn();
        $seconds = is_numeric($secs) ? max(5, (int) $secs) : 40;
        try {
            $dt = new \DateTimeImmutable($fromSql, new \DateTimeZone('UTC'));
        } catch (\Throwable $e) {
            $dt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        }
        return $dt->modify('+' . $seconds . ' seconds')->format('Y-m-d H:i:s.v');
    }

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    private function transaction(callable $fn): mixed
    {
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $fn();
            if ($own) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** F143: interruptor operativo para detener escrituras sin tocar datos. */
    public static function enabled(): bool
    {
        return \App\Support\Config::getBool('ROOM_OCCUPATIONS_ENABLED', true);
    }

    private static function nowSql(): string
    {
        return Clock::nowUtc()->format('Y-m-d H:i:s.v');
    }

    private static function nowMs(): int
    {
        return (int) Clock::nowUtc()->format('Uv');
    }

    private static function secondsBetween(string $from, string $to): int
    {
        try {
            $a = new \DateTimeImmutable($from, new \DateTimeZone('UTC'));
            $b = new \DateTimeImmutable($to, new \DateTimeZone('UTC'));
        } catch (\Throwable $e) {
            return 0;
        }
        return max(0, $b->getTimestamp() - $a->getTimestamp());
    }

    /** @return array{occupation_id:null,event_id:null,participant_id:null,created:false} */
    private function emptyResult(): array
    {
        return ['occupation_id' => null, 'event_id' => null, 'participant_id' => null, 'created' => false];
    }

    // --------------------------------------------------------- safe wrappers

    /**
     * Envoltorio best-effort para los servicios de credenciales: un fallo del
     * registro analítico nunca debe impedir abrir la puerta.
     *
     * @param array<string,mixed> $context
     * @return array{occupation_id:?int,event_id:?int}
     */
    public static function credentialSafe(int $roomId, string $credentialType, string $correlationId, array $context = []): array
    {
        try {
            $r = (new self())->recordCredentialAccepted($roomId, $credentialType, $correlationId, $context);
            return ['occupation_id' => $r['occupation_id'], 'event_id' => $r['event_id']];
        } catch (Throwable $e) {
            error_log('[room-occupations] credential failed: ' . $e->getMessage());
            return ['occupation_id' => null, 'event_id' => null];
        }
    }

    public static function doorMovementSafe(int $roomId, string $occurredAt, string $sourceKey, ?int $presenceEventId = null): array
    {
        try {
            return (new self())->recordDoorState($roomId, $occurredAt, 'OPEN', $sourceKey, $presenceEventId);
        } catch (Throwable $e) {
            error_log('[room-occupations] door movement failed: ' . $e->getMessage());
            return ['occupation_id' => null, 'event_id' => null];
        }
    }

    public static function doorStateSafe(
        int $roomId,
        string $occurredAt,
        string $state,
        string $sourceKey,
        ?int $presenceEventId = null
    ): array {
        try {
            return (new self())->recordDoorState($roomId, $occurredAt, $state, $sourceKey, $presenceEventId);
        } catch (Throwable $e) {
            error_log('[room-occupations] door state failed: ' . $e->getMessage());
            return ['occupation_id' => null, 'event_id' => null];
        }
    }

    public static function occupancyConfirmedSafe(int $roomId, string $occurredAt, string $sourceKey): array
    {
        try {
            return (new self())->recordOccupancyConfirmed($roomId, $occurredAt, $sourceKey);
        } catch (Throwable $e) {
            error_log('[room-occupations] occupancy confirmed failed: ' . $e->getMessage());
            return ['occupation_id' => null, 'event_id' => null];
        }
    }

    public static function manualCloseSafe(int $roomId, string $reason = 'reset'): void
    {
        try {
            (new self())->closeManually($roomId, $reason);
        } catch (Throwable $e) {
            error_log('[room-occupations] manual close failed: ' . $e->getMessage());
        }
    }
}

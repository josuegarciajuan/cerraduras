<?php
declare(strict_types=1);

namespace App\Domain\Presence;

use App\Domain\Radar\RadarAuthority;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * AccessContextService — F139.1.
 *
 * Una credencial aceptada (QR de huésped, llave, ficha o QR maestro) abre un
 * contexto de acceso con su propia validez. No afirma que se haya entrado.
 *
 * En una sala F139.1 vacía, la transición a `ACCESS_PENDING` es INMEDIATA y
 * atómica: si se esperase a un evento de radar o de puerta, el estado podría no
 * llegar nunca. La expiración la resuelve `exit-scan` (`access_pending_until`).
 *
 * Nunca degrada una ocupación existente: si la sala está ocupada o verificando
 * salida, solo registra el contexto.
 */
final class AccessContextService implements AccessContextRecorderInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Registro best-effort desde los servicios de credenciales: un fallo del
     * contexto nunca debe bloquear una validación ni una apertura.
     */
    public static function record(int $roomId, string $source = 'credential'): void
    {
        try {
            $service = new self(\App\Infrastructure\Db\PdoFactory::make());
            $service->grant($roomId, new DateTimeImmutable('now', new DateTimeZone('UTC')), $source, '');
        } catch (Throwable $e) {
            error_log('[access-context] ' . $e->getMessage());
        }
    }

    public function grant(
        int $roomId,
        DateTimeImmutable $at,
        string $source,
        string $correlationId
    ): bool {
        if ($roomId <= 0) {
            return false;
        }
        $seconds = max(60, min(3600, StandardOccupancyConfig::accessPendingSeconds()));
        $utc = $at->setTimezone(new DateTimeZone('UTC'));
        $now = $utc->format('Y-m-d H:i:s.v');
        $until = $utc->modify('+' . $seconds . ' seconds')->format('Y-m-d H:i:s.v');
        $enforce = RadarAuthority::enforces($roomId);

        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT room_id, occupancy_state, light_desired, occupancy_json
                   FROM iot_sessions
                  WHERE room_id = :rid
                  FOR UPDATE'
            );
            $stmt->execute([':rid' => $roomId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                if ($ownTransaction) {
                    $this->pdo->commit();
                }
                return false;
            }

            $state = (string) ($row['occupancy_state'] ?? '');
            $transition = $enforce
                && in_array($state, [
                    StandardOccupancyPolicy::STATE_VACANT_CONFIRMED,
                    StandardOccupancyPolicy::STATE_ACCESS_PENDING,
                    '',
                ], true);

            if ($transition) {
                $data = is_string($row['occupancy_json'] ?? null)
                    ? (json_decode((string) $row['occupancy_json'], true) ?: [])
                    : [];
                $data['reason'] = StandardOccupancyPolicy::REASON_ACCESS_PENDING;
                $data['access_source'] = $source;
                $data['access_correlation_id'] = $correlationId !== '' ? $correlationId : null;
                $data['access_granted_at'] = $now;

                $this->pdo->prepare(
                    'UPDATE iot_sessions
                        SET access_pending_until = :until,
                            last_access_at = :now,
                            occupancy_state = :state,
                            light_desired = :light,
                            light_off_at = NULL,
                            occupancy_json = :json,
                            updated_at = UTC_TIMESTAMP(3)
                      WHERE room_id = :rid'
                )->execute([
                    ':until' => $until,
                    ':now' => $now,
                    ':state' => StandardOccupancyPolicy::STATE_ACCESS_PENDING,
                    ':light' => 'ON',
                    ':json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':rid' => $roomId,
                ]);
            } else {
                $this->pdo->prepare(
                    'UPDATE iot_sessions
                        SET access_pending_until = :until,
                            last_access_at = :now,
                            updated_at = UTC_TIMESTAMP(3)
                      WHERE room_id = :rid'
                )->execute([':until' => $until, ':now' => $now, ':rid' => $roomId]);
            }

            if ($ownTransaction) {
                $this->pdo->commit();
            }
            return true;
        } catch (Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}

<?php
declare(strict_types=1);

namespace App\Domain\Presence;

use PDO;

/**
 * AccessContextService — F139.
 *
 * Una credencial aceptada (QR de huésped, llave, ficha o QR maestro) abre un
 * contexto de acceso con su propia validez. No afirma que se haya entrado: la
 * cerradura puede quedar abierta hasta que alguien abra la puerta, y eso puede
 * tardar minutos.
 *
 * Efectos:
 *   - `iot_sessions.access_pending_until` = ahora + P;
 *   - `iot_sessions.last_access_at` = ahora (prudencia de salida y confianza
 *     del sensor de puerta).
 *
 * No toca presencia, luz, estancia ni visitas.
 */
final class AccessContextService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Registro best-effort desde los servicios de credenciales: un fallo del
     * contexto nunca debe bloquear una validación ni una apertura.
     */
    public static function record(int $roomId): void
    {
        try {
            $service = new self(\App\Infrastructure\Db\PdoFactory::make());
            $service->opened($roomId);
        } catch (\Throwable $e) {
            error_log('[access-context] ' . $e->getMessage());
        }
    }

    public function opened(int $roomId, int $seconds = 0): bool
    {
        if ($roomId <= 0) {
            return false;
        }
        $seconds = $seconds > 0 ? $seconds : StandardOccupancyConfig::accessPendingSeconds();
        $seconds = max(60, min(3600, $seconds));
        $until = gmdate('Y-m-d H:i:s', time() + $seconds) . '.000';
        $now = gmdate('Y-m-d H:i:s') . '.000';

        $stmt = $this->pdo->prepare(
            'UPDATE iot_sessions
                SET access_pending_until = :until,
                    last_access_at = :now,
                    updated_at = UTC_TIMESTAMP(3)
              WHERE room_id = :rid'
        );
        $stmt->execute([':until' => $until, ':now' => $now, ':rid' => $roomId]);
        return $stmt->rowCount() > 0;
    }
}

<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

use PDO;

/**
 * MapStateService — F149 / RF-576, RF-585.
 *
 * Estado agregado del plano con ETag y un hash por sala. La ETag se calcula
 * sobre los hashes de las salas (sin edades), la revisión del layout y la
 * versión de la plantilla, de modo que el cliente puede revalidar con
 * `If-None-Match` y recibir `304` mientras no cambie nada.
 */
final class MapStateService
{
    private PDO $pdo;
    private MapRoomViewBuilder $builder;

    public function __construct(PDO $pdo, ?MapRoomViewBuilder $builder = null)
    {
        $this->pdo = $pdo;
        $this->builder = $builder ?? new MapRoomViewBuilder($pdo);
    }

    /**
     * @return array{state:array<string,mixed>, etag:string}
     */
    public function state(string $layoutCode, ?int $floor = null): array
    {
        $state = $this->builder->build($layoutCode, $floor);
        return ['state' => $state, 'etag' => self::etag($state)];
    }

    /**
     * Fingerprint ligero para decidir si hay que recalcular (SSE).
     *
     * Una sola consulta agregada sobre las tablas que alimentan la vista.
     */
    public function fingerprint(string $layoutCode, ?int $floor = null): string
    {
        $stmt = $this->pdo->prepare('SELECT id, revision FROM map_layouts WHERE code = :c');
        $stmt->execute([':c' => $layoutCode]);
        $layout = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($layout === false) {
            return 'no-layout';
        }

        $sql = "SELECT COUNT(*) AS rooms,
                       COALESCE(SUM(CRC32(CONCAT_WS('|', COALESCE(i.door_state,''), COALESCE(i.presence_state,''),
                                                  COALESCE(i.occupancy_state,''), COALESCE(i.updated_at,'')))), 0) AS iot,
                       COALESCE(MAX(i.updated_at), '') AS last_iot
                  FROM map_slot_assignments a
                  LEFT JOIN iot_sessions i ON i.room_id = a.room_id
                 WHERE a.layout_id = :l AND a.kind = 'ROOM'";
        $params = [':l' => (int) $layout['id']];
        if ($floor !== null) {
            $sql .= ' AND a.floor = :f';
            $params[':f'] = $floor;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $agg = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(MAX(ae.occurred_at), '') AS last_access, COUNT(*) AS c
               FROM access_events ae
               JOIN map_slot_assignments a ON a.room_id = ae.room_id AND a.kind='ROOM' AND a.layout_id = :l"
        );
        $stmt->execute([':l' => (int) $layout['id']]);
        $access = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(MAX(o.updated_at), '') AS last_occ
               FROM room_occupations o
               JOIN map_slot_assignments a ON a.room_id = o.room_id AND a.kind='ROOM' AND a.layout_id = :l"
        );
        $stmt->execute([':l' => (int) $layout['id']]);
        $occ = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS open_anomalies, COALESCE(MAX(an.detected_at), '') AS last_anomaly
               FROM anomalies an
               JOIN map_slot_assignments a ON a.room_id = an.room_id AND a.kind='ROOM' AND a.layout_id = :l
              WHERE an.status = 'OPEN'"
        );
        $stmt->execute([':l' => (int) $layout['id']]);
        $anomalies = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(MAX(d.updated_at), '') AS last_device
               FROM devices d
               JOIN rooms r ON r.pack_id = d.pack_id
               JOIN map_slot_assignments a ON a.room_id = r.id AND a.kind='ROOM' AND a.layout_id = :l"
        );
        $stmt->execute([':l' => (int) $layout['id']]);
        $devices = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        // F178: estancias, QR, fichas y eventos de puerta/presencia también
        // cambian la vista (fin de estancia, QR pendiente, acceso denegado,
        // fase de la llave). Sin esto el plano podía quedarse con datos viejos
        // hasta que cambiara otra tabla.
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(MAX(s.id), 0) AS max_stay,
                    COALESCE(MAX(s.entry_confirmed_at), '') AS last_entry,
                    COALESCE(MAX(s.exit_detected_at), '') AS last_exit,
                    COALESCE(MAX(s.closed_at), '') AS last_closed
               FROM stays s
               JOIN map_slot_assignments a ON a.room_id = s.room_id AND a.kind='ROOM' AND a.layout_id = :l"
        );
        $stmt->execute([':l' => (int) $layout['id']]);
        $stays = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(MAX(q.id), 0) AS max_qr,
                    COALESCE(MAX(q.first_used_at), '') AS last_qr_use,
                    COALESCE(MAX(q.revoked_at), '') AS last_qr_revoke
               FROM qr_credentials q
               JOIN map_slot_assignments a ON a.room_id = q.room_id AND a.kind='ROOM' AND a.layout_id = :l"
        );
        $stmt->execute([':l' => (int) $layout['id']]);
        $qr = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(MAX(k.id), 0) AS max_key
               FROM key_access_events k
               JOIN map_slot_assignments a ON a.room_id = k.room_id AND a.kind='ROOM' AND a.layout_id = :l"
        );
        $stmt->execute([':l' => (int) $layout['id']]);
        $keys = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(MAX(p.id), 0) AS max_presence
               FROM presence_events p
               JOIN map_slot_assignments a ON a.room_id = p.room_id AND a.kind='ROOM' AND a.layout_id = :l"
        );
        $stmt->execute([':l' => (int) $layout['id']]);
        $presence = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return sha1(json_encode([
            'revision' => (int) $layout['revision'],
            'floor' => $floor,
            'iot' => $agg,
            'access' => $access,
            'occupation' => $occ,
            'anomalies' => $anomalies,
            'devices' => $devices,
            'stays' => $stays,
            'qr' => $qr,
            'keys' => $keys,
            'presence' => $presence,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
    }

    /** @param array<string,mixed> $state */
    public static function etag(array $state): string
    {
        $hashes = array_map(static fn(array $r): string => (string) ($r['hash'] ?? ''), $state['rooms'] ?? []);
        return 'W/"' . substr(sha1(implode('|', [
            (string) ($state['layout'] ?? ''),
            (string) ($state['revision'] ?? ''),
            (string) ($state['template_version'] ?? ''),
            implode(',', $hashes),
        ])), 0, 24) . '"';
    }
}

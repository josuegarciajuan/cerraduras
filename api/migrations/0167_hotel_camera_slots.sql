-- 0167_hotel_camera_slots.sql — F152: cámaras vinculadas a huecos del plano
--
-- Trazabilidad: F152 / RF-622 (hueco como unidad), RF-624 (migración),
-- RF-625 (contrato), RF-626 (sincronización desde plantilla).
--
-- La unidad de asignación deja de ser la habitación y pasa a ser el **hueco**
-- del layout (`layout_id`, `floor`, `slot_key`). La relación es N:M: una cámara
-- puede cubrir varios huecos y un hueco puede tener varias cámaras.
--
-- `hotel_camera_rooms` NO se borra: deja de leerse y se conserva para rollback.
-- Todo es aditivo e idempotente. Sin Tuya y sin pollers.

CREATE TABLE IF NOT EXISTS `hotel_camera_slots` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `layout_id`  BIGINT UNSIGNED NOT NULL,
    `floor`      SMALLINT        NOT NULL,
    `slot_key`   VARCHAR(16)     NOT NULL,
    `camera_id`  BIGINT UNSIGNED NOT NULL,
    `coverage`   ENUM('direct','pillar','corridor','manual') NOT NULL DEFAULT 'manual',
    `created_at` DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_camera_slot` (`layout_id`, `floor`, `slot_key`, `camera_id`),
    KEY `idx_camera_slot_camera` (`camera_id`),
    KEY `idx_camera_slot_slot` (`layout_id`, `floor`, `slot_key`),
    CONSTRAINT `fk_camera_slot_layout`
        FOREIGN KEY (`layout_id`) REFERENCES `map_layouts` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_camera_slot_camera`
        FOREIGN KEY (`camera_id`) REFERENCES `hotel_cameras` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

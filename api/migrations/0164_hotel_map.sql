-- 0164_hotel_map.sql — F149: planta de la habitación y modelo del plano del hotel
--
-- Trazabilidad: F149 (RF-571 plantas, RF-573 plantilla, RF-574 posiciones,
-- RF-575 vínculos de cámara, RF-581 editor, RF-587 auditoría).
--
-- Añade:
--   rooms.floor                 planta de la habitación (0 = sin planta real)
--   map_layouts                 plantilla del plano y su revisión
--   map_slot_assignments        posición del plano → sala o cámara
--   map_assignment_history      auditoría de las ediciones del plano
--   hotel_camera_rooms.coverage calidad de visión del vínculo cámara→sala
--
-- Todo es aditivo e idempotente. No borra filas, no cambia códigos y no toca
-- dispositivos, packs, ocupación, luz ni QR. Sin Tuya y sin pollers.

-- ─────────────────────────────────────────────────────────────────────
-- rooms.floor
-- ─────────────────────────────────────────────────────────────────────
ALTER TABLE `rooms`
    ADD COLUMN IF NOT EXISTS `floor` SMALLINT NOT NULL DEFAULT 0 AFTER `code`;

-- Las salas existentes se quedan en la planta 0 (sin planta real).
UPDATE `rooms` SET `floor` = 0 WHERE `floor` IS NULL;

CREATE INDEX IF NOT EXISTS `idx_rooms_floor` ON `rooms` (`floor`);

-- ─────────────────────────────────────────────────────────────────────
-- map_layouts
-- ─────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `map_layouts` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`             VARCHAR(32)     NOT NULL,
    `name`             VARCHAR(128)    NOT NULL,
    `template_file`    VARCHAR(255)    NOT NULL,
    `template_version` INT UNSIGNED    NOT NULL DEFAULT 1,
    `template_sha256`  CHAR(64)        NOT NULL,
    `revision`         INT UNSIGNED    NOT NULL DEFAULT 0,
    `created_at`       DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at`       DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_map_layouts_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────────────────
-- map_slot_assignments
-- ─────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `map_slot_assignments` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `layout_id`       BIGINT UNSIGNED NOT NULL,
    `floor`           SMALLINT        NOT NULL,
    `slot_key`        VARCHAR(16)     NOT NULL,
    `kind`            ENUM('ROOM','CAMERA') NOT NULL,
    `room_id`         BIGINT UNSIGNED NULL,
    `hotel_camera_id` BIGINT UNSIGNED NULL,
    `template_version` INT UNSIGNED   NOT NULL DEFAULT 1,
    `created_at`      DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at`      DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_map_slot` (`layout_id`, `floor`, `slot_key`),
    UNIQUE KEY `uniq_map_room` (`layout_id`, `room_id`),
    UNIQUE KEY `uniq_map_camera` (`layout_id`, `hotel_camera_id`),
    KEY `idx_map_slot_kind` (`layout_id`, `kind`),
    CONSTRAINT `fk_map_slot_layout`
        FOREIGN KEY (`layout_id`) REFERENCES `map_layouts` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_map_slot_room`
        FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_map_slot_camera`
        FOREIGN KEY (`hotel_camera_id`) REFERENCES `hotel_cameras` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
    -- La coherencia kind↔id (ROOM exige room_id y CAMERA exige hotel_camera_id)
    -- se valida en MapAssignmentService: MariaDB no permite un CHECK sobre
    -- columnas con clave foránea (error 1901). Los UNIQUE de arriba impiden
    -- que una sala o cámara esté en dos posiciones.
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────────────────
-- map_assignment_history
-- ─────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `map_assignment_history` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `layout_id`    BIGINT UNSIGNED NOT NULL,
    `revision`     INT UNSIGNED    NOT NULL,
    `actor`        VARCHAR(64)     NULL,
    `origin`       VARCHAR(24)     NOT NULL DEFAULT 'map',
    `changes_json` MEDIUMTEXT      NOT NULL,
    `created_at`   DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    KEY `idx_map_history_layout` (`layout_id`, `revision`),
    CONSTRAINT `fk_map_history_layout`
        FOREIGN KEY (`layout_id`) REFERENCES `map_layouts` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────────────────
-- hotel_camera_rooms.coverage (F141 + F149)
-- ─────────────────────────────────────────────────────────────────────
ALTER TABLE `hotel_camera_rooms`
    ADD COLUMN IF NOT EXISTS `coverage` ENUM('direct','pillar','corridor','manual')
        NOT NULL DEFAULT 'manual' AFTER `room_id`;

UPDATE `hotel_camera_rooms` SET `coverage` = 'manual' WHERE `coverage` IS NULL;

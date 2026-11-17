-- 0158_hotel_cameras.sql — F141: Cámaras del hotel
--
-- Trazabilidad: requirements/design/contracts F141.
--
-- Módulo independiente del almacén y del timbrado:
--   hotel_cameras               inventario global (URL cifrada, nunca en claro)
--   hotel_camera_rooms          asignación N:M cámara → habitación STANDARD
--   hotel_camera_events         entradas por credencial y salidas por EXIT_VERIFY
--   hotel_camera_clips          un fichero físico por cámara y ventana
--   hotel_camera_event_targets  fotografía de cámaras asignadas por evento
--
-- Sin retención automática: los clips solo se borran a mano.

CREATE TABLE IF NOT EXISTS `hotel_cameras` (
    `id`                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`                  VARCHAR(64)     NOT NULL,
    `label`                 VARCHAR(128)    NOT NULL,
    `source_kind`           ENUM('RTSP','HTTP_MJPEG') NOT NULL DEFAULT 'RTSP',
    `connection_ciphertext` MEDIUMBLOB      NOT NULL,
    `connection_nonce`      VARBINARY(64)   NOT NULL,
    `connection_fingerprint` CHAR(64)       NOT NULL,
    `endpoint_masked`       VARCHAR(512)    NOT NULL,
    `enabled`               TINYINT(1)      NOT NULL DEFAULT 1,
    `last_probe_state`      ENUM('ONLINE','OFFLINE','UNKNOWN') NOT NULL DEFAULT 'UNKNOWN',
    `last_probe_at`         DATETIME(3)     NULL,
    `last_probe_error`      VARCHAR(64)     NULL,
    `audio_expected`        TINYINT(1)      NOT NULL DEFAULT 1,
    `archived_at`           DATETIME(3)     NULL,
    `created_at`            DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at`            DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_hotel_cameras_code` (`code`),
    KEY `idx_hotel_cameras_enabled` (`enabled`, `archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hotel_camera_rooms` (
    `camera_id`  BIGINT UNSIGNED NOT NULL,
    `room_id`    BIGINT UNSIGNED NOT NULL,
    `created_at` DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`camera_id`, `room_id`),
    KEY `idx_hcr_room` (`room_id`),
    CONSTRAINT `fk_hcr_camera`
        FOREIGN KEY (`camera_id`) REFERENCES `hotel_cameras`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_hcr_room`
        FOREIGN KEY (`room_id`) REFERENCES `rooms`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hotel_camera_events` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `room_id`         BIGINT UNSIGNED NOT NULL,
    `event_type`      ENUM('ENTRY','EXIT') NOT NULL,
    `event_status`    ENUM('CONFIRMED','ATTEMPT','EXIT_CONFIRMED') NOT NULL,
    `trigger`         ENUM('CREDENTIAL','OCCUPANCY') NOT NULL,
    `credential_type` ENUM('RESERVATION_QR','KEY_QR','NFC','MASTER_QR') NULL,
    `correlation_id`  VARCHAR(128)    NULL,
    `cycle_key`       VARCHAR(128)    NULL,
    `source_key`      VARCHAR(191)    NOT NULL,
    `occurred_at`     DATETIME(3)     NOT NULL,
    `resolved_at`     DATETIME(3)     NULL,
    `created_at`      DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_hce_source_key` (`source_key`),
    KEY `idx_hce_room_time` (`room_id`, `occurred_at`),
    KEY `idx_hce_cycle` (`cycle_key`),
    CONSTRAINT `fk_hce_room`
        FOREIGN KEY (`room_id`) REFERENCES `rooms`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hotel_camera_clips` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `camera_id`     BIGINT UNSIGNED NOT NULL,
    `status`        ENUM('PENDING','RECORDING','FINALIZING','SAVED','FAILED','DELETED')
                    NOT NULL DEFAULT 'PENDING',
    `requested_at`  DATETIME(3)     NOT NULL,
    `started_at`    DATETIME(3)     NULL,
    `stop_after`    DATETIME(3)     NOT NULL,
    `stopped_at`    DATETIME(3)     NULL,
    `duration_s`    INT UNSIGNED    NULL,
    `file_path`     VARCHAR(255)    NULL,
    `poster_path`   VARCHAR(255)    NULL,
    `size_bytes`    BIGINT UNSIGNED NULL,
    `audio_present` TINYINT(1)      NULL,
    `pid`           INT UNSIGNED    NULL,
    `error`         VARCHAR(128)    NULL,
    `created_at`    DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at`    DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    KEY `idx_hcc_camera_status` (`camera_id`, `status`),
    KEY `idx_hcc_stop_after` (`status`, `stop_after`),
    KEY `idx_hcc_requested` (`requested_at`),
    CONSTRAINT `fk_hcc_camera`
        FOREIGN KEY (`camera_id`) REFERENCES `hotel_cameras`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hotel_camera_event_targets` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_id`   BIGINT UNSIGNED NOT NULL,
    `camera_id`  BIGINT UNSIGNED NOT NULL,
    `clip_id`    BIGINT UNSIGNED NULL,
    `status`     ENUM('PENDING','LINKED','FAILED') NOT NULL DEFAULT 'PENDING',
    `attempts`   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `error`      VARCHAR(128)    NULL,
    `created_at` DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_hcet_event_camera` (`event_id`, `camera_id`),
    KEY `idx_hcet_status` (`status`),
    KEY `idx_hcet_clip` (`clip_id`),
    CONSTRAINT `fk_hcet_event`
        FOREIGN KEY (`event_id`) REFERENCES `hotel_camera_events`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_hcet_camera`
        FOREIGN KEY (`camera_id`) REFERENCES `hotel_cameras`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_hcet_clip`
        FOREIGN KEY (`clip_id`) REFERENCES `hotel_camera_clips`(`id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

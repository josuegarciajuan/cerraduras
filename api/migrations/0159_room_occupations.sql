-- F143 — ocupaciones físicas por habitación.
--
-- Una ocupación es un episodio continuo de uso de una sala: empieza con una
-- credencial aceptada o con evidencia de sensores, admite varios participantes
-- y entradas intermedias, y solo termina cuando el motor confirma la sala
-- completamente vacía (o una intervención manual explícita).
--
-- Es aditivo: no modifica stays, worker_sessions, iot_sessions ni los eventos
-- históricos de F141. Los eventos de cámara anteriores quedan con
-- occupation_id NULL y se muestran como "sin agrupar".

CREATE TABLE IF NOT EXISTS `room_occupations` (
    `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `room_id`           BIGINT UNSIGNED NOT NULL,
    `status`            VARCHAR(32)     NOT NULL,
    `origin`            VARCHAR(16)     NOT NULL,
    `opened_at`         DATETIME(3)     NOT NULL,
    `confirmed_at`      DATETIME(3)     NULL,
    `vacancy_started_at` DATETIME(3)    NULL,
    `closed_at`         DATETIME(3)     NULL,
    `entry_deadline_at` DATETIME(3)     NULL,
    `close_reason`      VARCHAR(64)     NULL,
    `active_marker`     TINYINT UNSIGNED NULL,
    `created_at`        DATETIME(3)     NOT NULL DEFAULT (UTC_TIMESTAMP(3)),
    `updated_at`        DATETIME(3)     NOT NULL DEFAULT (UTC_TIMESTAMP(3)) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_ro_active_room` (`room_id`, `active_marker`),
    KEY `idx_ro_room_opened` (`room_id`, `opened_at`),
    KEY `idx_ro_status` (`status`),
    CONSTRAINT `fk_ro_room`
        FOREIGN KEY (`room_id`) REFERENCES `rooms`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `room_occupation_participants` (
    `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `occupation_id`          BIGINT UNSIGNED NOT NULL,
    `participant_key`        VARCHAR(191)    NOT NULL,
    `participant_type`       VARCHAR(24)     NOT NULL,
    `stay_id`                BIGINT UNSIGNED NULL,
    `worker_id`              INT             NULL,
    `worker_session_id`      BIGINT UNSIGNED NULL,
    `access_key_id`          INT             NULL,
    `role_id`                INT             NULL,
    `display_label_snapshot` VARCHAR(191)    NULL,
    `first_seen_at`          DATETIME(3)     NOT NULL,
    `last_seen_at`           DATETIME(3)     NOT NULL,
    `created_at`             DATETIME(3)     NOT NULL DEFAULT (UTC_TIMESTAMP(3)),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_rop_key` (`occupation_id`, `participant_key`),
    KEY `idx_rop_occupation` (`occupation_id`),
    CONSTRAINT `fk_rop_occupation`
        FOREIGN KEY (`occupation_id`) REFERENCES `room_occupations`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `room_occupation_events` (
    `id`                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `occupation_id`         BIGINT UNSIGNED NOT NULL,
    `participant_id`        BIGINT UNSIGNED NULL,
    `event_type`            VARCHAR(40)     NOT NULL,
    `direction`             VARCHAR(12)     NOT NULL DEFAULT 'UNKNOWN',
    `source`                VARCHAR(24)     NOT NULL,
    `confidence`            VARCHAR(12)     NOT NULL DEFAULT 'UNKNOWN',
    `source_key`            VARCHAR(191)    NOT NULL,
    `access_event_id`       BIGINT UNSIGNED NULL,
    `key_access_event_id`   BIGINT UNSIGNED NULL,
    `presence_event_id`     BIGINT UNSIGNED NULL,
    `hotel_camera_event_id` BIGINT UNSIGNED NULL,
    `correlation_id`        VARCHAR(128)    NULL,
    `occurred_at`           DATETIME(3)     NOT NULL,
    `meta_json`             JSON            NULL,
    `created_at`            DATETIME(3)     NOT NULL DEFAULT (UTC_TIMESTAMP(3)),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_roe_source_key` (`source_key`),
    KEY `idx_roe_occupation_time` (`occupation_id`, `occurred_at`),
    KEY `idx_roe_type` (`event_type`),
    CONSTRAINT `fk_roe_occupation`
        FOREIGN KEY (`occupation_id`) REFERENCES `room_occupations`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- F141: correlación exacta evento ↔ ocupación. Aditivo y nullable para no
-- reinterpretar el histórico.
ALTER TABLE `hotel_camera_events`
    ADD COLUMN IF NOT EXISTS `occupation_id` BIGINT UNSIGNED NULL AFTER `cycle_key`,
    ADD COLUMN IF NOT EXISTS `occupation_event_id` BIGINT UNSIGNED NULL AFTER `occupation_id`;

ALTER TABLE `hotel_camera_events`
    MODIFY COLUMN `event_type` ENUM('ENTRY','EXIT','MOVEMENT') NOT NULL;

CREATE INDEX IF NOT EXISTS `idx_hce_occupation` ON `hotel_camera_events` (`occupation_id`);
CREATE INDEX IF NOT EXISTS `idx_hce_occupation_event` ON `hotel_camera_events` (`occupation_event_id`);

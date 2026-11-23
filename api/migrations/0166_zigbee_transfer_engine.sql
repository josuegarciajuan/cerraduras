-- 0166_zigbee_transfer_engine.sql — F150: cambio de antena guiado, autónomo y verificable
--
-- Trazabilidad: F150 (RF-588…RF-605).
--
-- Añade sobre F147:
--   zigbee_pack_transfers.phase            fase global del motor
--   zigbee_pack_transfers.pairing_confirmed_at  confirmación del operador
--   zigbee_pack_transfers.window_*         apertura/cierre verificados por bridge/info
--   zigbee_pack_transfers.close_requested  cierre pedido por el operador
--   zigbee_pack_transfers.result_json      resumen final para el panel
--   zigbee_pack_transfer_devices.phase     fase por dispositivo
--   zigbee_pack_transfer_devices.*_at      instantes de cada transición
--   zigbee_pack_transfer_devices.verify_state      verificación real en la antena nueva
--   zigbee_pack_transfer_devices.source_cleanup_*  retirada del Z2M de origen
--   zigbee_pack_transfer_events            auditoría en vivo y registro final
--
-- Aditivo. No toca Tuya, no crea pollers y no cambia contratos existentes:
-- las columnas nuevas tienen valor por defecto y los campos del payload son
-- adicionales.

ALTER TABLE `zigbee_pack_transfers`
    ADD COLUMN `phase` VARCHAR(24) NOT NULL DEFAULT 'PREFLIGHT' AFTER `status`,
    ADD COLUMN `pairing_confirmed_at` DATETIME(3) NULL AFTER `deadline_at`,
    ADD COLUMN `window_opened_at` DATETIME(3) NULL AFTER `pairing_confirmed_at`,
    ADD COLUMN `window_closed_confirmed_at` DATETIME(3) NULL AFTER `window_opened_at`,
    ADD COLUMN `close_requested` TINYINT(1) NOT NULL DEFAULT 0 AFTER `window_closed`,
    ADD COLUMN `result_json` LONGTEXT NULL AFTER `notes`;

ALTER TABLE `zigbee_pack_transfer_devices`
    ADD COLUMN `phase` VARCHAR(24) NOT NULL DEFAULT 'PENDING' AFTER `status`,
    ADD COLUMN `source_friendly` VARCHAR(128) NULL AFTER `ieee`,
    ADD COLUMN `target_friendly` VARCHAR(128) NULL AFTER `source_friendly`,
    ADD COLUMN `joined_at` DATETIME(3) NULL AFTER `detected_at`,
    ADD COLUMN `interviewed_at` DATETIME(3) NULL AFTER `joined_at`,
    ADD COLUMN `renamed_at` DATETIME(3) NULL AFTER `adopted_at`,
    ADD COLUMN `mapped_at` DATETIME(3) NULL AFTER `renamed_at`,
    ADD COLUMN `verified_at` DATETIME(3) NULL AFTER `mapped_at`,
    ADD COLUMN `verify_state` ENUM('PENDING','VERIFIED','UNVERIFIED') NOT NULL DEFAULT 'PENDING' AFTER `verified_at`,
    ADD COLUMN `source_cleanup_state` ENUM('PENDING','DONE','DEFERRED','FAILED','SKIPPED') NOT NULL DEFAULT 'PENDING' AFTER `verify_state`,
    ADD COLUMN `source_cleanup_error` VARCHAR(255) NULL AFTER `source_cleanup_state`,
    ADD KEY `idx_zptd_device` (`device_id`);

CREATE TABLE IF NOT EXISTS `zigbee_pack_transfer_events` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `transfer_id`  BIGINT UNSIGNED NOT NULL,
    `device_id`    BIGINT UNSIGNED NULL,
    `event_at`     DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `event_ms`     BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `phase`        VARCHAR(24)     NOT NULL DEFAULT '',
    `level`        ENUM('info','ok','warn','error') NOT NULL DEFAULT 'info',
    `code`         VARCHAR(48)     NOT NULL,
    `message`      VARCHAR(255)    NOT NULL,
    `data_json`    TEXT            NULL,
    PRIMARY KEY (`id`),
    KEY `idx_zpte_transfer` (`transfer_id`, `id`),
    CONSTRAINT `fk_zpte_transfer`
        FOREIGN KEY (`transfer_id`) REFERENCES `zigbee_pack_transfers`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

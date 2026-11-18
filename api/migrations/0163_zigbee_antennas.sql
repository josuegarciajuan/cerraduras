-- 0163_zigbee_antennas.sql — F147: servidores y antenas Zigbee
--
-- Trazabilidad: F147 (servidores, antenas y vinculación de packs).
--
-- Añade:
--   zigbee_servers              servidores donde viven Zigbee2MQTT/Mosquitto
--   zigbee_antennas             coordinador + broker + pipeline de ingesta
--   device_packs.antenna_id     antena asignada al pack (intención)
--   device_packs.pending_*      transferencia en curso / parcial
--   devices.antenna_id          antena real del dispositivo Zigbee
--   zigbee_pack_transfers       una transferencia de pack
--   zigbee_pack_transfer_devices estado por dispositivo (reintento selectivo)
--
-- Aditivo. No toca los pipelines existentes: el seed enlaza `prod` y `dev` con
-- sus ficheros y unidades actuales. Sin Tuya y sin pollers.

CREATE TABLE IF NOT EXISTS `zigbee_servers` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`           VARCHAR(32)     NOT NULL,
    `name`           VARCHAR(128)    NOT NULL,
    `description`    VARCHAR(255)    NULL,
    `address`        VARCHAR(128)    NULL,
    `access_command` VARCHAR(255)    NULL,
    `environment`    ENUM('production','development','staging','other') NOT NULL DEFAULT 'other',
    `enabled`        TINYINT(1)      NOT NULL DEFAULT 1,
    `notes`          TEXT            NULL,
    `created_at`     DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at`     DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_zigbee_servers_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `zigbee_antennas` (
    `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`                VARCHAR(32)     NOT NULL,
    `external_name`       VARCHAR(128)    NOT NULL,
    `description`         VARCHAR(255)    NULL,
    `server_id`           BIGINT UNSIGNED NOT NULL,
    `enabled`             TINYINT(1)      NOT NULL DEFAULT 1,
    `pipeline_profile`    VARCHAR(32)     NOT NULL,
    `topic_prefix`        VARCHAR(64)     NOT NULL DEFAULT 'zigbee2mqtt',
    `mqtt_host`           VARCHAR(128)    NOT NULL DEFAULT '127.0.0.1',
    `mqtt_port`           SMALLINT UNSIGNED NOT NULL,
    `mqtt_username`       VARCHAR(64)     NOT NULL,
    `password_file`       VARCHAR(255)    NOT NULL,
    `map_file`            VARCHAR(255)    NOT NULL,
    `spool_dir`           VARCHAR(255)    NOT NULL,
    `ingress_status_file` VARCHAR(255)    NOT NULL,
    `spool_status_file`   VARCHAR(255)    NOT NULL,
    `ingress_unit`        VARCHAR(96)     NOT NULL,
    `spool_unit`          VARCHAR(96)     NOT NULL,
    `coordinator_ieee`    CHAR(18)        NULL,
    `channel`             TINYINT UNSIGNED NULL,
    `pan_id`              INT UNSIGNED    NULL,
    `z2m_version`         VARCHAR(32)     NULL,
    `probe_state`         ENUM('unknown','ok','unreachable') NOT NULL DEFAULT 'unknown',
    `last_probe_at`       DATETIME(3)     NULL,
    `last_probe_error`    VARCHAR(255)    NULL,
    `config_applied_at`   DATETIME(3)     NULL,
    `notes`               TEXT            NULL,
    `created_at`          DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at`          DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_zigbee_antennas_code` (`code`),
    UNIQUE KEY `uniq_zigbee_antennas_profile` (`pipeline_profile`),
    KEY `idx_zigbee_antennas_server` (`server_id`),
    CONSTRAINT `fk_zigbee_antenna_server`
        FOREIGN KEY (`server_id`) REFERENCES `zigbee_servers`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `device_packs`
    ADD COLUMN `antenna_id` BIGINT UNSIGNED NULL AFTER `name`,
    ADD COLUMN `pending_antenna_id` BIGINT UNSIGNED NULL AFTER `antenna_id`,
    ADD COLUMN `antenna_state` ENUM('STABLE','IN_PROGRESS','PARTIAL') NOT NULL DEFAULT 'STABLE' AFTER `pending_antenna_id`,
    ADD KEY `idx_device_packs_antenna` (`antenna_id`),
    ADD KEY `idx_device_packs_pending_antenna` (`pending_antenna_id`),
    ADD CONSTRAINT `fk_device_pack_antenna`
        FOREIGN KEY (`antenna_id`) REFERENCES `zigbee_antennas`(`id`)
        ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT `fk_device_pack_pending_antenna`
        FOREIGN KEY (`pending_antenna_id`) REFERENCES `zigbee_antennas`(`id`)
        ON UPDATE CASCADE ON DELETE SET NULL;

ALTER TABLE `devices`
    ADD COLUMN `antenna_id` BIGINT UNSIGNED NULL AFTER `transport`,
    ADD KEY `idx_devices_antenna` (`antenna_id`),
    ADD CONSTRAINT `fk_device_antenna`
        FOREIGN KEY (`antenna_id`) REFERENCES `zigbee_antennas`(`id`)
        ON UPDATE CASCADE ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS `zigbee_pack_transfers` (
    `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `pack_id`          BIGINT UNSIGNED NOT NULL,
    `from_antenna_id`  BIGINT UNSIGNED NULL,
    `to_antenna_id`    BIGINT UNSIGNED NOT NULL,
    `status`           ENUM('IN_PROGRESS','COMPLETED','PARTIAL','FAILED','CANCELLED') NOT NULL DEFAULT 'IN_PROGRESS',
    `attempts`         INT UNSIGNED    NOT NULL DEFAULT 1,
    `expected_count`   INT UNSIGNED    NOT NULL DEFAULT 0,
    `adopted_count`    INT UNSIGNED    NOT NULL DEFAULT 0,
    `deadline_at`      DATETIME(3)     NULL,
    `window_closed`    TINYINT(1)      NOT NULL DEFAULT 0,
    `started_at`       DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `finished_at`      DATETIME(3)     NULL,
    `created_by`       VARCHAR(128)    NULL,
    `notes`            TEXT            NULL,
    `updated_at`       DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    KEY `idx_zpt_pack_status` (`pack_id`, `status`),
    CONSTRAINT `fk_zpt_pack`
        FOREIGN KEY (`pack_id`) REFERENCES `device_packs`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_zpt_from`
        FOREIGN KEY (`from_antenna_id`) REFERENCES `zigbee_antennas`(`id`)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT `fk_zpt_to`
        FOREIGN KEY (`to_antenna_id`) REFERENCES `zigbee_antennas`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `zigbee_pack_transfer_devices` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `transfer_id`     BIGINT UNSIGNED NOT NULL,
    `device_id`       BIGINT UNSIGNED NOT NULL,
    `ieee`            VARCHAR(32)     NOT NULL,
    `kind`            VARCHAR(16)     NOT NULL,
    `from_antenna_id` BIGINT UNSIGNED NULL,
    `status`          ENUM('PENDING','DETECTED','ADOPTED','SKIPPED','FAILED','NOT_SEEN') NOT NULL DEFAULT 'PENDING',
    `attempts`        INT UNSIGNED    NOT NULL DEFAULT 0,
    `error_code`      VARCHAR(48)     NULL,
    `error_message`   VARCHAR(255)    NULL,
    `detected_at`     DATETIME(3)     NULL,
    `adopted_at`      DATETIME(3)     NULL,
    `updated_at`      DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_zptd_transfer_device` (`transfer_id`, `device_id`),
    KEY `idx_zptd_status` (`transfer_id`, `status`),
    CONSTRAINT `fk_zptd_transfer`
        FOREIGN KEY (`transfer_id`) REFERENCES `zigbee_pack_transfers`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_zptd_device`
        FOREIGN KEY (`device_id`) REFERENCES `devices`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_zptd_from`
        FOREIGN KEY (`from_antenna_id`) REFERENCES `zigbee_antennas`(`id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 0168_zigbee_transfer_truth.sql — F153: feedback real del cambio de antena
--
-- Trazabilidad: F153 (RF-606…RF-618).
--
-- Motivo: el 2026-11-24 una transferencia marcó el sensor de puerta de HOTEL1
-- como VERIFIED (con un simple `device_announce`) y COMPLETED, y 12 s después
-- el sensor salió de la antena (`device_leave`). Nadie lo detectó y el asistente
-- de /sensores se quedó esperando una apertura que nunca llegaría.
--
-- Cambios (todos aditivos):
--   zigbee_pack_transfer_devices.listed_at   presente en bridge/devices destino
--   zigbee_pack_transfer_devices.live_at     primer dato real tras adoptar
--   zigbee_pack_transfer_devices.left_at     device_leave visto en destino
--   verify_state nuevos valores: LISTED, AWAITING_PHYSICAL, VERIFIED_LIVE, LOST
--   source_cleanup_state nuevo valor: UNCONFIRMED
--   zigbee_pack_transfers.recheck_at         reverificación diferida
--   zigbee_pack_transfers.recheck_count      intentos de reverificación
--   zigbee_pack_transfers.status nuevos valores: PENDING_VERIFICATION, DEGRADED
--   device_packs.antenna_state nuevo valor: DEGRADED
--
-- Sin Tuya, sin pollers y sin cambios de contrato existente.

ALTER TABLE `zigbee_pack_transfer_devices`
    ADD COLUMN `listed_at` DATETIME(3) NULL AFTER `verified_at`,
    ADD COLUMN `live_at`   DATETIME(3) NULL AFTER `listed_at`,
    ADD COLUMN `left_at`   DATETIME(3) NULL AFTER `live_at`,
    MODIFY COLUMN `verify_state`
        ENUM('PENDING','LISTED','AWAITING_PHYSICAL','VERIFIED_LIVE','VERIFIED','UNVERIFIED','LOST')
        NOT NULL DEFAULT 'PENDING',
    MODIFY COLUMN `source_cleanup_state`
        ENUM('PENDING','DONE','DEFERRED','FAILED','SKIPPED','UNCONFIRMED')
        NOT NULL DEFAULT 'PENDING';

ALTER TABLE `zigbee_pack_transfers`
    ADD COLUMN `recheck_at`    DATETIME(3) NULL AFTER `finished_at`,
    ADD COLUMN `recheck_count` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `recheck_at`,
    MODIFY COLUMN `status`
        ENUM('IN_PROGRESS','PENDING_VERIFICATION','COMPLETED','PARTIAL','DEGRADED','FAILED','CANCELLED')
        NOT NULL DEFAULT 'IN_PROGRESS';

ALTER TABLE `device_packs`
    MODIFY COLUMN `antenna_state`
        ENUM('STABLE','IN_PROGRESS','PARTIAL','DEGRADED')
        NOT NULL DEFAULT 'STABLE';

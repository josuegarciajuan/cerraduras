-- 0169_zigbee_cleanup_attempts.sql — F153.1: tope de reintentos de la limpieza de origen
--
-- Trazabilidad: F153.1 (RF-619…RF-621).
--
-- Motivo: al mover HOTEL1 de vuelta a `oficina-1` (2026-11-24 12:23) la retirada
-- del origen quedó en `UNCONFIRMED` porque Zigbee2MQTT no devolvía la
-- confirmación del `device:remove`, aunque el dispositivo ya no estaba en la
-- antena. El motor lo reintentaba cada ~9 s sin límite: ~120 eventos de aviso en
-- 6 minutos y la transferencia no se cerraba (el pack quedaba `IN_PROGRESS`).
--
-- Aditivo. Sin Tuya y sin pollers.

ALTER TABLE `zigbee_pack_transfer_devices`
    ADD COLUMN `source_cleanup_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `source_cleanup_error`;

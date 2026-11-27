-- 0172_zigbee_cleanup_awaiting_source.sql — F153.6: el origen caído no bloquea el cambio
--
-- Trazabilidad: F153.6 (RF-691…RF-694).
--
-- Motivo: el 2026-11-26 la antena de origen (`oficina-1` / «Antena oficina ·
-- desarrollo») estaba desconectada durante los cambios de antena de los packs
-- de HOTEL2/HOTEL3/HOTEL4. El motor reintentaba la retirada 5 veces
-- (`DEFERRED`) y después la marcaba `SKIPPED`, que el panel contaba como
-- "origen limpio" aunque los dispositivos seguían listados en su Zigbee2MQTT.
-- Al no haber un estado que distinguiera "aplazado por fallo" de "origen
-- desconectado", no se podía reanudar la limpieza al volver la antena.
--
-- Cambios (todos aditivos):
--   zigbee_pack_transfer_devices.source_cleanup_state nuevo valor:
--     AWAITING_SOURCE — el dispositivo ya está en la antena destino y la
--     retirada del origen espera a que esa antena vuelva a estar conectada.
--     No cuenta como limpio ni bloquea el cierre de la transferencia; el
--     worker lo reintenta sin tope en cuanto el origen esté `online`.
--
-- Aditivo. Sin Tuya y sin pollers.

ALTER TABLE `zigbee_pack_transfer_devices`
    MODIFY COLUMN `source_cleanup_state`
        ENUM('PENDING','DONE','DEFERRED','FAILED','SKIPPED','UNCONFIRMED','AWAITING_SOURCE')
        NOT NULL DEFAULT 'PENDING';

-- Reparación de los datos que dejó el incidente: las retiradas que se
-- abandonaron como `SKIPPED` tras 5 intentos con el origen caído vuelven a la
-- cola como `AWAITING_SOURCE`. El worker las resolverá cuando el origen esté
-- `online`; si la antena ya no lista el IEEE, pasan directamente a `DONE`.
UPDATE `zigbee_pack_transfer_devices`
   SET `source_cleanup_state` = 'AWAITING_SOURCE'
 WHERE `source_cleanup_state` = 'SKIPPED'
   AND `source_cleanup_error` LIKE 'antena de origen sin conexión%';

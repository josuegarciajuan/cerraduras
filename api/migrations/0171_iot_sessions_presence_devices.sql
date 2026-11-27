-- 0171_iot_sessions_presence_devices.sql — F181: estado por radar en la sesión
--
-- Trazabilidad: F181 (RF-666…RF-690).
--
-- Motivo: `iot_sessions` tiene una fila por sala y sus campos de presencia
-- (episodio, pendiente, marcador) eran de un único radar. Con dos radares
-- equivalentes, un ABSENT del radar B cerraba el episodio del radar A.
--
-- Esta columna guarda un bloque por `device_id` con el estado y la última
-- evaluación de cada radar. Los campos existentes (`presence_state`,
-- `presence_episode_*`, `presence_pending_*`, `presence_outcome_json`) siguen
-- siendo la vista FUSIONADA de la sala, así que los lectores externos (mapa,
-- panel, analítica, anomalías, cámaras) no cambian.
--
-- Aditivo. Sin Tuya y sin pollers.

ALTER TABLE `iot_sessions`
    ADD COLUMN `presence_devices_json` JSON NULL AFTER `presence_episode_distance_marker`;

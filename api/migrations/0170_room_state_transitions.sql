-- 0170_room_state_transitions.sql — F178: historial para el modo Reproducir
--
-- Trazabilidad: F178 (plano Vía Valentia · efectos de habitación y repetición).
--
-- Motivo: el plano puede reconstruir la puerta y la presencia desde
-- `presence_events`, y las entradas desde `access_events` / `key_access_events`,
-- pero **no había historial** del estado de la luz, del estado de ocupación ni
-- del estado administrativo de la sala. Sin él, la reproducción no podía pintar
-- las habitaciones encendiéndose ni ocupándose.
--
-- Cambios (todos aditivos):
--   tabla nueva room_state_transitions
--     field  LIGHT | OCCUPANCY | ROOM_STATUS
--     value  ON/OFF · estado de ocupación · estado de la sala
--     occurred_at  instante del cambio observado
--
-- La escribe `bin/room-state-capture.php` (timer cada 30 s): compara el estado
-- vigente con el último registrado y añade solo los cambios. Así no se toca
-- ninguna ruta caliente del motor de presencia.
--
-- Retención: 90 días (`docs/systemd/cerraduras-room-state-capture.*`).

CREATE TABLE IF NOT EXISTS room_state_transitions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  room_id BIGINT NOT NULL,
  field ENUM('LIGHT','OCCUPANCY','ROOM_STATUS') NOT NULL,
  value VARCHAR(32) NOT NULL,
  meta_json TEXT NULL,
  occurred_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rst_room_time (room_id, occurred_at),
  KEY idx_rst_time (occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

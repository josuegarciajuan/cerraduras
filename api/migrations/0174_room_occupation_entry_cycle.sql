-- F201 — ciclo físico de entrada de una ocupación.
--
-- La ocupación provisional ya no caduca con un plazo fijo de 20-40 s: mientras
-- la puerta esté abierta se mantiene viva hasta el tope configurado, y al
-- cerrar se confirma la MISMA ocupación. Las columnas son aditivas y no
-- reescriben el histórico: las filas anteriores quedan con NULL y mantienen su
-- comportamiento anterior.

ALTER TABLE `room_occupations`
  ADD COLUMN `entry_cycle_state` VARCHAR(16) NULL AFTER `entry_deadline_at`,
  ADD COLUMN `entry_cycle_started_at` DATETIME(3) NULL AFTER `entry_cycle_state`,
  ADD COLUMN `entry_cycle_last_evidence_at` DATETIME(3) NULL AFTER `entry_cycle_started_at`;

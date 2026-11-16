-- F139 — ingreso selectivo y evidencia de actividad.
--
-- `last_presence_marker`: marcador DP1 de la última trama persistida. Permite
--   descartar republicaciones cacheadas sin escribir filas (ver
--   PresenceEventIngestPolicy). Es aditivo y solo lo escribe el ingreso.
-- `last_activity_at`: última evidencia de actividad admitida para la sala
--   (presencia o distancia positiva dentro de alcance). La usa la ventana de
--   cortesía del motor STANDARD para no vaciar una habitación por silencio.

ALTER TABLE iot_sessions
  ADD COLUMN last_presence_marker VARCHAR(160) NULL DEFAULT NULL
    AFTER last_presence_value,
  ADD COLUMN last_activity_at DATETIME(3) NULL DEFAULT NULL
    AFTER last_presence_marker;

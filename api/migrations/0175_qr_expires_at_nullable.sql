-- =============================================================================
-- 0175_qr_expires_at_nullable.sql — F205
--
-- Llegada ilimitada del QR de huésped (QR_ARRIVAL_WINDOW_MINUTES <= 0).
-- Con llegada ilimitada la fila guarda expires_at = NULL: la caducidad real
-- depende de valid_until (primer uso + duración de la estancia). La columna
-- pasa a admitir NULL; las filas existentes conservan su valor.
-- =============================================================================

ALTER TABLE `qr_credentials`
    MODIFY COLUMN `expires_at` DATETIME(3) NULL DEFAULT NULL;

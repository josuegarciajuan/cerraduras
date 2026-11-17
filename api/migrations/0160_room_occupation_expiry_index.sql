-- F143 — índice de vencimiento de entradas.
--
-- `exit-scan` consulta cada segundo las ocupaciones ENTRY_PENDING con
-- entry_deadline_at vencido. El índice evita escanear toda la tabla cuando el
-- histórico crezca.

CREATE INDEX IF NOT EXISTS `idx_ro_status_deadline`
    ON `room_occupations` (`status`, `entry_deadline_at`);

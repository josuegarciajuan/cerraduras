-- =============================================================================
-- 0173_hotel_clip_remote_storage.sql — F193
--
-- Los clips de las cámaras del hotel se guardan en el nodo de almacén `mail`
-- (comprimidos, 30 días) y se sirven desde cerraduras con la misma URL.
--
-- Aditiva: las filas existentes quedan en storage_state='LOCAL' y el resto de
-- columnas a NULL, de modo que el comportamiento anterior se conserva hasta
-- que el worker suba cada clip.
-- =============================================================================

ALTER TABLE `hotel_camera_clips`
    ADD COLUMN `storage_state` ENUM('LOCAL','UPLOADING','REMOTE','COMPRESSED','UPLOAD_FAILED')
        NOT NULL DEFAULT 'LOCAL' AFTER `error`,
    ADD COLUMN `remote_node`        VARCHAR(64)  NULL AFTER `storage_state`,
    ADD COLUMN `remote_path`        VARCHAR(255) NULL AFTER `remote_node`,
    ADD COLUMN `sha256`             CHAR(64)     NULL AFTER `remote_path`,
    ADD COLUMN `bytes_original`     BIGINT UNSIGNED NULL AFTER `sha256`,
    ADD COLUMN `bytes_final`        BIGINT UNSIGNED NULL AFTER `bytes_original`,
    ADD COLUMN `uploaded_at`        DATETIME(3)  NULL AFTER `bytes_final`,
    ADD COLUMN `upload_attempts`    SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `uploaded_at`,
    ADD COLUMN `last_upload_error`  VARCHAR(128) NULL AFTER `upload_attempts`,
    ADD COLUMN `compressed_at`      DATETIME(3)  NULL AFTER `last_upload_error`,
    ADD KEY `idx_hcc_storage` (`storage_state`, `stop_after`);

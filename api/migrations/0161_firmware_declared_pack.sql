-- 0161_firmware_declared_pack.sql (F144 · RF-518…RF-523)
-- El firmware declara el pack con el que fue compilado. Es informativo: la
-- asignación real sigue siendo una reclamación explícita del operador.

ALTER TABLE `factory_devices`
    ADD COLUMN `declared_pack_code` VARCHAR(32) NULL AFTER `enrollment_key_hash`,
    ADD COLUMN `declared_variant` VARCHAR(16) NULL AFTER `declared_pack_code`,
    ADD COLUMN `declared_firmware_version` VARCHAR(32) NULL AFTER `declared_variant`,
    ADD COLUMN `declared_at` DATETIME(3) NULL AFTER `declared_firmware_version`;

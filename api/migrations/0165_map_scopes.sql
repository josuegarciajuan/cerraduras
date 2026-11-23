-- 0165_map_scopes.sql — F149: scopes del plano 3D
--
-- Trazabilidad: F149 (RF-582 acceso, RF-583 embebido, RF-574 edición).
--
-- `ADMIN-CLI` y `VB6-MAIN` ya existían antes del plano y conservan su clave;
-- hay que añadirles `map:read`/`map:write` sin tocar la clave ni el resto de
-- scopes. Idempotente: cada scope se añade solo si falta (FIND_IN_SET = 0).
--
-- No concede `locks:override`, ni `sim:*`, ni cambia ningún otro cliente.

UPDATE `api_clients`
   SET `scopes_csv` = CONCAT_WS(',', `scopes_csv`, 'map:read')
 WHERE `code` IN ('ADMIN-CLI', 'VB6-MAIN')
   AND FIND_IN_SET('map:read', `scopes_csv`) = 0;

UPDATE `api_clients`
   SET `scopes_csv` = CONCAT_WS(',', `scopes_csv`, 'map:write')
 WHERE `code` = 'ADMIN-CLI'
   AND FIND_IN_SET('map:write', `scopes_csv`) = 0;

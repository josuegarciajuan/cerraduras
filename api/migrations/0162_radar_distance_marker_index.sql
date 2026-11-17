-- 0162_radar_distance_marker_index.sql (F142.3 · RF-517…RF-524)
-- La barrera de alcance consulta la DP9 por (room_id, marker) en cada trama de
-- presencia con episodio abierto. Sin este índice la consulta recorre toda la
-- tabla (retención 30 días). Solo añade un índice: no cambia datos.

ALTER TABLE `radar_distance_reports`
    ADD INDEX `idx_radar_distance_room_marker` (`room_id`, `marker`);

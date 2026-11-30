<?php
declare(strict_types=1);

/**
 * F186 — Asignación de pack y hueco del plano desde el cajón de la habitación.
 *
 * Comprobaciones de contrato: rutas, códigos de conflicto, que el camino
 * inseguro del panel haya desaparecido y que la UI deshabilite lo ocupado.
 *
 * Run: php tests/Unit/RoomAssignmentTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

$passed = 0;
$failed = 0;
function checkAssign(bool $cond, string $message): void
{
    global $passed, $failed;
    $cond ? $passed++ : $failed++;
    echo ($cond ? 'PASS ' : 'FAIL ') . $message . "\n";
}

$root = dirname(__DIR__, 3);
$routes  = (string) file_get_contents($root . '/api/public/index.php');
$service = (string) file_get_contents($root . '/api/src/Domain/Rooms/RoomAssignmentService.php');
$apply   = (string) file_get_contents($root . '/api/src/Domain/Devices/ApplyPackService.php');
$map     = (string) file_get_contents($root . '/api/src/Domain/HotelMap/MapAssignmentService.php');
$roomSvc = (string) file_get_contents($root . '/api/src/Domain/Rooms/RoomService.php');
$panel   = (string) file_get_contents($root . '/api/public/panel/assets/panel-v2.js');
$index   = (string) file_get_contents($root . '/api/public/panel/index.html');

// --- Rutas -------------------------------------------------------------------
checkAssign(str_contains($routes, "'/api/v1/rooms/{id}/assignables'"), 'ruta assignables');
checkAssign(str_contains($routes, "'/api/v1/rooms/{id}/pack'") && str_contains($routes, "'/api/v1/rooms/{id}/slot'"), 'rutas de cambio de pack y hueco');
checkAssign(preg_match("/'\/api\/v1\/rooms\/\{id\}\/pack',[^;]*rooms:write/s", $routes) === 1, 'PUT pack exige rooms:write');
checkAssign(preg_match("/'\/api\/v1\/rooms\/\{id\}\/slot',[^;]*map:write/s", $routes) === 1, 'PUT slot exige map:write');

// --- Pack seguro -------------------------------------------------------------
checkAssign(str_contains($apply, "'safe'"), 'ApplyPackService conoce el modo safe');
checkAssign(str_contains($apply, "ConflictException(\n                    'pack_in_use'")
    || str_contains($apply, "'pack_in_use'"), 'pack ocupado responde pack_in_use');
checkAssign(str_contains($apply, 'FOR UPDATE'), 'la comprobación del pack se bloquea en transacción');
checkAssign(str_contains($service, "\$this->applyPack->apply(\$roomId, \$packId, 'safe')"), 'el cajón asigna packs en modo safe');
checkAssign(!str_contains($service, "'replace'"), 'el cajón nunca usa el modo replace');
checkAssign(str_contains($roomSvc, "'pack_in_use'"), 'PATCH /rooms/{id} tampoco roba un pack');

// --- Hueco seguro ------------------------------------------------------------
checkAssign(str_contains($map, "'slot_in_use'"), 'hueco ocupado responde slot_in_use');
checkAssign(str_contains($map, 'expect_empty'), 'MapAssignmentService admite expect_empty');
checkAssign(str_contains($service, "'expect_empty' => true"), 'el cajón pide el hueco libre');
checkAssign(str_contains($service, "'kind' => 'ROOM'"), 'solo se mueven huecos de habitación');
checkAssign(str_contains($service, "'layout_not_found'"), 'sin plano responde layout_not_found');

// --- Contrato de opciones ----------------------------------------------------
foreach (['free', 'current', 'used_by_room', 'slot_code', 'revision'] as $key) {
    checkAssign(str_contains($service, "'" . $key . "'"), 'las opciones exponen ' . $key);
}
checkAssign(str_contains($service, 'ORDER BY dp.name ASC'), 'los packs salen ordenados');

// --- UI del cajón ------------------------------------------------------------
checkAssign(str_contains($panel, 'renderRoomAssignmentCard'), 'el cajón pinta la tarjeta de pack y posición');
checkAssign(str_contains($panel, "await this.api('/api/v1/rooms/' + id + '/assignables')"), 'el cajón carga las opciones del servidor');
checkAssign(str_contains($panel, "(p.free ? '' : ' disabled')"), 'los packs ocupados se deshabilitan');
checkAssign(str_contains($panel, "(s.free ? '' : ' disabled')"), 'los huecos ocupados se deshabilitan');
checkAssign(str_contains($panel, "en uso por ' + F.escape(p.used_by_room.code)"), 'el pack ocupado dice qué sala lo tiene');
checkAssign(str_contains($panel, "' · ocupado por ' + F.escape(s.used_by_room.code)"), 'el hueco ocupado dice qué sala lo tiene');
checkAssign(str_contains($panel, "'pack_in_use'") && str_contains($panel, "'slot_in_use'"), 'la UI traduce los códigos de conflicto');
checkAssign(str_contains($panel, "'/api/v1/rooms/' + id + url")
    && str_contains($panel, "'/pack', { pack_id: value }")
    && str_contains($panel, "'/slot', { floor: floor, slot_key: slotKey }"), 'la UI llama a las rutas nuevas');
checkAssign(str_contains($panel, 'clearRoomPack') && str_contains($panel, 'window.confirm'), 'quitar el pack pide confirmación');

// --- El modal antiguo ya no asigna packs ------------------------------------
checkAssign(!str_contains($index, "id=\"rmf_pack\""), 'el modal de sala ya no tiene selector de pack');
checkAssign(!str_contains($index, '/apply-pack/'), 'el panel ya no usa apply-pack (camino replace)');

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

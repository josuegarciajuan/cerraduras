<?php
declare(strict_types=1);

/**
 * F143/RF-501 — planificador de división de ocupaciones históricas.
 *
 *   php tests/Unit/OccupationBackfillPlannerTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationBackfillPlanner as P;

$passed = 0;
$failed = 0;

function pass(string $m): void { global $passed; $passed++; echo "  ✅ {$m}\n"; }
function fail(string $m, string $d = ''): void { global $failed; $failed++; echo "  ❌ {$m}" . ($d !== '' ? " — {$d}" : '') . "\n"; }
function c(bool $ok, string $m, string $d = ''): void { $ok ? pass($m) : fail($m, $d); }

echo "Ocupaciones físicas — división histórica (F143)\n";
echo str_repeat('=', 60) . "\n\n";

$occupation = [
    'id' => 125,
    'room_id' => 12,
    'status' => 'OCCUPIED',
    'origin' => 'CREDENTIAL',
    'opened_at' => '2026-11-17 20:33:37.147',
    'closed_at' => null,
    'active_marker' => 1,
];

$events = [
    ['id' => 625, 'participant_id' => 187, 'event_type' => 'CREDENTIAL_ACCEPTED', 'hotel_camera_event_id' => 30, 'occurred_at' => '2026-11-17 20:33:37.147'],
    ['id' => 626, 'participant_id' => 188, 'event_type' => 'DOOR_MOVEMENT', 'hotel_camera_event_id' => 31, 'occurred_at' => '2026-11-17 20:33:39.199'],
    ['id' => 627, 'participant_id' => 188, 'event_type' => 'PRESENCE_CONFIRMED', 'hotel_camera_event_id' => null, 'occurred_at' => '2026-11-17 20:33:51.921'],
    ['id' => 631, 'participant_id' => 187, 'event_type' => 'CREDENTIAL_ACCEPTED', 'hotel_camera_event_id' => 32, 'occurred_at' => '2026-11-17 21:20:37.193'],
    ['id' => 632, 'participant_id' => 188, 'event_type' => 'DOOR_MOVEMENT', 'hotel_camera_event_id' => 33, 'occurred_at' => '2026-11-17 21:20:39.297'],
    ['id' => 633, 'participant_id' => 188, 'event_type' => 'PRESENCE_CONFIRMED', 'hotel_camera_event_id' => null, 'occurred_at' => '2026-11-17 21:21:34.373'],
    ['id' => 644, 'participant_id' => 187, 'event_type' => 'CREDENTIAL_ACCEPTED', 'hotel_camera_event_id' => 34, 'occurred_at' => '2026-11-17 23:19:12.216'],
    ['id' => 645, 'participant_id' => 188, 'event_type' => 'DOOR_MOVEMENT', 'hotel_camera_event_id' => 35, 'occurred_at' => '2026-11-17 23:19:14.667'],
    ['id' => 646, 'participant_id' => 188, 'event_type' => 'PRESENCE_CONFIRMED', 'hotel_camera_event_id' => null, 'occurred_at' => '2026-11-17 23:21:09.712'],
    ['id' => 647, 'participant_id' => 188, 'event_type' => 'DOOR_MOVEMENT', 'hotel_camera_event_id' => 36, 'occurred_at' => '2026-11-17 23:23:04.191'],
    ['id' => 648, 'participant_id' => 188, 'event_type' => 'PRESENCE_CONFIRMED', 'hotel_camera_event_id' => null, 'occurred_at' => '2026-11-17 23:23:40.410'],
    ['id' => 651, 'participant_id' => 188, 'event_type' => 'DOOR_MOVEMENT', 'hotel_camera_event_id' => 37, 'occurred_at' => '2026-11-17 23:47:17.739'],
    ['id' => 652, 'participant_id' => 188, 'event_type' => 'PRESENCE_CONFIRMED', 'hotel_camera_event_id' => null, 'occurred_at' => '2026-11-17 23:47:25.956'],
    ['id' => 655, 'participant_id' => 188, 'event_type' => 'DOOR_MOVEMENT', 'hotel_camera_event_id' => 38, 'occurred_at' => '2026-11-18 00:13:54.774'],
    ['id' => 657, 'participant_id' => 188, 'event_type' => 'PRESENCE_CONFIRMED', 'hotel_camera_event_id' => null, 'occurred_at' => '2026-11-18 00:17:48.399'],
];

$cuts = [
    '2026-11-17 21:21:52.483',
    '2026-11-17 23:47:43.640',
    '2026-11-18 00:18:06.016',
];

$plan = P::planWithSummary($occupation, $events, $cuts);
c($plan['errors'] === [], 'el corpus real genera un plan sin errores', implode('; ', $plan['errors']));
c(count($plan['episodes']) === 3, 'el corpus real se divide en 3 episodios');
c($plan['summary']['events_planned'] === 15, 'los 15 eventos se reparten sin perder ninguno');
c($plan['summary']['events_input'] === 15, 'el resumen conserva el total de entrada');

$ep1 = $plan['episodes'][0] ?? [];
$ep2 = $plan['episodes'][1] ?? [];
$ep3 = $plan['episodes'][2] ?? [];

c(($ep1['opened_at'] ?? '') === '2026-11-17 20:33:37.147', 'episodio 1 empieza en la credencial original');
c(($ep1['closed_at'] ?? '') === '2026-11-17 21:21:52.483', 'episodio 1 cierra en la última ausencia tras la salida de 21:20');
c(($ep1['vacancy_started_at'] ?? '') === '2026-11-17 21:21:34.373', 'episodio 1 usa el cierre de puerta como inicio de vacío');
c(($ep1['event_ids'] ?? []) === [625, 626, 627, 631, 632, 633], 'episodio 1 contiene solo los eventos hasta 21:21:52');
c(($ep1['participant_ids'] ?? []) === [187, 188], 'episodio 1 conserva trabajador y sensores');
c(($ep1['camera_event_ids'] ?? []) === [30, 31, 32, 33], 'episodio 1 agrupa sus 4 eventos de cámara');

c(($ep2['opened_at'] ?? '') === '2026-11-17 23:19:12.216', 'episodio 2 empieza en la credencial de 23:19');
c(($ep2['closed_at'] ?? '') === '2026-11-17 23:47:43.640', 'episodio 2 cierra en la ausencia de 23:47:43');
c(($ep2['confirmed_at'] ?? '') === '2026-11-17 23:21:09.712', 'episodio 2 confirma en la primera presencia');
c(($ep2['event_ids'] ?? []) === [644, 645, 646, 647, 648, 651, 652], 'episodio 2 contiene los eventos 23:19-23:47');
c(($ep2['camera_event_ids'] ?? []) === [34, 35, 36, 37], 'episodio 2 agrupa sus 4 eventos de cámara');

c(($ep3['opened_at'] ?? '') === '2026-11-18 00:13:54.774', 'episodio 3 empieza en la apertura sin credencial');
c(($ep3['closed_at'] ?? '') === '2026-11-18 00:18:06.016', 'episodio 3 cierra en la última ausencia');
c(($ep3['origin'] ?? '') === 'SENSORS', 'episodio 3 se marca como SENSORS');
c(($ep3['event_ids'] ?? []) === [655, 657], 'episodio 3 contiene la apertura y la presencia de cierre');
c(($ep3['camera_event_ids'] ?? []) === [38], 'episodio 3 agrupa su evento de cámara');

$bad = P::plan($occupation, $events, [
    '2026-11-17 23:47:43.640',
    '2026-11-17 21:21:52.483',
]);
c($bad['errors'] !== [] && str_contains($bad['errors'][0], 'strictly ascending'), 'rechaza cortes desordenados');

$bad = P::plan($occupation, $events, ['2026-11-17 20:00:00.000']);
c($bad['errors'] !== [] && str_contains($bad['errors'][0], 'after opened_at'), 'rechaza un corte anterior al inicio');

$bad = P::plan($occupation, $events, ['2026-11-17 21:21:52.483']);
c($bad['errors'] !== [] && str_contains($bad['errors'][0], 'before the last event'), 'rechaza un último corte anterior al último evento');

$bad = P::plan($occupation, $events, ['2026-11-17 21:21:52.483', '2026-11-17 21:21:53.000', '2026-11-18 00:18:06.016']);
c($bad['errors'] !== [] && str_contains($bad['errors'][0], 'has no events'), 'rechaza un episodio sin eventos');

$noEvents = P::plan($occupation, [], $cuts);
c($noEvents['errors'] !== [], 'rechaza una ocupación sin eventos');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

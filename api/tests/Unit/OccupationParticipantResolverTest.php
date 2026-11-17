<?php
declare(strict_types=1);

/**
 * F143 — resolución de participantes sin inventar identidad.
 *
 *   php tests/Unit/OccupationParticipantResolverTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\RoomOccupations\OccupationParticipantResolver as R;

$passed = 0;
$failed = 0;

function pass(string $m): void { global $passed; $passed++; echo "  ✅ {$m}\n"; }
function fail(string $m, string $d = ''): void { global $failed; $failed++; echo "  ❌ {$m}" . ($d !== '' ? " — {$d}" : '') . "\n"; }
function c(bool $ok, string $m, string $d = ''): void { $ok ? pass($m) : fail($m, $d); }

echo "Ocupaciones físicas — participantes (F143)\n";
echo str_repeat('=', 60) . "\n\n";

$stay = R::resolve('RESERVATION_QR', ['stay_id' => 42, 'stay_label' => 'Reserva 123']);
c($stay['participant_type'] === R::TYPE_STAY, 'QR de estancia crea participante STAY');
c($stay['stay_id'] === 42, 'conserva stay_id');
c(str_contains($stay['display_label'], 'Reserva 123'), 'usa la etiqueta de la estancia');

$worker = R::resolve('KEY_QR', ['worker_id' => 7, 'worker_name' => 'Ana', 'access_key_id' => 3]);
c($worker['participant_type'] === R::TYPE_WORKER, 'llave personal crea WORKER');
c($worker['worker_id'] === 7 && $worker['access_key_id'] === 3, 'conserva trabajador y llave');
c($worker['display_label'] === 'Ana', 'muestra el nombre del trabajador');

$role = R::resolve('NFC', ['role_id' => 5, 'role_name' => 'Limpieza', 'access_key_id' => 9]);
c($role['participant_type'] === R::TYPE_ROLE_KEY, 'llave de rol no se atribuye a persona');
c($role['worker_id'] === null, 'llave de rol sin worker_id');
c(str_contains($role['display_label'], 'Limpieza'), 'muestra el rol');

$master = R::resolve('MASTER_QR', []);
c($master['participant_type'] === R::TYPE_MASTER_KEY, 'QR maestro sin identidad es MASTER_KEY');
c($master['worker_id'] === null, 'QR maestro no inventa worker');

$masterWorker = R::resolve('MASTER_QR', ['worker_id' => 8, 'worker_name' => 'Luis']);
c($masterWorker['participant_type'] === R::TYPE_WORKER, 'QR maestro con trabajador es WORKER');
c($masterWorker['display_label'] === 'Luis', 'muestra nombre del trabajador');

$keyOnly = R::resolve('NFC', ['access_key_id' => 11, 'key_label' => 'Ficha recepción']);
c($keyOnly['participant_type'] === R::TYPE_ACCESS_KEY, 'ficha sin dueño es ACCESS_KEY');
c(str_contains($keyOnly['display_label'], 'Ficha recepción'), 'usa etiqueta de la llave');

$unknown = R::resolve('SOMETHING', []);
c($unknown['participant_type'] === R::TYPE_UNKNOWN, 'credencial desconocida no rompe');

$sensor = R::sensorOnly();
c($sensor['participant_type'] === R::TYPE_SENSOR_ONLY, 'ocupación por sensores usa SENSOR_ONLY');
c($sensor['participant_key'] === 'sensor', 'clave estable de sensores');

$long = str_repeat('x', 300);
$bounded = R::resolve('NFC', ['access_key_id' => 1, 'key_label' => $long]);
c(strlen($bounded['display_label']) <= 191, 'etiqueta limitada a 191 caracteres');
c(strlen($bounded['participant_key']) <= 191, 'clave limitada a 191 caracteres');

echo "\n" . str_repeat('=', 60) . "\n";
echo "Resultado: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

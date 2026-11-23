<?php
declare(strict_types=1);

/**
 * F141: CameraConnectionUrl (validación y enmascarado).
 *
 *   php tests/Unit/HotelCameraConnectionUrlTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelCameras\CameraConnectionUrl;
use App\Support\Errors\UnprocessableException;

$passed = 0;
$failed = 0;

function pass(string $msg): void
{
    global $passed;
    $passed++;
    echo "  ✅ {$msg}\n";
}

function fail(string $msg, string $detail = ''): void
{
    global $failed;
    $failed++;
    echo "  ❌ {$msg}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function same(string $name, mixed $expected, mixed $got): void
{
    $expected === $got ? pass($name) : fail($name, 'expected=' . json_encode($expected) . ' got=' . json_encode($got));
}

function rejects(string $name, string $url): void
{
    try {
        CameraConnectionUrl::parse($url);
        fail($name, 'no lanzó excepción');
    } catch (UnprocessableException $e) {
        pass($name);
    } catch (Throwable $e) {
        fail($name, 'excepción inesperada ' . $e->getMessage());
    }
}

$realmonitor = 'rtsp://admin:secret%23x@80.28.208.122:556/cam/realmonitor?channel=13&subtype=0';
$parsed = CameraConnectionUrl::parse($realmonitor);
same('realmonitor → tipo RTSP', CameraConnectionUrl::KIND_RTSP, $parsed['kind']);
same('realmonitor → host', '80.28.208.122', $parsed['host']);
same('realmonitor → puerto', 556, $parsed['port']);
same('realmonitor → credenciales detectadas', true, $parsed['has_credentials']);

$chid = CameraConnectionUrl::parse('rtsp://u:p@10.0.0.5:554/chID=1&streamType=main');
same('chID → RTSP', CameraConnectionUrl::KIND_RTSP, $chid['kind']);
same('chID → host', '10.0.0.5', $chid['host']);

$http = CameraConnectionUrl::parse('http://127.0.0.1:8111/camaraip/stream?camera=esp32-oficina');
same('HTTP → MJPEG', CameraConnectionUrl::KIND_HTTP_MJPEG, $http['kind']);

$https = CameraConnectionUrl::parse('https://example.com/live.mjpg');
same('HTTPS → MJPEG', CameraConnectionUrl::KIND_HTTP_MJPEG, $https['kind']);

rejects('rechaza file:', 'file:///etc/passwd');
rejects('rechaza pipe:', 'pipe:1');
rejects('rechaza concat:', 'concat:http://a|http://b');
rejects('rechaza sin host', 'rtsp:///cam');
rejects('rechaza espacios', 'rtsp://host/a b');
rejects('rechaza caracteres de control', "rtsp://host/cam\n");
rejects('rechaza vacío', '');
rejects('rechaza puerto fuera de rango', 'rtsp://host:70000/x');

$masked = CameraConnectionUrl::masked($realmonitor);
same('enmascarado sin usuario', false, str_contains($masked, 'admin'));
same('enmascarado sin clave', false, str_contains($masked, 'secret'));
same('enmascarado conserva host', true, str_contains($masked, '80.28.208.122'));
same('enmascarado conserva canal', true, str_contains($masked, 'channel=13'));
same('enmascarado sin credenciales', true, str_contains($masked, '***:***@'));

$built = CameraConnectionUrl::realmonitor('80.28.208.122', 556, 'admin', 'FakePass#7', 13, 0);
same('realmonitor codifica # como %23', true, str_contains($built, 'FakePass%237'));
same('realmonitor no deja # crudo', false, str_contains($built, 'FakePass#7'));
same('realmonitor canal 13', true, str_contains($built, 'channel=13'));
same('realmonitor subtipo 0', true, str_contains($built, 'subtype=0'));
same('realmonitor puerto 556', true, str_contains($built, ':556/'));
// La URL construida debe ser válida para el parser.
$ok = true;
try {
    CameraConnectionUrl::parse($built);
} catch (Throwable $e) {
    $ok = false;
}
same('realmonitor construida es válida', true, $ok);

// F141.1 — clonar la conexión cambiando solo el canal.
$ch14 = CameraConnectionUrl::withChannel($realmonitor, 14);
same('withChannel cambia el canal', true, str_contains($ch14, 'channel=14'));
same('withChannel no deja el anterior', false, str_contains($ch14, 'channel=13'));
same('withChannel conserva credenciales', true, str_contains($ch14, 'admin:secret%23x@'));
same('withChannel conserva host y puerto', true, str_contains($ch14, '80.28.208.122:556'));
same('withChannel conserva subtipo', true, str_contains($ch14, 'subtype=0'));
same('withChannel conserva el resto', false, str_contains($ch14, 'channel=141'));
same('withChannel es reversible', $realmonitor, CameraConnectionUrl::withChannel($ch14, 13));

$rejectsWithChannel = static function (string $name, string $url, int $channel): void {
    try {
        CameraConnectionUrl::withChannel($url, $channel);
        fail($name, 'no lanzó excepción');
    } catch (UnprocessableException $e) {
        pass($name);
    } catch (Throwable $e) {
        fail($name, 'excepción inesperada ' . $e->getMessage());
    }
};
$rejectsWithChannel('withChannel rechaza canal 0', $realmonitor, 0);
$rejectsWithChannel('withChannel rechaza canal 256', $realmonitor, 256);
$rejectsWithChannel('withChannel exige channel=N', 'rtsp://host/cam', 3);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);

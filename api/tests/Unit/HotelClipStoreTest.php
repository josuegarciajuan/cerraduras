<?php
declare(strict_types=1);

/**
 * F193 — almacén de clips: local y remoto (RF-771, RF-772, RF-776).
 *
 * El remoto se prueba con un `ssh` falso al principio del PATH que implementa
 * el protocolo del gate. Así se cubren la construcción de comandos, el parseo
 * de respuestas, la verificación de sha256/tamaño y la lectura de rangos sin
 * depender del nodo real.
 *
 *   php tests/Unit/HotelClipStoreTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\HotelCameras\HotelClipSshClient;
use App\Domain\HotelCameras\LocalClipStore;
use App\Domain\HotelCameras\RemoteClipStore;

$passed = 0;
$failed = 0;
function check(bool $ok, string $msg, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  ✅ {$msg}\n";
    } else {
        $failed++;
        echo "  ❌ {$msg}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

echo "F193 · HotelClipStore\n";

$tmp = sys_get_temp_dir() . '/hcs-test-' . getmypid();
@mkdir($tmp . '/bin', 0700, true);
@mkdir($tmp . '/data/hotel-cameras', 0755, true);
$fixture = $tmp . '/fixture.mp4';
file_put_contents($fixture, random_bytes(5000));
$key = $tmp . '/key';
file_put_contents($key, "fake-key\n");

// ---------------------------------------------------------------- local store
$localPath = $tmp . '/data/hotel-cameras/clip-local.mp4';
copy($fixture, $localPath);
$clipLocal = ['id' => 10, 'camera_code' => 'cam1', 'requested_at' => '2026-12-01', 'file_path' => 'data/hotel-cameras/clip-local.mp4'];

$local = new LocalClipStore($tmp);
check($local->mode() === 'local', 'modo local');
$put = $local->put($localPath, $clipLocal);
check($put !== null && $put['bytes'] === 5000, 'local: put devuelve tamaño');
check($put['sha256'] === hash_file('sha256', $fixture), 'local: put devuelve sha correcto');
$stat = $local->stat($clipLocal);
check($stat !== null && $stat['bytes'] === 5000, 'local: stat');
$range = $local->readRange($clipLocal, 100, 200);
check($range !== null && strlen($range) === 200, 'local: readRange longitud');
check($range === substr(file_get_contents($fixture), 100, 200), 'local: readRange contenido');
check($local->delete($clipLocal) === true && !is_file($localPath), 'local: delete');
check($local->stat($clipLocal) === null, 'local: stat tras borrar → null');

// -------------------------------------------------------------- remoto (fake)
$fake = <<<'SH'
#!/bin/bash
cmd="${@: -1}"
case "$cmd" in
  ping) if [ "${FAKE_SLOW:-0}" = "1" ]; then sleep 5; fi; echo "OK test" ;;
  df) echo "OK 1000000 2000000" ;;
  put\ *)
    tmp=$(mktemp); cat > "$tmp"
    sha=$(sha256sum -b "$tmp" | awk '{print $1}')
    b=$(stat -c '%s' "$tmp")
    if [ "${FAKE_BAD_SHA:-0}" = "1" ]; then sha=$(printf 'b%.0s' $(seq 1 64)); fi
    if [ "${FAKE_SLOW:-0}" = "1" ]; then sleep 5; fi
    echo "OK $sha $b"; rm -f "$tmp" ;;
  stat\ *) echo "OK 5000 $(sha256sum -b "$FAKE_FIXTURE" | awk '{print $1}') ORIGINAL" ;;
  read\ *)
    set -- $cmd
    dd if="$FAKE_FIXTURE" bs=1 skip="$5" count="$6" status=none ;;
  delete\ *) echo "OK deleted" ;;
  list|list\ *) printf 'cam1/2026-12-01/1.mp4 5000\n' ;;
  *) echo "ERR unknown" ; exit 1 ;;
esac
SH;
file_put_contents($tmp . '/bin/ssh', $fake);
chmod($tmp . '/bin/ssh', 0755);

$shot = static function (array $env): void {
    foreach ($env as $k => $v) {
        putenv($k . '=' . $v);
    }
};
$shot([
    'FAKE_FIXTURE' => $fixture,
    'FAKE_BAD_SHA' => '0',
    'FAKE_SLOW' => '0',
    'PATH' => $tmp . '/bin:' . getenv('PATH'),
]);

$client = new HotelClipSshClient('100.0.0.1', 2222, 'hotelclips', $key, $tmp . '/known_hosts', 2, 10, $tmp . '/ctl');
$remote = new RemoteClipStore($client, 'mail', 'remote');
$clip = ['id' => 77, 'camera_code' => 'cam1', 'requested_at' => '2026-12-01 08:00:00'];

check($client->ping(), 'remoto: ping');
$rput = $remote->put($fixture, $clip);
check($rput !== null && $rput['bytes'] === 5000, 'remoto: put verificado');
check($rput['path'] === 'cam1/2026-12-01/77.mp4', 'remoto: ruta remota');
$rstat = $remote->stat($clip);
check($rstat !== null && $rstat['bytes'] === 5000 && $rstat['state'] === 'ORIGINAL', 'remoto: stat');
$rrange = $remote->readRange($clip, 1000, 300);
check($rrange !== null && strlen($rrange) === 300, 'remoto: readRange longitud');
check($rrange === substr(file_get_contents($fixture), 1000, 300), 'remoto: readRange contenido');
check($remote->df() === ['free_bytes' => 1000000, 'total_bytes' => 2000000], 'remoto: df');
$inv = $remote->inventory();
check(is_array($inv) && ($inv['cam1/2026-12-01/1.mp4'] ?? null) === 5000, 'remoto: inventario');

// sha distinto del almacén → la subida se rechaza (nunca se borra local)
$shot(['FAKE_BAD_SHA' => '1']);
check($remote->put($fixture, $clip) === null, 'remoto: sha distinto rechazado');
$shot(['FAKE_BAD_SHA' => '0']);

check($remote->delete($clip) === true, 'remoto: delete');

// El nodo caído no cuelga: el timeout devuelve null.
$shot(['FAKE_SLOW' => '1']);
$t0 = microtime(true);
$slowClient = new HotelClipSshClient('100.0.0.1', 2222, 'hotelclips', $key, $tmp . '/known_hosts', 2, 1, $tmp . '/ctl2');
$out = $slowClient->run('ping', null, 1);
$elapsed = microtime(true) - $t0;
check($out === null, 'remoto: timeout devuelve null');
check($elapsed < 4.0, 'remoto: el timeout no cuelga (' . round($elapsed, 1) . ' s)');
$shot(['FAKE_SLOW' => '0']);

// Sin clave configurada falla cerrado.
$noKey = new HotelClipSshClient('100.0.0.1', 2222, 'hotelclips', $tmp . '/nope', $tmp . '/known_hosts', 1, 1);
check($noKey->run('ping') === null, 'remoto: sin clave falla cerrado');

// Limpieza
array_map('unlink', glob($tmp . '/data/hotel-cameras/*') ?: []);
@rmdir($tmp . '/data/hotel-cameras');
@rmdir($tmp . '/data');
@unlink($tmp . '/bin/ssh');
@rmdir($tmp . '/bin');
@unlink($fixture);
@unlink($key);

echo "\n{$passed} ok, {$failed} fallos\n";
exit($failed === 0 ? 0 : 1);

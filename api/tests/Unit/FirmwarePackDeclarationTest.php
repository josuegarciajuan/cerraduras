<?php declare(strict_types=1);

/**
 * FirmwarePackDeclarationTest — F144/RF-525…RF-530.
 *
 * Contrato del pack grabado en el firmware: macro obligatoria, SSID del portal,
 * anuncio/heartbeat, validación del código y protección de la reclamación.
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\FactoryDevices\FactoryDevice;
use App\Domain\FactoryDevices\FactoryDeviceRepositoryInterface;
use App\Domain\FactoryDevices\FactoryDeviceService;
use App\Domain\FactoryDevices\InstallationPack;
use App\Support\Errors\BadRequestException;
use App\Support\Errors\ConflictException;

$passed = 0;
$failed = 0;
function checkPack(bool $condition, string $message): void
{
    global $passed, $failed;
    $condition ? $passed++ : $failed++;
    echo ($condition ? 'PASS ' : 'FAIL ') . $message . "\n";
}

$root = dirname(__DIR__, 3);
$cerradura = (string) file_get_contents($root . '/firmware/esp-cerradura/esp-cerradura.ino');
$iman = (string) file_get_contents($root . '/firmware/esp-iman/esp-iman.ino');
$flash = (string) file_get_contents($root . '/firmware/flash-variant.sh');
$migration = (string) file_get_contents($root . '/api/migrations/0161_firmware_declared_pack.sql');
$controller = (string) file_get_contents($root . '/api/src/Http/Controllers/FactoryDeviceController.php');
$heartbeat = (string) file_get_contents($root . '/api/public/index.php');

// ── Validación del código ────────────────────────────────────────────────
checkPack(InstallationPack::normalize('hotel1') === 'HOTEL1', 'normaliza a mayúsculas');
checkPack(InstallationPack::normalize(' hotel_2 ') === 'HOTEL_2', 'recorta y conserva _');
checkPack(InstallationPack::normalize(null) === null, 'null se conserva');
checkPack(InstallationPack::normalize('  ') === null, 'vacío se normaliza a null');
checkPack(InstallationPack::isValid('HOTEL1'), 'HOTEL1 válido');
checkPack(InstallationPack::isValid('A_B_9'), 'A_B_9 válido');
checkPack(!InstallationPack::isValid('hotel 1'), 'espacio inválido');
checkPack(!InstallationPack::isValid('HOTEL-1'), 'guion inválido');
checkPack(!InstallationPack::isValid(str_repeat('A', 33)), 'más de 32 inválido');
try {
    InstallationPack::normalize('HOTEL-1');
    checkPack(false, 'normalize lanza con código inválido');
} catch (BadRequestException $e) {
    checkPack(true, 'normalize lanza con código inválido');
}

// ── Firmware: macro obligatoria y AP ─────────────────────────────────────
foreach (['CERRADURA' => $cerradura, 'IMAN' => $iman] as $variant => $src) {
    checkPack(str_contains($src, '#ifndef INSTALLATION_PACK'), "$variant exige INSTALLATION_PACK");
    checkPack(str_contains($src, '#error "INSTALLATION_PACK is required'), "$variant falla sin pack");
    checkPack(str_contains($src, 'String provisioningApName()'), "$variant define el nombre del AP");
    checkPack(str_contains($src, '"Cerraduras-" + String(INSTALLATION_PACK) + "-" + chipId()'), "$variant compone AP con pack y chip");
    checkPack(str_contains($src, 'ssid.substring(0, 32)'), "$variant recorta el SSID");
    checkPack(str_contains($src, 'String apSsid = provisioningApName();'), "$variant usa el helper en el portal");
    checkPack(!str_contains($src, '"Cerraduras-Setup-" + chipId()'), "$variant ya no usa el SSID fijo");
    checkPack(str_contains($src, '\\"declared_pack\\":\\"" INSTALLATION_PACK'), "$variant anuncia declared_pack");
    checkPack(str_contains($src, '\\"installation_pack\\":\\"" INSTALLATION_PACK'), "$variant envía installation_pack en heartbeat");
}
checkPack(str_contains($cerradura, '#define OTA_FW_VERSION               "2.9-ota-r2"'), 'CERRADURA 2.9-ota-r2');
checkPack(str_contains($iman, '#define IMAN_VERSION                 "2.7-ota"'), 'IMAN 2.7-ota');

// Copias canónicas idénticas.
checkPack(hash_file('sha256', $root . '/firmware/esp-cerradura/esp-cerradura.ino')
    === hash_file('sha256', $root . '/docs/esp32-qr-reader/esp-cerradura.ino'), 'copia canónica CERRADURA idéntica');
checkPack(hash_file('sha256', $root . '/firmware/esp-iman/esp-iman.ino')
    === hash_file('sha256', $root . '/docs/esp32-qr-reader/esp-iman.ino'), 'copia canónica IMAN idéntica');

// ── Herramienta de flasheo ───────────────────────────────────────────────
checkPack(str_contains($flash, '--pack=...'), 'flash-variant documenta --pack');
checkPack(str_contains($flash, '--pack es obligatorio'), 'flash-variant exige --pack');
checkPack(str_contains($flash, 'compiler.cpp.extra_flags=-DINSTALLATION_PACK'), 'flash-variant inyecta la macro');
checkPack(str_contains($flash, 'declared_pack\":\"$PACK'), 'flash-variant verifica el pack en el binario');

// ── Persistencia y contrato ──────────────────────────────────────────────
foreach (['declared_pack_code', 'declared_variant', 'declared_firmware_version', 'declared_at'] as $column) {
    checkPack(str_contains($migration, $column), "migración añade $column");
}
checkPack(str_contains($controller, 'confirm_pack_mismatch'), 'claim acepta confirmación explícita');
checkPack(str_contains($heartbeat, "'installation_pack' => \$installationPack"), 'heartbeat devuelve installation_pack');
checkPack(str_contains($heartbeat, "\$meta['installation_pack'] = \$installationPack"), 'heartbeat persiste installation_pack');

// ── Servicio: anuncio y reclamación ──────────────────────────────────────
final class PackRepoStub implements FactoryDeviceRepositoryInterface
{
    public bool $claimCalled = false;
    public ?string $lastPack = null;
    public ?string $deviceDeclaredPack = null;
    public int $packCalls = 0;
    public string $assignedCode = 'HOTEL1';

    private function device(): FactoryDevice
    {
        return new FactoryDevice(
            7, '4423d19fc114', FactoryDevice::STATUS_PENDING, 'now', 'now',
            null, null, 'now', 'now', null,
            $this->deviceDeclaredPack, 'CERRADURA', '2.9-ota-r2', 'now'
        );
    }

    public function findById(int $id): ?FactoryDevice { return $this->device(); }
    public function findByChipId(string $chipId): ?FactoryDevice { return $this->device(); }
    public function findClaimedById(int $id): ?FactoryDevice { return $this->device(); }
    public function announce(string $chipId, string $enrollmentHash, ?string $declaredPack = null, ?string $declaredVariant = null, ?string $declaredVersion = null): array
    {
        $this->lastPack = $declaredPack;
        return [$this->device(), true];
    }
    public function claimAndAudit(int $id, string $actor, ?int $actorClientId = null, ?string $label = null, ?int $packId = null, ?string $subtype = null): ?FactoryDevice
    {
        $this->claimCalled = true;
        return $this->device();
    }
    public function list(string $status): array { return []; }
    public function packCodeById(int $packId): ?string { $this->packCalls++; return $this->assignedCode; }
}

$key = str_repeat('b', 48);
$repo = new PackRepoStub();
$service = new FactoryDeviceService($repo);
$service->announce('4423d19fc114', $key, 'hotel1', 'cerradura', '2.9-ota-r2');
checkPack($repo->lastPack === 'HOTEL1', 'announce normaliza y guarda el pack declarado');

$repo = new PackRepoStub();
$repo->deviceDeclaredPack = 'HOTEL1';
$repo->assignedCode = 'HOTEL2';
$service = new FactoryDeviceService($repo);
try {
    $service->claim(7, 'tester', null, null, 978, 'CERRADURA');
    checkPack(false, 'claim con pack distinto exige confirmación');
} catch (ConflictException $e) {
    checkPack($e->errorCode() === 'declared_pack_mismatch', 'claim con pack distinto exige confirmación');
    checkPack($e->errorDetails()['declared_pack'] === 'HOTEL1', 'el conflicto publica el pack declarado');
    checkPack(!$repo->claimCalled, 'no se reclama sin confirmación');
}

$repo = new PackRepoStub();
$repo->deviceDeclaredPack = 'HOTEL1';
$repo->assignedCode = 'HOTEL2';
$service = new FactoryDeviceService($repo);
$service->claim(7, 'tester', null, null, 978, 'CERRADURA', true);
checkPack($repo->claimCalled, 'confirm_pack_mismatch permite reclamar');

$repo = new PackRepoStub();
$repo->deviceDeclaredPack = 'HOTEL1';
$repo->assignedCode = 'HOTEL1';
$service = new FactoryDeviceService($repo);
$service->claim(7, 'tester', null, null, 977, 'CERRADURA');
checkPack($repo->claimCalled && $repo->packCalls === 1, 'pack coincidente reclama sin fricción');

$repo = new PackRepoStub();
$repo->deviceDeclaredPack = null;
$service = new FactoryDeviceService($repo);
$service->claim(7, 'tester', null, null, 977, 'CERRADURA');
checkPack($repo->claimCalled && $repo->packCalls === 0, 'firmware antiguo sin pack sigue reclamando');

exit($failed === 0 ? 0 : 1);

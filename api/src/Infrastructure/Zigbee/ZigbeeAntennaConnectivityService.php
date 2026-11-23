<?php
declare(strict_types=1);

namespace App\Infrastructure\Zigbee;

use App\Domain\Zigbee\ZigbeeAntenna;
use App\Domain\Zigbee\ZigbeeAntennaConnectivity;
use Throwable;

/**
 * ZigbeeAntennaConnectivityService — F150.
 *
 * Reúne los ficheros que ya escribe la ingesta (estado del ingress y estado de
 * `bridge/state` de Zigbee2MQTT) y la actividad de la unidad systemd, y delega
 * la decisión en la política pura ZigbeeAntennaConnectivity.
 *
 * No abre MQTT, no sondea dispositivos y no escribe en la base de datos. Si el
 * fichero de bridge no existe se usa el bloque `bridge` del estado del ingress,
 * de modo que un despliegue sin reiniciar la ingesta sigue funcionando.
 */
final class ZigbeeAntennaConnectivityService
{
    private string $apiDir;
    private ZigbeeAntennaConnectivity $policy;
    /** @var callable(string):?bool|null */
    private $unitActive;
    /** @var array<string,array<string,mixed>> */
    private array $cache = [];

    /** @param callable(string):?bool|null $unitActive */
    public function __construct(
        ?string $apiDir = null,
        ?ZigbeeAntennaConnectivity $policy = null,
        ?callable $unitActive = null
    ) {
        $this->apiDir = rtrim($apiDir ?? dirname(__DIR__, 3), '/');
        $this->policy = $policy ?? new ZigbeeAntennaConnectivity();
        $this->unitActive = $unitActive;
    }

    /** @return array<string,mixed> */
    public function forAntenna(ZigbeeAntenna $antenna): array
    {
        $key = $antenna->pipelineProfile !== '' ? strtolower($antenna->pipelineProfile) : (string) $antenna->id;
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $ingress = $this->readJson($antenna->ingressStatusFile);
        $bridge = $this->readJson(self::bridgeFileFor($antenna->ingressStatusFile));
        if ($bridge === null && is_array($ingress['bridge'] ?? null)) {
            $bridge = $ingress['bridge'];
        }
        $resolved = $this->policy->evaluate([
            'enabled' => $antenna->enabled,
            'ingress_unit_active' => $this->unitActiveFor($antenna->ingressUnit),
            'ingress' => $ingress,
            'bridge' => $bridge,
            'expected_coordinator' => $antenna->coordinatorIeee,
        ]);
        $this->cache[$key] = $resolved;
        return $resolved;
    }

    public function isOnline(ZigbeeAntenna $antenna): bool
    {
        return (bool) ($this->forAntenna($antenna)['online'] ?? false);
    }

    /**
     * Fichero de estado de Zigbee2MQTT derivado del estado del ingress.
     * `run/zigbee-ingress-status-dev.json` → `run/zigbee-bridge-status-dev.json`.
     */
    public static function bridgeFileFor(string $ingressStatusFile): string
    {
        $path = trim($ingressStatusFile);
        if ($path === '') {
            return '';
        }
        $replaced = preg_replace('/zigbee-ingress-status/', 'zigbee-bridge-status', $path);
        return is_string($replaced) ? $replaced : $path;
    }

    /**
     * Fichero JSONL de eventos de bridge derivado del estado del ingress.
     * `run/zigbee-ingress-status-dev.json` → `run/zigbee-bridge-events-dev.jsonl`.
     */
    public static function eventsFileFor(string $ingressStatusFile): string
    {
        $path = trim($ingressStatusFile);
        if ($path === '') {
            return '';
        }
        $replaced = preg_replace(
            '/zigbee-ingress-status(.*)\.json$/',
            'zigbee-bridge-events$1.jsonl',
            $path
        );
        return is_string($replaced) ? $replaced : $path . '.events.jsonl';
    }

    /** @return array<string,mixed>|null */
    private function readJson(string $path): ?array
    {
        if (trim($path) === '') {
            return null;
        }
        $absolute = $this->absolute($path);
        if (!is_file($absolute)) {
            return null;
        }
        $raw = @file_get_contents($absolute);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    private function absolute(string $path): string
    {
        if ($path === '') {
            return $path;
        }
        return $path[0] === '/' ? $path : $this->apiDir . '/' . ltrim($path, '/');
    }

    private function unitActiveFor(string $unit): ?bool
    {
        $unit = trim($unit);
        if ($unit === '') {
            return null;
        }
        if ($this->unitActive !== null) {
            try {
                return ($this->unitActive)($unit);
            } catch (Throwable) {
                return null;
            }
        }
        if (!function_exists('exec')) {
            return null;
        }
        $output = [];
        $code = 0;
        @exec('systemctl is-active --quiet ' . escapeshellarg($unit) . ' 2>/dev/null', $output, $code);
        // 127 (systemctl ausente) y 4 (unidad desconocida) no son "parada".
        if ($code === 127 || $code === 4) {
            return null;
        }
        return $code === 0;
    }
}

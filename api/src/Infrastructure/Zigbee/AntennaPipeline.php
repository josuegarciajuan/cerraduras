<?php
declare(strict_types=1);

namespace App\Infrastructure\Zigbee;

use App\Domain\Zigbee\ZigbeeAntenna;
use App\Domain\Zigbee\ZigbeeAntennaRepository;

/**
 * AntennaPipeline — F147.
 *
 * Materializa una antena en el host local:
 *   - escribe `/etc/cerraduras/zigbee-antennas.json` (registro runtime)
 *   - crea el mapa vacío si no existe
 *   - para antenas nuevas escribe `/etc/cerraduras/antennas/<perfil>.env`
 *     e instala/arranca las unidades plantilla `...@<perfil>`.
 *
 * Las antenas existentes (`prod`/`dev`) solo actualizan el registro runtime:
 * sus unidades y ficheros no se tocan.
 */
final class AntennaPipeline
{
    private ZigbeeAntennaRepository $antennas;
    private AntennaRuntimeConfig $runtime;
    private string $apiDir;
    private string $systemdDir;

    public function __construct(
        ZigbeeAntennaRepository $antennas,
        ?AntennaRuntimeConfig $runtime = null,
        ?string $apiDir = null,
        ?string $systemdDir = null
    ) {
        $this->antennas = $antennas;
        $this->runtime = $runtime ?? new AntennaRuntimeConfig();
        $this->apiDir = rtrim($apiDir ?? dirname(__DIR__, 3), '/');
        $this->systemdDir = $systemdDir ?? '/etc/systemd/system';
    }

    /**
     * @return array{runtime_path:string,backup:?string,profiles:int}
     */
    public function syncRuntime(): array
    {
        $document = AntennaRuntimeConfig::build($this->antennas->findAll());
        $backup = $this->runtime->write($document);
        return [
            'runtime_path' => $this->runtime->path(),
            'backup' => $backup,
            'profiles' => count($document['antennas'] ?? []),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function apply(ZigbeeAntenna $antenna, bool $start = true): array
    {
        $steps = [];
        $mapPath = $this->absolute($antenna->mapFile);
        if (!is_file($mapPath)) {
            $dir = dirname($mapPath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0700, true);
            }
            file_put_contents($mapPath, json_encode(['version' => 2, 'devices' => new \stdClass()], JSON_PRETTY_PRINT) . "\n");
            @chmod($mapPath, 0640);
            $steps[] = 'map_created';
        }

        $document = AntennaRuntimeConfig::build($this->antennas->findAll());
        $backup = $this->runtime->write($document);
        $steps[] = 'runtime_written';
        if ($backup !== null) {
            $steps[] = 'runtime_backup';
        }

        $isTemplate = str_contains($antenna->ingressUnit, '@') || str_contains($antenna->spoolUnit, '@');
        if ($isTemplate) {
            $envPath = $this->writeEnv($antenna);
            $steps[] = 'env_written';
            $this->installTemplateUnits();
            $steps[] = 'units_installed';
            if ($start) {
                $this->systemctl('enable --now ' . escapeshellarg($antenna->ingressUnit) . ' ' . escapeshellarg($antenna->spoolUnit));
                $steps[] = 'units_started';
            }
            return [
                'applied' => true,
                'template' => true,
                'env_path' => $envPath,
                'runtime_path' => $this->runtime->path(),
                'steps' => $steps,
            ];
        }

        $active = $this->isActive($antenna->ingressUnit) && $this->isActive($antenna->spoolUnit);
        return [
            'applied' => true,
            'template' => false,
            'legacy_units_active' => $active,
            'runtime_path' => $this->runtime->path(),
            'steps' => $steps,
        ];
    }

    public function writeEnv(ZigbeeAntenna $antenna): string
    {
        $dir = '/etc/cerraduras/antennas';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $profile = $antenna->pipelineProfile;
        $path = $dir . '/' . $profile . '.env';
        $lines = [
            'ZIGBEE_INGRESS_ENABLED=true',
            'ZIGBEE_SPOOL_ENABLED=true',
            'ZIGBEE_MQTT_HOST=' . $antenna->mqttHost,
            'ZIGBEE_MQTT_PORT=' . $antenna->mqttPort,
            'ZIGBEE_MQTT_TOPIC_PREFIX=' . $antenna->topicPrefix,
            'ZIGBEE_MQTT_CLIENT_ID=cerraduras-zigbee-ingress-' . $profile,
            'ZIGBEE_MQTT_USERNAME=' . $antenna->mqttUsername,
            'ZIGBEE_MQTT_PASSWORD_FILE=' . $this->absolute($antenna->passwordFile),
            'ZIGBEE_MQTT_MAP_FILE=' . $this->absolute($antenna->mapFile),
            'ZIGBEE_SPOOL_DIR=' . $this->absolute($antenna->spoolDir),
            'ZIGBEE_INGRESS_STATUS_FILE=' . $this->absolute($antenna->ingressStatusFile),
            'ZIGBEE_SPOOL_STATUS_FILE=' . $this->absolute($antenna->spoolStatusFile),
        ];
        file_put_contents($path, implode("\n", $lines) . "\n");
        @chmod($path, 0600);
        return $path;
    }

    private function installTemplateUnits(): void
    {
        $templates = [
            'cerraduras-zigbee-ingress@.service',
            'cerraduras-zigbee-spool@.service',
        ];
        $changed = false;
        foreach ($templates as $name) {
            $target = $this->systemdDir . '/' . $name;
            if (is_file($target)) {
                continue;
            }
            $source = $this->apiDir . '/../docs/systemd/' . $name;
            if (!is_file($source)) {
                continue;
            }
            if (@copy($source, $target)) {
                @chmod($target, 0644);
                $changed = true;
            }
        }
        if ($changed) {
            $this->systemctl('daemon-reload');
        }
    }

    private function isActive(string $unit): bool
    {
        if ($unit === '' || preg_match('/^cerraduras-[a-z0-9@._-]+$/', $unit) !== 1) {
            return false;
        }
        $out = [];
        $code = 1;
        @exec('systemctl is-active --quiet ' . escapeshellarg($unit) . ' 2>/dev/null', $out, $code);
        return $code === 0;
    }

    private function systemctl(string $args): void
    {
        @exec('systemctl ' . $args . ' 2>/dev/null', $out, $code);
    }

    private function absolute(string $path): string
    {
        if ($path === '') {
            return $path;
        }
        return $path[0] === '/' ? $path : $this->apiDir . '/' . ltrim($path, '/');
    }
}

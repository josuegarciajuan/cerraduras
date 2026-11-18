<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

/**
 * ZigbeeAntenna — F147.
 *
 * Un coordinador + su broker + su pipeline de ingesta. El `code` es el nombre
 * interno; `external_name` lo escribe el operador. `pipeline_profile` es la
 * clave técnica que usan `devices.meta_json.mqtt_profile` y el runtime; las dos
 * antenas existentes conservan `prod` y `dev` para no romper contratos.
 */
final class ZigbeeAntenna
{
    public int $id;
    public string $code;
    public string $externalName;
    public ?string $description;
    public int $serverId;
    public ?string $serverName;
    public bool $enabled;
    public string $pipelineProfile;
    public string $topicPrefix;
    public string $mqttHost;
    public int $mqttPort;
    public string $mqttUsername;
    public string $passwordFile;
    public string $mapFile;
    public string $spoolDir;
    public string $ingressStatusFile;
    public string $spoolStatusFile;
    public string $ingressUnit;
    public string $spoolUnit;
    public ?string $coordinatorIeee;
    public ?int $channel;
    public ?int $panId;
    public ?string $z2mVersion;
    public string $probeState;
    public ?string $lastProbeAt;
    public ?string $lastProbeError;
    public ?string $configAppliedAt;
    public ?string $notes;
    public string $createdAt;
    public string $updatedAt;

    /** @param array<string,mixed> $row */
    public function __construct(array $row)
    {
        $this->id                = (int) ($row['id'] ?? 0);
        $this->code              = (string) ($row['code'] ?? '');
        $this->externalName      = (string) ($row['external_name'] ?? '');
        $this->description       = isset($row['description']) ? (string) $row['description'] : null;
        $this->serverId          = (int) ($row['server_id'] ?? 0);
        $this->serverName        = isset($row['server_name']) && $row['server_name'] !== null
            ? (string) $row['server_name'] : null;
        $this->enabled           = (bool) ($row['enabled'] ?? true);
        $this->pipelineProfile   = (string) ($row['pipeline_profile'] ?? '');
        $this->topicPrefix       = (string) ($row['topic_prefix'] ?? 'zigbee2mqtt');
        $this->mqttHost          = (string) ($row['mqtt_host'] ?? '127.0.0.1');
        $this->mqttPort          = (int) ($row['mqtt_port'] ?? 1883);
        $this->mqttUsername      = (string) ($row['mqtt_username'] ?? '');
        $this->passwordFile      = (string) ($row['password_file'] ?? '');
        $this->mapFile           = (string) ($row['map_file'] ?? '');
        $this->spoolDir          = (string) ($row['spool_dir'] ?? '');
        $this->ingressStatusFile = (string) ($row['ingress_status_file'] ?? '');
        $this->spoolStatusFile   = (string) ($row['spool_status_file'] ?? '');
        $this->ingressUnit       = (string) ($row['ingress_unit'] ?? '');
        $this->spoolUnit         = (string) ($row['spool_unit'] ?? '');
        $this->coordinatorIeee   = isset($row['coordinator_ieee']) && $row['coordinator_ieee'] !== null
            ? (string) $row['coordinator_ieee'] : null;
        $this->channel           = isset($row['channel']) && $row['channel'] !== null ? (int) $row['channel'] : null;
        $this->panId             = isset($row['pan_id']) && $row['pan_id'] !== null ? (int) $row['pan_id'] : null;
        $this->z2mVersion        = isset($row['z2m_version']) ? (string) $row['z2m_version'] : null;
        $this->probeState        = (string) ($row['probe_state'] ?? 'unknown');
        $this->lastProbeAt       = isset($row['last_probe_at']) ? (string) $row['last_probe_at'] : null;
        $this->lastProbeError    = isset($row['last_probe_error']) ? (string) $row['last_probe_error'] : null;
        $this->configAppliedAt   = isset($row['config_applied_at']) ? (string) $row['config_applied_at'] : null;
        $this->notes             = isset($row['notes']) ? (string) $row['notes'] : null;
        $this->createdAt         = (string) ($row['created_at'] ?? '');
        $this->updatedAt         = (string) ($row['updated_at'] ?? '');
    }

    /**
     * Perfil runtime sin overrides: `prod` usa el `.env` global.
     */
    public function isDefaultProfile(): bool
    {
        $p = strtolower(trim($this->pipelineProfile));
        return $p === '' || $p === 'prod' || $p === 'default';
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id'                  => $this->id,
            'code'                => $this->code,
            'pipeline_profile'    => $this->pipelineProfile,
            'external_name'       => $this->externalName,
            'description'         => $this->description,
            'server_id'           => $this->serverId,
            'server_name'         => $this->serverName,
            'enabled'             => $this->enabled,
            'pipeline_profile'    => $this->pipelineProfile,
            'topic_prefix'        => $this->topicPrefix,
            'mqtt_host'           => $this->mqttHost,
            'mqtt_port'           => $this->mqttPort,
            'mqtt_username'       => $this->mqttUsername,
            'password_file'       => $this->passwordFile,
            'map_file'            => $this->mapFile,
            'spool_dir'           => $this->spoolDir,
            'ingress_status_file' => $this->ingressStatusFile,
            'spool_status_file'   => $this->spoolStatusFile,
            'ingress_unit'        => $this->ingressUnit,
            'spool_unit'          => $this->spoolUnit,
            'coordinator_ieee'    => $this->coordinatorIeee,
            'channel'             => $this->channel,
            'pan_id'              => $this->panId,
            'z2m_version'         => $this->z2mVersion,
            'probe_state'         => $this->probeState,
            'last_probe_at'       => $this->lastProbeAt,
            'last_probe_error'    => $this->lastProbeError,
            'config_applied_at'   => $this->configAppliedAt,
            'notes'               => $this->notes,
            'created_at'          => $this->createdAt,
            'updated_at'          => $this->updatedAt,
        ];
    }

    /** @return array<string,mixed> */
    public function runtimeArray(): array
    {
        return [
            'code'                => $this->code,
            'pipeline_profile'    => $this->pipelineProfile,
            'external_name'       => $this->externalName,
            'enabled'             => $this->enabled,
            'server_id'           => $this->serverId,
            'host'                => $this->mqttHost,
            'port'                => $this->mqttPort,
            'username'            => $this->mqttUsername,
            'password_file'       => $this->passwordFile,
            'topic_prefix'        => $this->topicPrefix,
            'map_file'            => $this->mapFile,
            'spool_dir'           => $this->spoolDir,
            'ingress_status_file' => $this->ingressStatusFile,
            'spool_status_file'   => $this->spoolStatusFile,
            'ingress_unit'        => $this->ingressUnit,
            'spool_unit'          => $this->spoolUnit,
        ];
    }
}

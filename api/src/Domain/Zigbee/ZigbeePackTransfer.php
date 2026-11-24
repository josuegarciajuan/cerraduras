<?php
declare(strict_types=1);

namespace App\Domain\Zigbee;

/**
 * ZigbeePackTransfer — F147.
 *
 * Estado de una transferencia de pack entre antenas. Los dispositivos se
 * guardan en `zigbee_pack_transfer_devices` y se cargan en `devices`.
 */
final class ZigbeePackTransfer
{
    public int $id;
    public int $packId;
    public ?int $fromAntennaId;
    public int $toAntennaId;
    public string $status;
    public int $attempts;
    public int $expectedCount;
    public int $adoptedCount;
    public ?string $deadlineAt;
    public bool $windowClosed;
    public bool $closeRequested;
    public string $phase;
    public ?string $pairingConfirmedAt;
    public ?string $windowOpenedAt;
    public ?string $windowClosedConfirmedAt;
    public string $startedAt;
    public ?string $finishedAt;
    public ?string $recheckAt;
    public int $recheckCount;
    public ?string $createdBy;
    public ?string $notes;
    /** @var array<string,mixed>|null */
    public ?array $result = null;
    /** @var list<array<string,mixed>> */
    public array $devices = [];

    /** @param array<string,mixed> $row */
    public function __construct(array $row)
    {
        $this->id            = (int) ($row['id'] ?? 0);
        $this->packId        = (int) ($row['pack_id'] ?? 0);
        $this->fromAntennaId = isset($row['from_antenna_id']) && $row['from_antenna_id'] !== null
            ? (int) $row['from_antenna_id'] : null;
        $this->toAntennaId   = (int) ($row['to_antenna_id'] ?? 0);
        $this->status        = (string) ($row['status'] ?? 'IN_PROGRESS');
        $this->attempts      = (int) ($row['attempts'] ?? 1);
        $this->expectedCount = (int) ($row['expected_count'] ?? 0);
        $this->adoptedCount  = (int) ($row['adopted_count'] ?? 0);
        $this->deadlineAt    = isset($row['deadline_at']) ? (string) $row['deadline_at'] : null;
        $this->windowClosed  = (bool) ($row['window_closed'] ?? false);
        $this->closeRequested = (bool) ($row['close_requested'] ?? false);
        $this->phase         = (string) ($row['phase'] ?? 'PREFLIGHT');
        $this->pairingConfirmedAt    = isset($row['pairing_confirmed_at']) && $row['pairing_confirmed_at'] !== null
            ? (string) $row['pairing_confirmed_at'] : null;
        $this->windowOpenedAt        = isset($row['window_opened_at']) && $row['window_opened_at'] !== null
            ? (string) $row['window_opened_at'] : null;
        $this->windowClosedConfirmedAt = isset($row['window_closed_confirmed_at']) && $row['window_closed_confirmed_at'] !== null
            ? (string) $row['window_closed_confirmed_at'] : null;
        if (isset($row['result_json']) && is_string($row['result_json']) && $row['result_json'] !== '') {
            $decoded = json_decode($row['result_json'], true);
            $this->result = is_array($decoded) ? $decoded : null;
        }
        $this->startedAt     = (string) ($row['started_at'] ?? '');
        $this->finishedAt    = isset($row['finished_at']) ? (string) $row['finished_at'] : null;
        $this->recheckAt     = isset($row['recheck_at']) && $row['recheck_at'] !== null
            ? (string) $row['recheck_at'] : null;
        $this->recheckCount  = (int) ($row['recheck_count'] ?? 0);
        $this->createdBy     = isset($row['created_by']) ? (string) $row['created_by'] : null;
        $this->notes         = isset($row['notes']) ? (string) $row['notes'] : null;
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['IN_PROGRESS', 'PARTIAL'], true);
    }

    public function deadlineTimestamp(): ?int
    {
        if ($this->deadlineAt === null || $this->deadlineAt === '') {
            return null;
        }
        $ts = strtotime($this->deadlineAt . ' UTC');
        return $ts === false ? null : $ts;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id'               => $this->id,
            'pack_id'          => $this->packId,
            'from_antenna_id'  => $this->fromAntennaId,
            'to_antenna_id'    => $this->toAntennaId,
            'status'           => $this->status,
            'attempts'         => $this->attempts,
            'expected_count'   => $this->expectedCount,
            'adopted_count'    => $this->adoptedCount,
            'deadline_at'      => $this->deadlineAt,
            'window_closed'    => $this->windowClosed,
            'close_requested'  => $this->closeRequested,
            'phase'            => $this->phase,
            'pairing_confirmed_at'     => $this->pairingConfirmedAt,
            'window_opened_at'         => $this->windowOpenedAt,
            'window_closed_confirmed_at' => $this->windowClosedConfirmedAt,
            'started_at'       => $this->startedAt,
            'finished_at'      => $this->finishedAt,
            'recheck_at'       => $this->recheckAt,
            'recheck_count'    => $this->recheckCount,
            'created_by'       => $this->createdBy,
            'notes'            => $this->notes,
            'result'           => $this->result,
            'devices'          => $this->devices,
        ];
    }
}

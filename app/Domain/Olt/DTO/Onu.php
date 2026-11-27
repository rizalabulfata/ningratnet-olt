<?php

namespace App\Domain\Olt\DTO;

final readonly class Onu
{
    public function __construct(
        public string $id,
        public ?string $ponPort = null,
        public ?string $sn = null,
        public ?string $mac = null,
        public ?string $name = null,
        public ?string $status = null,
        public ?float $rxPower = null,
        public ?float $txPower = null,
        public ?int $distance = null,
        public ?string $reason = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            ponPort: isset($data['pon_port']) ? (string) $data['pon_port'] : (isset($data['ponPort']) ? (string) $data['ponPort'] : null),
            sn: isset($data['sn']) ? (string) $data['sn'] : null,
            mac: isset($data['mac']) ? (string) $data['mac'] : null,
            name: isset($data['name']) ? (string) $data['name'] : null,
            status: isset($data['status']) ? (string) $data['status'] : null,
            rxPower: isset($data['rx_power']) ? (float) $data['rx_power'] : (isset($data['rxPower']) ? (float) $data['rxPower'] : null),
            txPower: isset($data['tx_power']) ? (float) $data['tx_power'] : (isset($data['txPower']) ? (float) $data['txPower'] : null),
            distance: isset($data['distance']) ? (int) $data['distance'] : null,
            reason: isset($data['reason']) ? (string) $data['reason'] : null,
        );
    }

    /**
     * @return array<string, float|int|string|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'pon_port' => $this->ponPort,
            'sn' => $this->sn,
            'mac' => $this->mac,
            'name' => $this->name,
            'status' => $this->status,
            'rx_power' => $this->rxPower,
            'tx_power' => $this->txPower,
            'distance' => $this->distance,
            'reason' => $this->reason,
        ];
    }
}

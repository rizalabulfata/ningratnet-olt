<?php

namespace App\Domain\Olt\DTO;

final readonly class OpticalInfo
{
    public function __construct(
        public ?string $onu = null,
        public ?float $rxPower = null,
        public ?float $txPower = null,
        public ?float $oltRxPower = null,
        public ?float $temperature = null,
        public ?float $voltage = null,
        public ?float $biasCurrent = null,
        public ?string $status = null,
        public ?string $reason = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            onu: isset($data['onu']) ? (string) $data['onu'] : null,
            rxPower: isset($data['rx_power']) ? (float) $data['rx_power'] : (isset($data['rxPower']) ? (float) $data['rxPower'] : null),
            txPower: isset($data['tx_power']) ? (float) $data['tx_power'] : (isset($data['txPower']) ? (float) $data['txPower'] : null),
            oltRxPower: isset($data['olt_rx_power']) ? (float) $data['olt_rx_power'] : (isset($data['oltRxPower']) ? (float) $data['oltRxPower'] : null),
            temperature: isset($data['temperature']) ? (float) $data['temperature'] : null,
            voltage: isset($data['voltage']) ? (float) $data['voltage'] : null,
            biasCurrent: isset($data['bias_current']) ? (float) $data['bias_current'] : (isset($data['biasCurrent']) ? (float) $data['biasCurrent'] : null),
            status: isset($data['status']) ? (string) $data['status'] : null,
            reason: isset($data['reason']) ? (string) $data['reason'] : null,
        );
    }

    /**
     * @return array<string, float|string|null>
     */
    public function toArray(): array
    {
        return [
            'onu' => $this->onu,
            'rx_power' => $this->rxPower,
            'tx_power' => $this->txPower,
            'olt_rx_power' => $this->oltRxPower,
            'temperature' => $this->temperature,
            'voltage' => $this->voltage,
            'bias_current' => $this->biasCurrent,
            'status' => $this->status,
            'reason' => $this->reason,
        ];
    }
}

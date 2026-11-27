<?php

namespace App\Domain\Olt\DTO;

final readonly class DeviceInfo
{
    public function __construct(
        public ?string $hostname = null,
        public ?string $vendor = null,
        public ?string $model = null,
        public ?string $version = null,
        public ?string $uptime = null,
        public ?string $serialNumber = null,
        public ?string $temperature = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            hostname: isset($data['hostname']) ? (string) $data['hostname'] : null,
            vendor: isset($data['vendor']) ? (string) $data['vendor'] : null,
            model: isset($data['model']) ? (string) $data['model'] : null,
            version: isset($data['version']) ? (string) $data['version'] : null,
            uptime: isset($data['uptime']) ? (string) $data['uptime'] : null,
            serialNumber: isset($data['serial_number']) ? (string) $data['serial_number'] : (isset($data['serialNumber']) ? (string) $data['serialNumber'] : null),
            temperature: isset($data['temperature']) ? (string) $data['temperature'] : null,
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'hostname' => $this->hostname,
            'vendor' => $this->vendor,
            'model' => $this->model,
            'version' => $this->version,
            'uptime' => $this->uptime,
            'serial_number' => $this->serialNumber,
            'temperature' => $this->temperature,
        ];
    }
}

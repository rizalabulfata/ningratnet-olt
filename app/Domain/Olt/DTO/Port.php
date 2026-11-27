<?php

namespace App\Domain\Olt\DTO;

final readonly class Port
{
    public function __construct(
        public string $name,
        public ?string $status = null,
        public ?string $adminStatus = null,
        public ?string $speed = null,
        public ?string $duplex = null,
        public ?string $vlan = null,
        public ?string $description = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) ($data['name'] ?? ''),
            status: isset($data['status']) ? (string) $data['status'] : null,
            adminStatus: isset($data['admin_status']) ? (string) $data['admin_status'] : (isset($data['adminStatus']) ? (string) $data['adminStatus'] : null),
            speed: isset($data['speed']) ? (string) $data['speed'] : null,
            duplex: isset($data['duplex']) ? (string) $data['duplex'] : null,
            vlan: isset($data['vlan']) ? (string) $data['vlan'] : null,
            description: isset($data['description']) ? (string) $data['description'] : null,
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'status' => $this->status,
            'admin_status' => $this->adminStatus,
            'speed' => $this->speed,
            'duplex' => $this->duplex,
            'vlan' => $this->vlan,
            'description' => $this->description,
        ];
    }
}

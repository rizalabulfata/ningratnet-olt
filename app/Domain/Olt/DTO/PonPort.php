<?php

namespace App\Domain\Olt\DTO;

final readonly class PonPort
{
    public function __construct(
        public string $port,
        public ?string $status = null,
        public ?int $onlineOnus = null,
        public ?int $totalOnus = null,
        public ?string $description = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            port: (string) ($data['port'] ?? ''),
            status: isset($data['status']) ? (string) $data['status'] : null,
            onlineOnus: isset($data['online_onus']) ? (int) $data['online_onus'] : (isset($data['onlineOnus']) ? (int) $data['onlineOnus'] : null),
            totalOnus: isset($data['total_onus']) ? (int) $data['total_onus'] : (isset($data['totalOnus']) ? (int) $data['totalOnus'] : null),
            description: isset($data['description']) ? (string) $data['description'] : null,
        );
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return [
            'port' => $this->port,
            'status' => $this->status,
            'online_onus' => $this->onlineOnus,
            'total_onus' => $this->totalOnus,
            'description' => $this->description,
        ];
    }
}

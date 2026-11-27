<?php

namespace App\Domain\Olt\DTO;

final readonly class Alarm
{
    public function __construct(
        public ?string $id = null,
        public ?string $severity = null,
        public ?string $source = null,
        public string $message = '',
        public ?string $occurredAt = null,
        public ?string $status = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: isset($data['id']) ? (string) $data['id'] : null,
            severity: isset($data['severity']) ? (string) $data['severity'] : null,
            source: isset($data['source']) ? (string) $data['source'] : null,
            message: (string) ($data['message'] ?? ''),
            occurredAt: isset($data['occurred_at']) ? (string) $data['occurred_at'] : (isset($data['occurredAt']) ? (string) $data['occurredAt'] : null),
            status: isset($data['status']) ? (string) $data['status'] : null,
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'severity' => $this->severity,
            'source' => $this->source,
            'message' => $this->message,
            'occurred_at' => $this->occurredAt,
            'status' => $this->status,
        ];
    }
}

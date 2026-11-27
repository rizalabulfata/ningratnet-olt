<?php

namespace App\Domain\Olt\DTO;

use App\Domain\Olt\ActionKey;

final readonly class ActionResult
{
    public function __construct(
        public ActionKey $action,
        public bool $success,
        public mixed $data = null,
        public bool $partial = false,
        public ?string $rawOutput = null,
        public ?string $error = null,
        public bool $cached = false,
        public int $ageSeconds = 0,
        public int $durationMs = 0,
    ) {}

    public function withCacheMeta(bool $cached, int $ageSeconds): self
    {
        return new self(
            action: $this->action,
            success: $this->success,
            data: $this->data,
            partial: $this->partial,
            rawOutput: $this->rawOutput,
            error: $this->error,
            cached: $cached,
            ageSeconds: $ageSeconds,
            durationMs: $this->durationMs,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $action = $data['action'] instanceof ActionKey
            ? $data['action']
            : ActionKey::from((string) $data['action']);

        return new self(
            action: $action,
            success: (bool) ($data['success'] ?? false),
            data: $data['data'] ?? null,
            partial: (bool) ($data['partial'] ?? false),
            rawOutput: isset($data['raw_output']) ? (string) $data['raw_output'] : (isset($data['rawOutput']) ? (string) $data['rawOutput'] : null),
            error: isset($data['error']) ? (string) $data['error'] : null,
            cached: (bool) ($data['cached'] ?? false),
            ageSeconds: (int) ($data['age_seconds'] ?? $data['ageSeconds'] ?? 0),
            durationMs: (int) ($data['duration_ms'] ?? $data['durationMs'] ?? 0),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'action' => $this->action->value,
            'success' => $this->success,
            'data' => $this->serializeData($this->data),
            'partial' => $this->partial,
            'raw_output' => $this->rawOutput,
            'error' => $this->error,
            'cached' => $this->cached,
            'age_seconds' => $this->ageSeconds,
            'duration_ms' => $this->durationMs,
        ];
    }

    private function serializeData(mixed $value): mixed
    {
        if (is_object($value) && method_exists($value, 'toArray')) {
            return $value->toArray();
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->serializeData($item), $value);
        }

        return $value;
    }
}

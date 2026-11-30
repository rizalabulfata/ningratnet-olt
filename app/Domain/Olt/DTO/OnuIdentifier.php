<?php

namespace App\Domain\Olt\DTO;

final readonly class OnuIdentifier
{
    public function __construct(
        public string $onuId,
        public string $port,
        public string $index,
    ) {}

    public static function parse(string $input, ?string $portOverride = null, ?string $idFormat = null): self
    {
        $trimmed = trim($input);
        $override = $portOverride !== null ? trim($portOverride) : null;

        if ($idFormat !== null && $idFormat !== '' && preg_match($idFormat, $trimmed, $matches) === 1) {
            $port = trim((string) ($matches['pon_port'] ?? $override ?? ''));
            $index = trim((string) ($matches['index'] ?? $trimmed));
            $onuId = $port !== '' && ! str_contains($trimmed, ':') ? "{$port}:{$index}" : $trimmed;

            return new self(
                onuId: $onuId,
                port: $override !== null && $override !== '' ? $override : $port,
                index: $index,
            );
        }

        if ($override !== null && $override !== '' && ! str_contains($trimmed, ':')) {
            return new self(
                onuId: "{$override}:{$trimmed}",
                port: $override,
                index: $trimmed,
            );
        }

        if (str_contains($trimmed, ':')) {
            [$parsedPort, $parsedIndex] = explode(':', $trimmed, 2);
            $port = ($override !== null && $override !== '') ? $override : trim($parsedPort);

            return new self(
                onuId: $trimmed,
                port: $port,
                index: trim($parsedIndex),
            );
        }

        return new self(
            onuId: $trimmed,
            port: $override ?? '',
            index: $trimmed,
        );
    }

    /**
     * @return array<string, string>
     */
    public function toParams(bool $legacyOnuIsIndex = true): array
    {
        return [
            'onu_id' => $this->onuId,
            'port' => $this->port,
            'onu_index' => $this->index,
            'onu' => $legacyOnuIsIndex ? $this->index : $this->onuId,
        ];
    }
}

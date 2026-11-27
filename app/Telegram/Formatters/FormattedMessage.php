<?php

namespace App\Telegram\Formatters;

final readonly class FormattedMessage
{
    public function __construct(
        public string $html,
        public ?string $documentContent = null,
        public ?string $documentFilename = null,
    ) {}

    public function hasDocument(): bool
    {
        return $this->documentContent !== null && $this->documentContent !== '';
    }
}

<?php

namespace App\Services\Telegram;

use RuntimeException;

class TelegramRateLimitException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $retryAfterSeconds = 60,
    ) {
        parent::__construct($message);
    }
}

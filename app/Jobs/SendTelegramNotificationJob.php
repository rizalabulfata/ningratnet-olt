<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use SergiX44\Nutgram\Nutgram;

class SendTelegramNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public readonly int $telegramId,
        public readonly string $message,
    ) {
        $this->onQueue('telegram');
    }

    public function handle(Nutgram $bot): void
    {
        $bot->sendMessage(
            text: $this->message,
            chat_id: $this->telegramId,
            parse_mode: 'HTML',
        );
    }
}

<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

class ProcessTelegramUpdateJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $rawUpdateJson,
    ) {
        $this->onQueue('telegram');
    }

    public function handle(Nutgram $bot): void
    {
        /** @var Update $update */
        $update = $bot->getContainer()
            ->get(Hydrator::class)
            ->hydrate(json_decode($this->rawUpdateJson, flags: JSON_THROW_ON_ERROR), Update::class);

        $bot->processUpdate($update);
    }
}

<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\RunningMode\RunningMode;
use SergiX44\Nutgram\Telegram\Types\Common\Update;
use Throwable;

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
        try {
            /** @var Update $update */
            $update = $bot->getContainer()
                ->get(Hydrator::class)
                ->hydrate(json_decode($this->rawUpdateJson, flags: JSON_THROW_ON_ERROR), Update::class);

            $bot->setRunningMode(new class($update) implements RunningMode
            {
                public function __construct(private readonly Update $update) {}

                public function processUpdates(Nutgram $bot): void
                {
                    $bot->processUpdate($this->update);
                }
            });

            $bot->run();
        } catch (Throwable $e) {
            Log::error('Failed to process Telegram update job', [
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
    }
}

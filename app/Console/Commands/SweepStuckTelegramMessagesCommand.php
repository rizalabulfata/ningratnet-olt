<?php

namespace App\Console\Commands;

use App\Telegram\Support\PendingMessageWatchdog;
use Illuminate\Console\Command;
use SergiX44\Nutgram\Nutgram;

class SweepStuckTelegramMessagesCommand extends Command
{
    protected $signature = 'telegram:sweep-stuck-messages';

    protected $description = 'Edit expired Telegram loading messages to a timeout notice';

    public function handle(Nutgram $bot): int
    {
        $swept = PendingMessageWatchdog::sweep($bot);

        $this->info("Swept {$swept} stuck Telegram message(s).");

        return self::SUCCESS;
    }
}

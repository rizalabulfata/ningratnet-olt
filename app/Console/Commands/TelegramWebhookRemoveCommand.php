<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramWebhookManager;
use Illuminate\Console\Command;

class TelegramWebhookRemoveCommand extends Command
{
    protected $signature = 'telegram:webhook:remove {--drop-pending : Drop all pending updates}';

    protected $description = 'Remove the Telegram bot webhook';

    public function handle(TelegramWebhookManager $manager): int
    {
        if (! $manager->removeWebhook((bool) $this->option('drop-pending'))) {
            $this->error('Failed to remove Telegram webhook.');

            return self::FAILURE;
        }

        $this->info('Telegram webhook removed.');

        return self::SUCCESS;
    }
}

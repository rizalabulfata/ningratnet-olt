<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramWebhookManager;
use Illuminate\Console\Command;

class TelegramWebhookSetCommand extends Command
{
    protected $signature = 'telegram:webhook:set {url? : Full HTTPS webhook URL}';

    protected $description = 'Register the Telegram bot webhook URL and sync bot commands';

    public function handle(TelegramWebhookManager $manager): int
    {
        $url = $this->argument('url');
        $resolvedUrl = is_string($url) && $url !== '' ? $url : route('telegram.webhook');

        if (! $manager->setWebhook($resolvedUrl)) {
            $this->error('Failed to set Telegram webhook.');

            return self::FAILURE;
        }

        $this->info("Telegram webhook set to {$resolvedUrl} and commands synced.");

        return self::SUCCESS;
    }
}

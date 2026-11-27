<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramWebhookManager;
use Illuminate\Console\Command;

class TelegramWebhookStatusCommand extends Command
{
    protected $signature = 'telegram:webhook:status';

    protected $description = 'Check current Telegram webhook status';

    public function handle(TelegramWebhookManager $manager): int
    {
        $info = $manager->status();

        if ($info === null) {
            $this->warn('Unable to retrieve webhook info.');

            return self::FAILURE;
        }

        $this->table(
            ['URL', 'Pending Updates', 'Last Error'],
            [[
                $info->url ?: '(none)',
                (string) ($info->pending_update_count ?? 0),
                $info->last_error_message ?? '(none)',
            ]],
        );

        return self::SUCCESS;
    }
}

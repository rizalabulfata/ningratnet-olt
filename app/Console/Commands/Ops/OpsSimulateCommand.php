<?php

namespace App\Console\Commands\Ops;

use App\Services\Ops\OpsInspectorService;
use Illuminate\Console\Command;

class OpsSimulateCommand extends Command
{
    protected $signature = 'ops:simulate-command
        {telegram_id : Telegram user ID}
        {text : Command text (e.g. "/cek onu PelangganA")}
        {--json : Output JSON}';

    protected $description = 'Dry-run simulate a Telegram bot command without sending messages or running Telnet';

    public function handle(OpsInspectorService $inspector): int
    {
        $result = $inspector->simulateTelegramCommand(
            (int) $this->argument('telegram_id'),
            (string) $this->argument('text'),
        );

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->info('Status: '.(($result['ok'] ?? false) ? 'OK' : 'FAIL'));
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return ($result['ok'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}

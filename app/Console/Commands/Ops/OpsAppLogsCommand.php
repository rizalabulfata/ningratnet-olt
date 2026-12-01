<?php

namespace App\Console\Commands\Ops;

use App\Services\Ops\OpsInspectorService;
use Illuminate\Console\Command;

class OpsAppLogsCommand extends Command
{
    protected $signature = 'ops:app-logs
        {--lines=100 : Tail lines (max 500)}
        {--level= : Filter log level (ERROR, WARNING, INFO)}
        {--grep= : Filter substring}
        {--json : Output JSON}';

    protected $description = 'Safely tail and redact storage/logs/laravel.log';

    public function handle(OpsInspectorService $inspector): int
    {
        $lines = (int) $this->option('lines');
        $level = is_string($this->option('level')) ? $this->option('level') : null;
        $grep = is_string($this->option('grep')) ? $this->option('grep') : null;

        $data = $inspector->appLogs($lines, $level, $grep);

        if ($this->option('json')) {
            $this->line(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        foreach ($data['lines'] as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}

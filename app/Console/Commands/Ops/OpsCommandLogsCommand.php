<?php

namespace App\Console\Commands\Ops;

use App\Services\Ops\OpsInspectorService;
use Illuminate\Console\Command;

class OpsCommandLogsCommand extends Command
{
    protected $signature = 'ops:command-logs
        {--device= : Device ID}
        {--status= : Filter status (success|failed|cached)}
        {--action= : Filter action_key}
        {--limit=50 : Max rows (1-200)}
        {--json : Output JSON}';

    protected $description = 'Inspect recent redacted OLT command_logs';

    public function handle(OpsInspectorService $inspector): int
    {
        $deviceOpt = $this->option('device');
        $deviceId = is_string($deviceOpt) && ctype_digit($deviceOpt) ? (int) $deviceOpt : null;
        $status = is_string($this->option('status')) ? $this->option('status') : null;
        $action = is_string($this->option('action')) ? $this->option('action') : null;
        $limit = (int) $this->option('limit');

        $logs = $inspector->commandLogs($deviceId, $status, $action, $limit);

        if ($this->option('json')) {
            $this->line(json_encode($logs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $rows = array_map(static fn (array $l): array => [
            $l['id'],
            $l['device_name'] ?? '-',
            $l['action_key'],
            $l['status'],
            $l['duration_ms'].'ms',
            $l['error_class'] ?? '-',
        ], $logs);

        $this->table(['ID', 'Device', 'Action', 'Status', 'Duration', 'Error Class'], $rows);

        return self::SUCCESS;
    }
}

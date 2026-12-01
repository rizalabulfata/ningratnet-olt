<?php

namespace App\Console\Commands\Ops;

use App\Services\Ops\OpsInspectorService;
use Illuminate\Console\Command;

class OpsDevicesCommand extends Command
{
    protected $signature = 'ops:devices {--device= : Filter by device ID, name, or host} {--json : Output JSON}';

    protected $description = 'Inspect sanitized device health, slots, breakers, and 24h Telnet metrics';

    public function handle(OpsInspectorService $inspector): int
    {
        $filter = is_string($this->option('device')) ? $this->option('device') : null;
        $devices = $inspector->devices($filter);

        if ($this->option('json')) {
            $this->line(json_encode($devices, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $rows = array_map(static fn (array $d): array => [
            $d['id'],
            $d['name'],
            $d['status'],
            $d['circuit_breaker']['open'] ? 'OPEN' : 'closed',
            $d['active_slots'],
            $d['metrics_24h']['success_rate'] !== null ? $d['metrics_24h']['success_rate'].'%' : '-',
            $d['metrics_24h']['p95_ms'] !== null ? $d['metrics_24h']['p95_ms'].'ms' : '-',
        ], $devices);

        $this->table(['ID', 'Name', 'Status', 'Breaker', 'Slots', '24h OK', 'p95'], $rows);

        return self::SUCCESS;
    }
}

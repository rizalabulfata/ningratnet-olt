<?php

namespace App\Console\Commands\Ops;

use App\Services\Ops\OpsInspectorService;
use Illuminate\Console\Command;

class OpsHealthCommand extends Command
{
    protected $signature = 'ops:health {--json : Output JSON}';

    protected $description = 'Inspect system, DB, Redis, Horizon, circuit breakers, and sync health';

    public function handle(OpsInspectorService $inspector): int
    {
        $data = $inspector->health();

        if ($this->option('json')) {
            $this->line(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->info("Env: {$data['app']['env']} | PHP: {$data['app']['php_version']} | Transport: {$data['app']['transport']}");
        $this->line('DB: '.($data['database']['ok'] ? "OK ({$data['database']['latency_ms']}ms)" : "FAIL ({$data['database']['error']})"));
        $this->line('Redis: '.($data['redis']['ok'] ? "OK ({$data['redis']['latency_ms']}ms)" : "FAIL ({$data['redis']['error']})"));
        $this->line("Horizon: {$data['horizon']['status']} ({$data['horizon']['masters']} master(s)) | Failed jobs: {$data['failed_jobs_count']}");
        $this->line("Devices: {$data['devices']['online']}/{$data['devices']['total']} online, {$data['devices']['breaker_open']} breaker open");

        return self::SUCCESS;
    }
}

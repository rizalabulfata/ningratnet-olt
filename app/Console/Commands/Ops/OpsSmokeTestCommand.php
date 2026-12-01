<?php

namespace App\Console\Commands\Ops;

use App\Services\Ops\OpsInspectorService;
use Illuminate\Console\Command;

class OpsSmokeTestCommand extends Command
{
    protected $signature = 'ops:smoke-test {--json : Output JSON}';

    protected $description = 'Run read-safe synthetic production health checks';

    public function handle(OpsInspectorService $inspector): int
    {
        $result = $inspector->smokeTest();

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $this->info('Smoke Test: '.($result['ok'] ? 'PASS' : 'FAIL'));
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}

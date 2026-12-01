<?php

namespace App\Console\Commands\Ops;

use App\Services\Ops\OpsInspectorService;
use Illuminate\Console\Command;

class OpsQueueInspectCommand extends Command
{
    protected $signature = 'ops:queue-inspect {--failed=20 : Number of failed jobs to include} {--json : Output JSON}';

    protected $description = 'Inspect Redis queue depths and recent redacted failed_jobs';

    public function handle(OpsInspectorService $inspector): int
    {
        $data = $inspector->queueInspect((int) $this->option('failed'));

        if ($this->option('json')) {
            $this->line(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        foreach ($data['queues'] as $name => $len) {
            $this->line("Queue {$name}: ".($len ?? 'unavailable'));
        }
        $this->line('Failed jobs returned: '.count($data['failed_jobs']));

        return self::SUCCESS;
    }
}

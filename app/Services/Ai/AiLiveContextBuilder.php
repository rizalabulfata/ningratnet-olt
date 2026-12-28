<?php

namespace App\Services\Ai;

use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Enums\DeviceType;
use App\Models\CommandLog;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Services\Ops\SecretRedactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AiLiveContextBuilder
{
    public function __construct(
        private readonly CircuitBreaker $circuitBreaker = new CircuitBreaker,
        private readonly SecretRedactor $redactor = new SecretRedactor,
    ) {}

    public function build(): string
    {
        try {
            return $this->assembleContext();
        } catch (Throwable) {
            return 'Live OLT context temporarily unavailable.';
        }
    }

    public function wrapForUserMessage(string $userContent): string
    {
        $context = $this->build();

        return trim($userContent)."\n\n<app_live_context>\n{$context}\n</app_live_context>";
    }

    public function sanitize(string $value): string
    {
        $clean = str_replace("\t", ' ', $value);
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $clean) ?? $clean;
        $clean = preg_replace('/<\/?\s*app_live_context\s*>/i', '[filtered]', $clean) ?? $clean;
        $clean = $this->redactor->redact($clean);

        return trim($clean);
    }

    /**
     * @return array{olts: int, onu_total: int, onu_online: int, onu_offline: int, onu_weak: int, app_errors: int, failed_jobs: int}
     */
    public function summaryCounts(): array
    {
        try {
            $rxThreshold = (float) Setting::get('bot.rx_warn_threshold_dbm', -27);
            $olts = Device::query()->where('type', DeviceType::Olt->value)->count();
            $total = OnuInventory::query()->count();
            $online = OnuInventory::query()->whereIn(DB::raw('LOWER(status)'), ['up', 'online', 'normal', 'working', 'activated'])->count();
            $offline = OnuInventory::query()->whereIn(DB::raw('LOWER(status)'), ['down', 'offline', 'los', 'dyinggasp', 'dying_gasp', 'deregistered'])->count();
            $weak = OnuInventory::query()
                ->whereNotNull('rx_power')
                ->where('rx_power', '<', $rxThreshold)
                ->where('rx_power', '>=', -40)
                ->count();
            $appErrors = $this->recentAppErrorLogs(15)['total'];
            $failedJobs = $this->recentFailedJobs(1)['total'];

            return [
                'olts' => $olts,
                'onu_total' => $total,
                'onu_online' => $online,
                'onu_offline' => $offline,
                'onu_weak' => $weak,
                'app_errors' => $appErrors,
                'failed_jobs' => $failedJobs,
            ];
        } catch (Throwable) {
            return [
                'olts' => 0,
                'onu_total' => 0,
                'onu_online' => 0,
                'onu_offline' => 0,
                'onu_weak' => 0,
                'app_errors' => 0,
                'failed_jobs' => 0,
            ];
        }
    }

    /**
     * Parse recent EMERGENCY/ALERT/CRITICAL/ERROR/WARNING entries from the tail
     * of the active Laravel log file (newest first).
     *
     * @return array{total: int, entries: list<array{timestamp: string, level: string, message: string}>}
     */
    public function recentAppErrorLogs(int $limit = 15, ?string $logPath = null): array
    {
        $path = $this->resolveLogPath($logPath);

        if ($path === null) {
            return ['total' => 0, 'entries' => []];
        }

        $maxBytes = 262144;
        $size = @filesize($path);

        if ($size === false || $size <= 0) {
            return ['total' => 0, 'entries' => []];
        }

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return ['total' => 0, 'entries' => []];
        }

        try {
            $offset = max(0, $size - $maxBytes);

            if ($offset > 0) {
                fseek($handle, $offset);
            }

            $chunk = stream_get_contents($handle);
        } finally {
            fclose($handle);
        }

        if (! is_string($chunk) || $chunk === '') {
            return ['total' => 0, 'entries' => []];
        }

        if ($offset > 0) {
            $firstNewline = strpos($chunk, "\n");
            $chunk = $firstNewline === false ? '' : substr($chunk, $firstNewline + 1);
        }

        $lines = preg_split('/\r\n|\r|\n/', $chunk) ?: [];
        $pattern = '/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:[+-]\d{2}:\d{2}|Z)?)\]\s+[A-Za-z0-9_-]+\.(EMERGENCY|ALERT|CRITICAL|ERROR|WARNING):\s*(.+)$/i';
        $matches = [];

        foreach ($lines as $line) {
            if (preg_match($pattern, $line, $m) !== 1) {
                continue;
            }

            $matches[] = [
                'timestamp' => $m[1],
                'level' => strtoupper($m[2]),
                'message' => $this->sanitize(mb_strcut($m[3], 0, 260, 'UTF-8')),
            ];
        }

        $total = count($matches);
        $boundedLimit = max(1, min(200, $limit));
        $entries = array_slice(array_reverse($matches), 0, $boundedLimit);

        return [
            'total' => $total,
            'entries' => $entries,
        ];
    }

    private function assembleContext(): string
    {
        $rxThreshold = (float) Setting::get('bot.rx_warn_threshold_dbm', -27);
        $lines = [];
        $lines[] = 'Generated at: '.now()->toIso8601String();
        $lines[] = 'Weak RX threshold: '.$rxThreshold.' dBm';

        $devices = Device::query()
            ->where('type', DeviceType::Olt->value)
            ->orderBy('name')
            ->get();

        $lines[] = '';
        $lines[] = "OLT devices ({$devices->count()}):";

        foreach ($devices as $device) {
            $cb = $this->circuitBreaker->state($device);
            $breakerLabel = $this->circuitBreaker->canAttempt($device) ? 'closed' : "open (failures={$cb['failures']})";
            $lines[] = sprintf(
                '- %s | transport=%s | status=%s | active=%s | breaker=%s | last_sync=%s | sync_status=%s',
                $this->sanitize($device->name),
                $device->transport->value,
                $this->sanitize($device->status->value),
                $device->is_active ? 'yes' : 'no',
                $breakerLabel,
                $device->last_synced_at?->toIso8601String() ?? 'never',
                $this->sanitize($device->inventory_status ?? 'unknown'),
            );
        }

        $counts = $this->summaryCounts();
        $lines[] = '';
        $lines[] = "ONU summary: total={$counts['onu_total']}, online={$counts['onu_online']}, offline={$counts['onu_offline']}, weak_rx={$counts['onu_weak']}";

        $offlineQuery = OnuInventory::query()
            ->with('device:id,name')
            ->whereIn(DB::raw('LOWER(status)'), ['down', 'offline', 'los', 'dyinggasp', 'dying_gasp', 'deregistered']);
        $offlineTotal = (clone $offlineQuery)->count();
        $offlineRows = $offlineQuery->orderByDesc('updated_at')->limit(20)->get();

        if ($offlineTotal > 0) {
            $lines[] = '';
            $lines[] = "Offline ONUs (showing {$offlineRows->count()} of {$offlineTotal}):";

            foreach ($offlineRows as $row) {
                $lines[] = sprintf(
                    '- %s | %s | name=%s | status=%s | reason=%s',
                    $this->sanitize($row->device?->name ?? 'unknown'),
                    $this->sanitize($row->onu_id),
                    $this->sanitize($row->name ?? 'NA'),
                    $this->sanitize($row->status ?? 'unknown'),
                    $this->sanitize($row->reason ?? 'none'),
                );
            }
        }

        $weakQuery = OnuInventory::query()
            ->with('device:id,name')
            ->whereNotNull('rx_power')
            ->where('rx_power', '<', $rxThreshold)
            ->where('rx_power', '>=', -40);
        $weakTotal = (clone $weakQuery)->count();
        $weakRows = $weakQuery->orderBy('rx_power')->limit(15)->get();

        if ($weakTotal > 0) {
            $lines[] = '';
            $lines[] = "Weak signal ONUs (showing {$weakRows->count()} of {$weakTotal}):";

            foreach ($weakRows as $row) {
                $lines[] = sprintf(
                    '- %s | %s | name=%s | rx=%s dBm | tx=%s dBm | status=%s',
                    $this->sanitize($row->device?->name ?? 'unknown'),
                    $this->sanitize($row->onu_id),
                    $this->sanitize($row->name ?? 'NA'),
                    $row->rx_power !== null ? (string) $row->rx_power : 'n/a',
                    $row->tx_power !== null ? (string) $row->tx_power : 'n/a',
                    $this->sanitize($row->status ?? 'unknown'),
                );
            }
        }

        $failedLogsQuery = CommandLog::query()
            ->with('device:id,name')
            ->where('status', 'failed');
        $failedTotal = (clone $failedLogsQuery)->count();
        $failedLogs = $failedLogsQuery->latest('created_at')->limit(10)->get();

        if ($failedTotal > 0) {
            $lines[] = '';
            $lines[] = "Recent failed commands (showing {$failedLogs->count()} of {$failedTotal}):";

            foreach ($failedLogs as $log) {
                $lines[] = sprintf(
                    '- %s | %s | action=%s | duration=%dms | error=%s',
                    $log->created_at?->toIso8601String() ?? 'unknown',
                    $this->sanitize($log->device?->name ?? 'unknown'),
                    $this->sanitize($log->action_key ?? 'unknown'),
                    (int) ($log->duration_ms ?? 0),
                    $this->sanitize(mb_strcut((string) ($log->error ?? 'unknown'), 0, 180, 'UTF-8')),
                );
            }
        }

        $appErrors = $this->recentAppErrorLogs(15);
        $lines[] = '';

        if ($appErrors['total'] > 0) {
            $shown = count($appErrors['entries']);
            $lines[] = "Recent application error logs (showing {$shown} of {$appErrors['total']} in log tail):";

            foreach ($appErrors['entries'] as $entry) {
                $lines[] = sprintf(
                    '- %s | %s | %s',
                    $entry['timestamp'],
                    $entry['level'],
                    $entry['message'],
                );
            }
        } else {
            $lines[] = 'Recent application error logs: none';
        }

        $failedJobs = $this->recentFailedJobs(5);
        $lines[] = '';

        if ($failedJobs['total'] > 0) {
            $shown = count($failedJobs['jobs']);
            $lines[] = "Recent failed queue jobs (showing {$shown} of {$failedJobs['total']}):";

            foreach ($failedJobs['jobs'] as $job) {
                $lines[] = sprintf(
                    '- %s | queue=%s | job=%s | error=%s',
                    $job['failed_at'],
                    $job['queue'],
                    $job['job'],
                    $job['exception'],
                );
            }
        } else {
            $lines[] = 'Failed queue jobs: 0';
        }

        return implode("\n", $lines);
    }

    private function resolveLogPath(?string $logPath): ?string
    {
        if ($logPath !== null) {
            return is_file($logPath) && is_readable($logPath) ? $logPath : null;
        }

        $defaultLog = storage_path('logs/laravel.log');

        if (is_file($defaultLog) && is_readable($defaultLog) && (@filesize($defaultLog) ?: 0) > 0) {
            return $defaultLog;
        }

        $dailyLogs = glob(storage_path('logs/laravel-*.log')) ?: [];
        $candidates = array_filter($dailyLogs, static fn (string $file): bool => is_file($file) && is_readable($file));

        if ($candidates === []) {
            return null;
        }

        usort($candidates, static fn (string $a, string $b): int => (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0));

        return $candidates[0];
    }

    /**
     * @return array{total: int, jobs: list<array{failed_at: string, queue: string, job: string, exception: string}>}
     */
    private function recentFailedJobs(int $limit = 5): array
    {
        try {
            if (! Schema::hasTable('failed_jobs')) {
                return ['total' => 0, 'jobs' => []];
            }

            $total = (int) DB::table('failed_jobs')->count();

            if ($total === 0) {
                return ['total' => 0, 'jobs' => []];
            }

            $rows = DB::table('failed_jobs')
                ->orderByDesc('id')
                ->limit(max(1, min(50, $limit)))
                ->get(['queue', 'payload', 'exception', 'failed_at']);

            $jobs = [];

            foreach ($rows as $row) {
                $payload = json_decode((string) $row->payload, true);
                $jobName = is_array($payload) ? (string) ($payload['displayName'] ?? 'Unknown') : 'Unknown';
                $firstLine = strtok((string) $row->exception, "\r\n");

                $jobs[] = [
                    'failed_at' => $this->sanitize((string) ($row->failed_at ?? 'unknown')),
                    'queue' => $this->sanitize((string) ($row->queue ?? 'default')),
                    'job' => $this->sanitize($jobName),
                    'exception' => $this->sanitize(mb_strcut($firstLine !== false ? $firstLine : (string) $row->exception, 0, 220, 'UTF-8')),
                ];
            }

            return ['total' => $total, 'jobs' => $jobs];
        } catch (Throwable) {
            return ['total' => 0, 'jobs' => []];
        }
    }
}

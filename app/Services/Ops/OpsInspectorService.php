<?php

namespace App\Services\Ops;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\OnuIdentifier;
use App\Domain\Olt\Parsers\DtoMapper;
use App\Domain\Olt\Parsers\ParserFactory;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Domain\Olt\Templates\CommandTemplateRenderer;
use App\Enums\DeviceStatus;
use App\Enums\DeviceType;
use App\Models\CommandLog;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\TelegramUser;
use App\Services\Telegram\BotTokenResolver;
use App\Services\Telegram\OnuNameResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

class OpsInspectorService
{
    public function __construct(
        private readonly SecretRedactor $redactor = new SecretRedactor,
        private readonly CircuitBreaker $circuitBreaker = new CircuitBreaker,
        private readonly ProfileResolver $profileResolver = new ProfileResolver,
        private readonly CommandTemplateRenderer $renderer = new CommandTemplateRenderer,
        private readonly ParserFactory $parserFactory = new ParserFactory,
        private readonly DtoMapper $dtoMapper = new DtoMapper,
        private readonly OnuNameResolver $onuNameResolver = new OnuNameResolver,
        private readonly BotTokenResolver $botTokenResolver = new BotTokenResolver,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $dbStatus = ['ok' => false, 'latency_ms' => null, 'error' => null];
        $dbStart = hrtime(true);

        try {
            DB::select('SELECT 1');
            $dbStatus = [
                'ok' => true,
                'latency_ms' => (int) round((hrtime(true) - $dbStart) / 1_000_000),
                'error' => null,
            ];
        } catch (Throwable $e) {
            $dbStatus['error'] = $this->redactor->redact($e->getMessage());
        }

        $redisStatus = $this->checkRedis();
        $horizonStatus = $this->checkHorizon();

        $devices = Device::query()->get();
        $staleThreshold = Date::now()->subMinutes(15);
        $breakerOpen = 0;
        $freshSync = 0;
        $staleSync = 0;
        $neverSynced = 0;

        foreach ($devices as $device) {
            if (! $this->circuitBreaker->canAttempt($device)) {
                $breakerOpen++;
            }

            if ($device->last_synced_at === null) {
                $neverSynced++;
            } elseif ($device->last_synced_at->lt($staleThreshold)) {
                $staleSync++;
            } else {
                $freshSync++;
            }
        }

        $failedJobsCount = 0;

        try {
            if (Schema::hasTable('failed_jobs')) {
                $failedJobsCount = (int) DB::table('failed_jobs')->count();
            }
        } catch (Throwable) {
            // Ignore
        }

        $heartbeatTs = Cache::get('ops:scheduler:last_heartbeat');

        return [
            'app' => [
                'env' => app()->environment(),
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'transport' => (string) config('olt.transport', 'direct'),
                'timestamp' => Date::now()->toIso8601String(),
            ],
            'database' => $dbStatus,
            'redis' => $redisStatus,
            'horizon' => $horizonStatus,
            'failed_jobs_count' => $failedJobsCount,
            'devices' => [
                'total' => $devices->count(),
                'online' => $devices->where('status', DeviceStatus::Online)->count(),
                'offline' => $devices->where('status', DeviceStatus::Offline)->count(),
                'breaker_open' => $breakerOpen,
            ],
            'inventory_sync' => [
                'fresh' => $freshSync,
                'stale_gt_15m' => $staleSync,
                'never_synced' => $neverSynced,
            ],
            'scheduler' => [
                'last_heartbeat_at' => is_numeric($heartbeatTs)
                    ? Date::createFromTimestamp((int) $heartbeatTs)->toIso8601String()
                    : null,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function devices(?string $filter = null): array
    {
        $query = Device::query()
            ->with(['group:id,name', 'commandProfile:id,name'])
            ->orderBy('name');

        if ($filter !== null && trim($filter) !== '') {
            $trimmed = trim($filter);

            if (ctype_digit($trimmed)) {
                $query->where('id', (int) $trimmed);
            } else {
                $like = '%'.strtolower($trimmed).'%';
                $query->where(static function ($q) use ($like): void {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(host) LIKE ?', [$like]);
                });
            }
        }

        $devices = $query->get();
        $since = Date::now()->subDay();
        $logsByDevice = CommandLog::query()
            ->whereNotNull('device_id')
            ->where('created_at', '>=', $since)
            ->get(['device_id', 'status', 'duration_ms', 'error_class'])
            ->groupBy('device_id');

        $rows = [];

        foreach ($devices as $device) {
            $cbState = $this->circuitBreaker->state($device);
            $maxSessions = max(1, $device->max_sessions);
            $activeSlots = 0;

            for ($slot = 0; $slot < $maxSessions; $slot++) {
                if (Cache::has("olt:device:{$device->id}:slot:{$slot}")) {
                    $activeSlots++;
                }
            }

            $deviceLogs = $logsByDevice->get($device->id, collect());
            $total24h = $deviceLogs->count();
            $successCount = $deviceLogs->whereIn('status', ['success', 'cached'])->count();
            $durations = $deviceLogs
                ->pluck('duration_ms')
                ->filter(static fn (mixed $v): bool => is_numeric($v) && (int) $v > 0)
                ->map(static fn (mixed $v): int => (int) $v)
                ->sort()
                ->values()
                ->all();

            $topErrorClass = $deviceLogs
                ->where('status', 'failed')
                ->whereNotNull('error_class')
                ->countBy('error_class')
                ->sortDesc()
                ->keys()
                ->first();

            $rows[] = [
                'id' => $device->id,
                'name' => $device->name,
                'host' => $device->host,
                'port' => $device->port,
                'type' => $device->type->value,
                'vendor' => $device->vendor,
                'profile' => $device->commandProfile?->name,
                'group' => $device->group?->name,
                'status' => $device->status->value,
                'is_active' => $device->is_active,
                'active_slots' => "{$activeSlots}/{$maxSessions}",
                'circuit_breaker' => [
                    'open' => ! $this->circuitBreaker->canAttempt($device),
                    'failures' => $cbState['failures'],
                    'next_probe_at' => $cbState['next_probe_at'],
                ],
                'metrics_24h' => [
                    'total' => $total24h,
                    'success_rate' => $total24h > 0 ? round(($successCount / $total24h) * 100, 1) : null,
                    'p50_ms' => $this->percentile($durations, 0.50),
                    'p95_ms' => $this->percentile($durations, 0.95),
                    'top_error_class' => $topErrorClass,
                ],
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'last_synced_at' => $device->last_synced_at?->toIso8601String(),
                'inventory_status' => $device->inventory_status,
                'last_sync_duration_ms' => $device->last_sync_duration_ms,
                'last_error' => $device->last_error !== null ? $this->redactor->redact($device->last_error) : null,
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function deviceDetail(Device $device): array
    {
        $summary = $this->devices((string) $device->id)[0] ?? [];
        $onuCount = OnuInventory::query()
            ->where('device_id', $device->id)
            ->whereNull('missing_since')
            ->count();

        return [
            'device' => $summary,
            'onu_inventory_count' => $onuCount,
            'recent_logs' => $this->commandLogs($device->id, null, null, 15),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function commandLogs(
        ?int $deviceId = null,
        ?string $status = null,
        ?string $action = null,
        int $limit = 50,
    ): array {
        $boundedLimit = max(1, min(200, $limit));

        return CommandLog::query()
            ->with('device:id,name')
            ->when($deviceId !== null, fn ($q) => $q->where('device_id', $deviceId))
            ->when($status !== null && $status !== '', fn ($q) => $q->where('status', $status))
            ->when($action !== null && $action !== '', fn ($q) => $q->where('action_key', $action))
            ->latest('id')
            ->limit($boundedLimit)
            ->get()
            ->map(fn (CommandLog $log): array => [
                'id' => $log->id,
                'device_id' => $log->device_id,
                'device_name' => $log->device?->name,
                'action_key' => $log->action_key,
                'command' => $this->redactor->redact($log->command),
                'status' => $log->status,
                'duration_ms' => $log->duration_ms,
                'exec_ms' => $log->exec_ms,
                'session_reused' => $log->session_reused,
                'error_class' => $log->error_class,
                'error' => $log->error !== null ? $this->redactor->redact($log->error) : null,
                'output_preview' => $log->output !== null
                    ? mb_substr($this->redactor->redact($log->output), 0, 500)
                    : null,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function queueInspect(int $failedLimit = 20): array
    {
        $queues = [];

        foreach (['default', 'telegram', 'telnet-interactive', 'telnet-bulk'] as $queueName) {
            try {
                $queues[$queueName] = (int) Redis::llen("queues:{$queueName}");
            } catch (Throwable) {
                $queues[$queueName] = null;
            }
        }

        $failedJobs = [];

        try {
            if (Schema::hasTable('failed_jobs')) {
                $rows = DB::table('failed_jobs')
                    ->orderByDesc('id')
                    ->limit(max(1, min(100, $failedLimit)))
                    ->get(['id', 'uuid', 'queue', 'payload', 'exception', 'failed_at']);

                foreach ($rows as $row) {
                    $payload = json_decode((string) $row->payload, true);
                    $jobClass = is_array($payload) ? (string) ($payload['displayName'] ?? 'Unknown') : 'Unknown';

                    $failedJobs[] = [
                        'id' => $row->id,
                        'uuid' => $row->uuid,
                        'queue' => $row->queue,
                        'job' => $jobClass,
                        'exception' => mb_substr($this->redactor->redact((string) $row->exception), 0, 1000),
                        'failed_at' => $row->failed_at,
                    ];
                }
            }
        } catch (Throwable) {
            // Ignore
        }

        return [
            'queues' => $queues,
            'failed_jobs' => $failedJobs,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function appLogs(int $lines = 100, ?string $level = null, ?string $grep = null): array
    {
        $maxLines = max(1, min((int) config('ops.max_log_lines', 500), $lines));
        $logPath = storage_path('logs/laravel.log');

        if (! is_file($logPath) || ! is_readable($logPath)) {
            return [
                'path' => 'storage/logs/laravel.log',
                'exists' => false,
                'lines' => [],
            ];
        }

        $allLines = file($logPath, FILE_IGNORE_NEW_LINES) ?: [];
        $tail = array_slice($allLines, -$maxLines);
        $filtered = [];

        foreach ($tail as $line) {
            if ($level !== null && $level !== '' && ! str_contains(strtoupper($line), '.'.strtoupper($level).':')) {
                continue;
            }

            if ($grep !== null && $grep !== '' && stripos($line, $grep) === false) {
                continue;
            }

            $filtered[] = $this->redactor->redact($line);
        }

        return [
            'path' => 'storage/logs/laravel.log',
            'exists' => true,
            'count' => count($filtered),
            'lines' => $filtered,
        ];
    }

    /**
     * @param  array<string, scalar|null>  $params
     * @return array<string, mixed>
     */
    public function diagnoseDevice(Device $device, ActionKey $action, array $params = []): array
    {
        if ($action->isWrite() || $action === ActionKey::Raw) {
            throw new InvalidArgumentException("Action '{$action->value}' is not permitted in read-only diagnostic mode.");
        }

        $resolved = $this->profileResolver->resolveForDevice($device);
        $profileAction = $resolved?->action($action);

        if ($resolved === null || $profileAction === null) {
            return [
                'ok' => false,
                'error_class' => 'ActionNotSupportedException',
                'error' => "Action '{$action->value}' is not mapped on device '{$device->name}'.",
                'connect_ms' => null,
                'exec_ms' => null,
                'redacted_transcript' => '',
                'parsed_preview' => null,
            ];
        }

        $commands = $this->renderer->renderMany($profileAction->commands, $params);
        $session = new TelnetSession($device, $resolved->login, $resolved->timeouts);
        $connectStart = hrtime(true);
        $connectMs = null;
        $execMs = null;

        try {
            $session->connect();
            $connectMs = (int) round((hrtime(true) - $connectStart) / 1_000_000);

            $execStart = hrtime(true);
            $outputs = [];

            foreach ($commands as $cmd) {
                $outputs[] = $session->run($cmd);
            }

            $execMs = (int) round((hrtime(true) - $execStart) / 1_000_000);
            $rawOutput = implode("\n", array_filter($outputs, static fn (string $o): bool => $o !== ''));
            $parsed = is_array($profileAction->parser) && $profileAction->parser !== []
                ? $this->parserFactory->parse($rawOutput, $profileAction->parser)
                : [];
            $mapped = $this->dtoMapper->map($action, $parsed, $rawOutput, $execMs, $params);

            return [
                'ok' => true,
                'action' => $action->value,
                'commands' => $commands,
                'connect_ms' => $connectMs,
                'exec_ms' => $execMs,
                'partial' => $mapped->partial,
                'parsed_count' => is_array($mapped->data) ? count($mapped->data) : null,
                'parsed_preview' => $this->redactor->redactArray($mapped->toArray()),
                'redacted_transcript' => $this->redactor->redact($session->redactedTranscript()),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'action' => $action->value,
                'commands' => $commands,
                'connect_ms' => $connectMs,
                'exec_ms' => $execMs,
                'error_class' => class_basename($e),
                'error' => $this->redactor->redact($e->getMessage()),
                'redacted_transcript' => $this->redactor->redact($session->redactedTranscript()),
            ];
        } finally {
            $session->close();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function simulateTelegramCommand(int $telegramId, string $text): array
    {
        $user = TelegramUser::query()->where('telegram_id', $telegramId)->first();

        if ($user === null) {
            return [
                'ok' => false,
                'stage' => 'auth',
                'error' => "TelegramUser with telegram_id {$telegramId} not found.",
            ];
        }

        $trimmed = trim($text);
        $parts = preg_split('/\s+/', $trimmed) ?: [];
        $command = strtolower((string) ($parts[0] ?? ''));
        $args = trim(substr($trimmed, strlen($command)));

        if (in_array($command, ['/cek', '/restart'], true)) {
            $query = trim((string) preg_replace('/^onu\b\s*/i', '', $args));
            $resolved = $this->onuNameResolver->resolve($user, $query);

            $preview = [
                'ok' => true,
                'command' => $command,
                'user' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->value],
                'query' => $query,
                'resolver_status' => $resolved['status'],
                'total_matches' => $resolved['total'],
                'suggestions' => $resolved['suggestions'],
                'would_trigger_ondemand_sync' => $resolved['status'] === 'stale_inventory',
                'rendered_commands' => [],
            ];

            if ($resolved['status'] === 'matched' && $resolved['match'] instanceof OnuInventory) {
                $inv = $resolved['match'];
                $device = Device::query()->find($inv->device_id);
                $params = OnuIdentifier::parse($inv->onu_id, $inv->pon_port)->toParams();
                $action = $command === '/cek' ? ActionKey::OnuOptical : ActionKey::OnuReboot;
                $profileAction = $device !== null ? $this->profileResolver->resolveForDevice($device)?->action($action) : null;

                $preview['matched_inventory'] = [
                    'id' => $inv->id,
                    'device_id' => $inv->device_id,
                    'device_name' => $device?->name,
                    'onu_id' => $inv->onu_id,
                    'name' => $inv->name,
                    'status' => $inv->status,
                ];

                if ($profileAction !== null && $profileAction->commands !== []) {
                    $preview['rendered_commands'] = $this->renderer->renderMany($profileAction->commands, $params);
                }
            }

            return $preview;
        }

        return [
            'ok' => true,
            'command' => $command,
            'user' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->value],
            'args' => $args,
            'note' => 'Command parsed in dry-run mode without sending Telegram messages or opening Telnet.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function smokeTest(): array
    {
        $health = $this->health();
        $cacheKey = 'ops:smoke_test:probe';
        $cacheOk = false;

        try {
            Cache::put($cacheKey, 'ok', 10);
            $cacheOk = Cache::get($cacheKey) === 'ok';
            Cache::forget($cacheKey);
        } catch (Throwable) {
            $cacheOk = false;
        }

        return [
            'ok' => ($health['database']['ok'] ?? false) && $cacheOk,
            'database' => $health['database'],
            'cache_ok' => $cacheOk,
            'redis' => $health['redis'],
            'telegram_bot_token_configured' => $this->botTokenResolver->resolveToken() !== null,
            'telegram_webhook_secret_configured' => $this->botTokenResolver->resolveWebhookSecret() !== null,
            'scheduler_last_heartbeat_at' => $health['scheduler']['last_heartbeat_at'],
            'olt_count' => Device::query()->where('type', DeviceType::Olt->value)->count(),
        ];
    }

    /**
     * @return array{ok: bool, latency_ms: int|null, error: string|null}
     */
    private function checkRedis(): array
    {
        $start = hrtime(true);

        try {
            Redis::ping();

            return [
                'ok' => true,
                'latency_ms' => (int) round((hrtime(true) - $start) / 1_000_000),
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'latency_ms' => null,
                'error' => $this->redactor->redact($e->getMessage()),
            ];
        }
    }

    /**
     * @return array{status: string, masters: int}
     */
    private function checkHorizon(): array
    {
        try {
            $masters = app(MasterSupervisorRepository::class)->all();
            $count = count($masters);

            return [
                'status' => $count > 0 ? 'running' : 'inactive',
                'masters' => $count,
            ];
        } catch (Throwable) {
            return [
                'status' => 'unknown',
                'masters' => 0,
            ];
        }
    }

    /**
     * @param  array<int, int>  $sorted
     */
    private function percentile(array $sorted, float $ratio): ?int
    {
        $count = count($sorted);

        if ($count === 0) {
            return null;
        }

        $index = (int) ceil($count * $ratio) - 1;
        $index = max(0, min($count - 1, $index));

        return $sorted[$index];
    }
}

<?php

namespace App\Services\Mcp;

use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Enums\DeviceType;
use App\Models\CommandLog;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Services\Ai\AiLiveContextBuilder;
use App\Services\Ops\OpsInspectorService;
use App\Services\Ops\SecretRedactor;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;
use Throwable;

class McpServer
{
    public const string PROTOCOL_VERSION = '2024-11-05';

    public const string SERVER_NAME = 'ningrat-olt-mcp';

    public const string SERVER_VERSION = '1.0.0';

    public function __construct(
        private readonly OpsInspectorService $ops = new OpsInspectorService,
        private readonly CircuitBreaker $circuitBreaker = new CircuitBreaker,
        private readonly SecretRedactor $redactor = new SecretRedactor,
        private readonly AiLiveContextBuilder $contextBuilder = new AiLiveContextBuilder,
    ) {}

    /**
     * Handle a single decoded JSON-RPC 2.0 message.
     * Returns null for notifications (which must not receive a response).
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|null
     */
    public function handleMessage(array $message): ?array
    {
        $method = isset($message['method']) && is_string($message['method']) ? $message['method'] : '';
        $hasId = array_key_exists('id', $message);
        $id = $message['id'] ?? null;

        if (! $hasId) {
            // Notification (e.g. notifications/initialized) — send no response
            return null;
        }

        return match ($method) {
            'initialize' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'protocolVersion' => self::PROTOCOL_VERSION,
                    'capabilities' => [
                        'tools' => new stdClass,
                    ],
                    'serverInfo' => [
                        'name' => self::SERVER_NAME,
                        'version' => self::SERVER_VERSION,
                    ],
                ],
            ],
            'ping' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => new stdClass,
            ],
            'tools/list' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'tools' => $this->tools(),
                ],
            ],
            'tools/call' => $this->handleToolCall($id, is_array($message['params'] ?? null) ? $message['params'] : []),
            default => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => -32601,
                    'message' => "Method not found: {$method}",
                ],
            ],
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function tools(): array
    {
        return [
            [
                'name' => 'get_system_health',
                'description' => 'Return read-only health summary (DB, Redis, Horizon, device counts, and ONU counts).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass,
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_devices',
                'description' => 'List sanitized OLT/network devices with transport, status, circuit breaker, and sync metadata.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Optional filter matching device name or host'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_onus',
                'description' => 'Search and list ONU inventory records (read-only).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'device_id' => ['type' => 'integer', 'description' => 'Filter by device ID'],
                        'search' => ['type' => 'string', 'description' => 'Filter by name, ONU ID, MAC, or SN'],
                        'status' => ['type' => 'string', 'enum' => ['online', 'offline']],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_offline_onus',
                'description' => 'List offline ONUs along with their offline reason when available.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'device_id' => ['type' => 'integer'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_weak_signal_onus',
                'description' => 'List ONUs whose RX optical power is weaker than the configured threshold.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'device_id' => ['type' => 'integer'],
                        'threshold_dbm' => ['type' => 'number', 'description' => 'Optional RX dBm threshold override'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_command_logs',
                'description' => 'List recent redacted OLT command execution logs.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'device_id' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'enum' => ['success', 'failed', 'cached']],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_app_error_logs',
                'description' => 'List recent redacted Laravel application error logs and failed queue jobs.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'level' => ['type' => 'string', 'enum' => ['all', 'error', 'critical', 'warning'], 'default' => 'all'],
                        'search' => ['type' => 'string', 'description' => 'Optional case-insensitive substring filter'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     server_name: string,
     *     version: string,
     *     protocol_version: string,
     *     command: string,
     *     args: list<string>,
     *     tools: list<array{name: string, description: string}>,
     *     config_snippet: string,
     * }
     */
    public function discoveryInfo(): array
    {
        $command = 'php';
        $args = [base_path('artisan'), 'mcp:serve'];
        $snippet = json_encode([
            'mcpServers' => [
                'ningrat-olt' => [
                    'command' => $command,
                    'args' => $args,
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return [
            'server_name' => self::SERVER_NAME,
            'version' => self::SERVER_VERSION,
            'protocol_version' => self::PROTOCOL_VERSION,
            'command' => $command,
            'args' => $args,
            'tools' => array_map(static fn (array $tool): array => [
                'name' => (string) $tool['name'],
                'description' => (string) $tool['description'],
            ], $this->tools()),
            'config_snippet' => (string) $snippet,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function handleToolCall(mixed $id, array $params): array
    {
        $name = isset($params['name']) && is_string($params['name']) ? $params['name'] : '';
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        try {
            $result = match ($name) {
                'get_system_health' => $this->toolSystemHealth(),
                'list_devices' => $this->toolListDevices($arguments),
                'list_onus' => $this->toolListOnus($arguments),
                'list_offline_onus' => $this->toolListOfflineOnus($arguments),
                'list_weak_signal_onus' => $this->toolListWeakSignalOnus($arguments),
                'list_command_logs' => $this->toolListCommandLogs($arguments),
                'get_app_error_logs' => $this->toolGetAppErrorLogs($arguments),
                default => throw new InvalidArgumentException("Unknown MCP tool: {$name}"),
            };

            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => (string) json_encode($result, JSON_UNESCAPED_SLASHES),
                        ],
                    ],
                    'isError' => false,
                ],
            ];
        } catch (Throwable $e) {
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => $this->redactor->redact($e->getMessage()),
                        ],
                    ],
                    'isError' => true,
                ],
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function toolSystemHealth(): array
    {
        $health = $this->ops->health();
        $rxThreshold = (float) Setting::get('bot.rx_warn_threshold_dbm', -27);

        return [
            'health' => $health,
            'devicesTotal' => Device::query()->where('type', DeviceType::Olt->value)->count(),
            'onusTotal' => OnuInventory::query()->count(),
            'onusOnline' => OnuInventory::query()->whereIn(DB::raw('LOWER(status)'), ['up', 'online', 'normal', 'working', 'activated'])->count(),
            'onusOffline' => OnuInventory::query()->whereIn(DB::raw('LOWER(status)'), ['down', 'offline', 'los', 'dyinggasp', 'dying_gasp', 'deregistered'])->count(),
            'onusWeakSignal' => OnuInventory::query()
                ->whereNotNull('rx_power')
                ->where('rx_power', '<', $rxThreshold)
                ->where('rx_power', '>=', -40)
                ->count(),
            'rxThresholdDbm' => $rxThreshold,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolListDevices(array $args): array
    {
        $limit = $this->boundedLimit($args['limit'] ?? 50);
        $search = isset($args['search']) && is_string($args['search']) ? trim($args['search']) : '';

        $query = Device::query()
            ->with('commandProfile:id,name')
            ->when($search !== '', static function ($q) use ($search): void {
                $like = '%'.strtolower($search).'%';
                $q->where(static function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(host) LIKE ?', [$like]);
                });
            });

        $total = (clone $query)->count();
        $rows = $query->orderBy('name')->limit($limit)->get();

        return [
            'total' => $total,
            'showing' => $rows->count(),
            'devices' => $rows->map(fn (Device $d): array => [
                'id' => $d->id,
                'name' => $d->name,
                'host' => $d->host,
                'port' => $d->port,
                'transport' => $d->transport->value,
                'vendor' => $d->vendor,
                'model' => $d->model,
                'profile' => $d->commandProfile?->name,
                'status' => $d->status->value,
                'isActive' => $d->is_active,
                'circuitBreakerOpen' => ! $this->circuitBreaker->canAttempt($d),
                'lastSyncedAt' => $d->last_synced_at?->toIso8601String(),
                'inventoryStatus' => $d->inventory_status,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolListOnus(array $args): array
    {
        $limit = $this->boundedLimit($args['limit'] ?? 50);
        $deviceId = isset($args['device_id']) && is_numeric($args['device_id']) ? (int) $args['device_id'] : null;
        $search = isset($args['search']) && is_string($args['search']) ? trim($args['search']) : '';
        $status = isset($args['status']) && is_string($args['status']) ? strtolower(trim($args['status'])) : '';

        $query = OnuInventory::query()
            ->with('device:id,name')
            ->when($deviceId !== null, static fn ($q) => $q->where('device_id', $deviceId))
            ->when($search !== '', static function ($q) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';
                $q->where(static function ($inner) use ($like): void {
                    $inner->where('name_normalized', 'like', $like)
                        ->orWhereRaw('LOWER(onu_id) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(mac) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(sn) LIKE ?', [$like]);
                });
            })
            ->when($status === 'online', static fn ($q) => $q->whereIn(DB::raw('LOWER(status)'), ['up', 'online', 'normal', 'working', 'activated']))
            ->when($status === 'offline', static fn ($q) => $q->whereIn(DB::raw('LOWER(status)'), ['down', 'offline', 'los', 'dyinggasp', 'dying_gasp', 'deregistered']));

        $total = (clone $query)->count();
        $rows = $query->orderBy('device_id')->orderBy('onu_id')->limit($limit)->get();

        return [
            'total' => $total,
            'showing' => $rows->count(),
            'onus' => $rows->map(static fn (OnuInventory $row): array => [
                'id' => $row->id,
                'deviceId' => $row->device_id,
                'deviceName' => $row->device?->name,
                'onuId' => $row->onu_id,
                'ponPort' => $row->pon_port,
                'name' => $row->name,
                'mac' => $row->mac,
                'sn' => $row->sn,
                'status' => $row->status,
                'reason' => $row->reason,
                'rxPower' => $row->rx_power,
                'txPower' => $row->tx_power,
                'distance' => $row->distance,
                'syncedAt' => $row->synced_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolListOfflineOnus(array $args): array
    {
        $args['status'] = 'offline';

        return $this->toolListOnus($args);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolListWeakSignalOnus(array $args): array
    {
        $limit = $this->boundedLimit($args['limit'] ?? 50);
        $deviceId = isset($args['device_id']) && is_numeric($args['device_id']) ? (int) $args['device_id'] : null;
        $threshold = isset($args['threshold_dbm']) && is_numeric($args['threshold_dbm'])
            ? (float) $args['threshold_dbm']
            : (float) Setting::get('bot.rx_warn_threshold_dbm', -27);

        $query = OnuInventory::query()
            ->with('device:id,name')
            ->when($deviceId !== null, static fn ($q) => $q->where('device_id', $deviceId))
            ->whereNotNull('rx_power')
            ->where('rx_power', '<', $threshold)
            ->where('rx_power', '>=', -40);

        $total = (clone $query)->count();
        $rows = $query->orderBy('rx_power')->limit($limit)->get();

        return [
            'thresholdDbm' => $threshold,
            'total' => $total,
            'showing' => $rows->count(),
            'onus' => $rows->map(static fn (OnuInventory $row): array => [
                'id' => $row->id,
                'deviceId' => $row->device_id,
                'deviceName' => $row->device?->name,
                'onuId' => $row->onu_id,
                'name' => $row->name,
                'status' => $row->status,
                'rxPower' => $row->rx_power,
                'txPower' => $row->tx_power,
                'syncedAt' => $row->synced_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolListCommandLogs(array $args): array
    {
        $limit = $this->boundedLimit($args['limit'] ?? 50);
        $deviceId = isset($args['device_id']) && is_numeric($args['device_id']) ? (int) $args['device_id'] : null;
        $status = isset($args['status']) && is_string($args['status']) ? strtolower(trim($args['status'])) : '';

        $query = CommandLog::query()
            ->with('device:id,name')
            ->when($deviceId !== null, static fn ($q) => $q->where('device_id', $deviceId))
            ->when(in_array($status, ['success', 'failed', 'cached'], true), static fn ($q) => $q->where('status', $status));

        $total = (clone $query)->count();
        $rows = $query->latest('created_at')->limit($limit)->get();

        return [
            'total' => $total,
            'showing' => $rows->count(),
            'logs' => $rows->map(fn (CommandLog $log): array => [
                'id' => $log->id,
                'deviceId' => $log->device_id,
                'deviceName' => $log->device?->name,
                'actionKey' => $log->action_key,
                'status' => $log->status,
                'durationMs' => $log->duration_ms,
                'error' => $log->error !== null ? $this->redactor->redact($log->error) : null,
                'createdAt' => $log->created_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function toolGetAppErrorLogs(array $args): array
    {
        $limit = max(1, min(100, is_numeric($args['limit'] ?? null) ? (int) $args['limit'] : 25));
        $level = isset($args['level']) && is_string($args['level']) ? strtolower(trim($args['level'])) : 'all';
        $search = isset($args['search']) && is_string($args['search']) ? trim($args['search']) : '';

        $raw = $this->contextBuilder->recentAppErrorLogs(100);
        $filtered = [];

        foreach ($raw['entries'] as $entry) {
            if ($level !== 'all' && $level !== '') {
                $entryLevel = strtolower($entry['level']);
                $matchesLevel = match ($level) {
                    'critical' => in_array($entryLevel, ['emergency', 'alert', 'critical'], true),
                    'error' => $entryLevel === 'error',
                    'warning' => $entryLevel === 'warning',
                    default => true,
                };

                if (! $matchesLevel) {
                    continue;
                }
            }

            if ($search !== '' && stripos($entry['message'], $search) === false) {
                continue;
            }

            $filtered[] = $entry;
        }

        $entries = array_slice($filtered, 0, $limit);

        return [
            'total_matched' => count($filtered),
            'showing' => count($entries),
            'entries' => $entries,
            'failed_jobs' => $this->ops->queueInspect(10)['failed_jobs'],
        ];
    }

    private function boundedLimit(mixed $raw): int
    {
        $value = is_numeric($raw) ? (int) $raw : 50;

        return max(1, min(200, $value));
    }
}

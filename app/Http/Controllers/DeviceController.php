<?php

namespace App\Http\Controllers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\HisfocusWebDriver;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Enums\DeviceStatus;
use App\Enums\DeviceTransport;
use App\Enums\DeviceType;
use App\Http\Requests\DeviceRequest;
use App\Jobs\RefreshDeviceLiveInfoJob;
use App\Models\CommandLog;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\TelegramUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DeviceController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $vendor = (string) $request->query('vendor', '');
        $groupId = $request->query('group_id');
        $type = (string) $request->query('type', '');

        $allowedSorts = ['name', 'host', 'vendor', 'type', 'status', 'last_seen_at'];
        $sort = in_array((string) $request->query('sort'), $allowedSorts, true)
            ? (string) $request->query('sort')
            : 'name';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        $devices = Device::query()
            ->with(['group:id,name', 'commandProfile:id,name'])
            ->when($search !== '', static function ($query) use ($search): void {
                $like = '%'.strtolower($search).'%';
                $query->where(static function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(host) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(vendor) LIKE ?', [$like]);
                });
            })
            ->when($status !== '', static fn ($query) => $query->where('status', $status))
            ->when($vendor !== '', static fn ($query) => $query->where('vendor', $vendor))
            ->when($groupId !== null && $groupId !== '', static fn ($query) => $query->where('group_id', (int) $groupId))
            ->when($type !== '', static fn ($query) => $query->where('type', $type))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (Device $device): array => [
                'id' => $device->id,
                'name' => $device->name,
                'host' => $device->host,
                'port' => $device->port,
                'transport' => $device->transport->value,
                'type' => $device->type->value,
                'vendor' => $device->vendor,
                'model' => $device->model,
                'status' => $device->status->value,
                'is_active' => $device->is_active,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'group' => $device->group ? [
                    'id' => $device->group->id,
                    'name' => $device->group->name,
                ] : null,
                'command_profile' => $device->commandProfile ? [
                    'id' => $device->commandProfile->id,
                    'name' => $device->commandProfile->name,
                ] : null,
            ]);

        $groups = DeviceGroup::query()->orderBy('name')->get(['id', 'name']);
        $vendors = Device::query()
            ->whereNotNull('vendor')
            ->distinct()
            ->orderBy('vendor')
            ->pluck('vendor')
            ->values();

        return Inertia::render('devices/Index', [
            'devices' => $devices,
            'groups' => $groups,
            'vendors' => $vendors,
            'statuses' => array_map(static fn (DeviceStatus $s): array => ['value' => $s->value, 'label' => $s->label()], DeviceStatus::cases()),
            'types' => array_map(static fn (DeviceType $t): array => ['value' => $t->value, 'label' => $t->label()], DeviceType::cases()),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'vendor' => $vendor,
                'group_id' => $groupId !== null ? (string) $groupId : '',
                'type' => $type,
                'sort' => $sort,
                'direction' => $direction,
            ],
        ]);
    }

    public function bulkStatus(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:devices,id'],
            'is_active' => ['required', 'boolean'],
        ]);

        Device::query()
            ->whereIn('id', $validated['ids'])
            ->update(['is_active' => (bool) $validated['is_active']]);

        $verb = $validated['is_active'] ? 'activated' : 'deactivated';

        return back()->with('success', count($validated['ids'])." device(s) {$verb}.");
    }

    public function show(Request $request, Device $device, ActionService $actionService, CircuitBreaker $circuitBreaker): Response
    {
        $device->load(['group:id,name', 'commandProfile']);

        $recentLogs = CommandLog::query()
            ->where('device_id', $device->id)
            ->latest('created_at')
            ->limit(15)
            ->get()
            ->map(static fn (CommandLog $log): array => [
                'id' => $log->id,
                'action_key' => $log->action_key,
                'command' => $log->command,
                'status' => $log->status,
                'duration_ms' => $log->duration_ms,
                'error' => $log->error,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        $scopedUsers = TelegramUser::query()
            ->where(static function ($query) use ($device): void {
                $query->whereHas('devices', static fn ($q) => $q->where('devices.id', $device->id));

                if ($device->group_id !== null) {
                    $query->orWhereHas('deviceGroups', static fn ($q) => $q->where('device_groups.id', $device->group_id));
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'role', 'status']);

        $forceFresh = $request->boolean('fresh');
        $cbState = $circuitBreaker->state($device);

        return Inertia::render('devices/Show', [
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
                'host' => $device->host,
                'port' => $device->port,
                'transport' => $device->transport->value,
                'type' => $device->type->value,
                'vendor' => $device->vendor,
                'model' => $device->model,
                'status' => $device->status->value,
                'is_active' => $device->is_active,
                'max_sessions' => $device->max_sessions,
                'tags' => $device->tags ?? [],
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'last_error' => $device->last_error,
                'last_synced_at' => $device->last_synced_at?->toIso8601String(),
                'inventory_status' => $device->inventory_status,
                'last_sync_duration_ms' => $device->last_sync_duration_ms,
                'last_sync_error' => $device->last_sync_error,
                'circuit_breaker' => [
                    'open' => ! $circuitBreaker->canAttempt($device),
                    'failures' => $cbState['failures'],
                    'next_probe_at' => $cbState['next_probe_at'],
                ],
                'group' => $device->group ? ['id' => $device->group->id, 'name' => $device->group->name] : null,
                'command_profile' => $device->commandProfile ? ['id' => $device->commandProfile->id, 'name' => $device->commandProfile->name] : null,
            ],
            'recentLogs' => $recentLogs,
            'scopedUsers' => $scopedUsers->map(static fn (TelegramUser $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'role' => $u->role->value,
                'status' => $u->status->value,
            ]),
            'liveInfo' => Inertia::defer(static function () use ($actionService, $device, $forceFresh, $request): array {
                $snapshotKey = RefreshDeviceLiveInfoJob::snapshotKey($device->id);
                $pendingKey = RefreshDeviceLiveInfoJob::pendingKey($device->id);

                if ($forceFresh) {
                    Cache::forget($snapshotKey);
                    Cache::forget($pendingKey);
                }

                if (! $forceFresh) {
                    $snapshot = Cache::get($snapshotKey);

                    if (is_array($snapshot) && isset($snapshot['stored_at'])) {
                        return [
                            'success' => (bool) ($snapshot['success'] ?? false),
                            'data' => is_array($snapshot['data'] ?? null) ? $snapshot['data'] : [],
                            'partial' => (bool) ($snapshot['partial'] ?? false),
                            'cached' => true,
                            'age_seconds' => max(0, Date::now()->getTimestamp() - (int) $snapshot['stored_at']),
                            'refreshing' => false,
                            'error' => isset($snapshot['error']) && is_string($snapshot['error']) ? $snapshot['error'] : null,
                        ];
                    }

                    $cached = $actionService->peekCached($device, ActionKey::DeviceInfo, []);

                    if ($cached !== null) {
                        $serialized = $cached->toArray();

                        return [
                            'success' => $cached->success,
                            'data' => is_array($serialized['data']) ? $serialized['data'] : [],
                            'partial' => $cached->partial,
                            'cached' => true,
                            'age_seconds' => $cached->ageSeconds,
                            'refreshing' => false,
                            'error' => $cached->error,
                        ];
                    }
                }

                if ($device->usesWebTransport()) {
                    try {
                        $result = $actionService->run($device, ActionKey::DeviceInfo, [], $request->user(), $forceFresh);
                        $serialized = $result->toArray();
                        $data = is_array($serialized['data']) ? $serialized['data'] : [];

                        Cache::put($snapshotKey, [
                            'success' => $result->success,
                            'data' => $data,
                            'partial' => $result->partial,
                            'error' => $result->error,
                            'stored_at' => Date::now()->getTimestamp(),
                        ], 300);

                        return [
                            'success' => $result->success,
                            'data' => $data,
                            'partial' => $result->partial,
                            'cached' => false,
                            'age_seconds' => 0,
                            'refreshing' => false,
                            'error' => $result->error,
                        ];
                    } catch (Throwable $e) {
                        Cache::put($snapshotKey, [
                            'success' => false,
                            'data' => [],
                            'partial' => false,
                            'error' => $e->getMessage(),
                            'stored_at' => Date::now()->getTimestamp(),
                        ], 60);

                        return [
                            'success' => false,
                            'data' => [],
                            'partial' => false,
                            'cached' => false,
                            'age_seconds' => 0,
                            'refreshing' => false,
                            'error' => $e->getMessage(),
                        ];
                    }
                }

                if (Cache::add($pendingKey, true, 60)) {
                    RefreshDeviceLiveInfoJob::dispatch($device->id);
                }

                return [
                    'success' => false,
                    'data' => [],
                    'partial' => false,
                    'cached' => false,
                    'age_seconds' => 0,
                    'refreshing' => true,
                    'error' => null,
                ];
            }),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('devices/Create', $this->formOptions());
    }

    public function store(DeviceRequest $request): RedirectResponse
    {
        $data = $request->validated();
        unset($data['clear_enable_password'], $data['clear_web_password']);

        if (! isset($data['web_password']) || $data['web_password'] === '') {
            unset($data['web_password']);
        }

        $device = Device::query()->create($data);

        return redirect()
            ->route('devices.edit', $device)
            ->with('success', "Device '{$device->name}' created.");
    }

    public function edit(Device $device): Response
    {
        return Inertia::render('devices/Edit', [
            ...$this->formOptions(),
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
                'host' => $device->host,
                'port' => $device->port,
                'transport' => $device->transport->value,
                'web_port' => $device->web_port,
                'type' => $device->type->value,
                'vendor' => $device->vendor,
                'model' => $device->model,
                'command_profile_id' => $device->command_profile_id,
                'group_id' => $device->group_id,
                'driver' => $device->driver,
                'username' => $device->username,
                'has_enable_password' => $device->enable_password !== null && $device->enable_password !== '',
                'web_username' => $device->web_username,
                'has_web_password' => $device->web_password !== null && $device->web_password !== '',
                'max_sessions' => $device->max_sessions,
                'is_active' => $device->is_active,
                'tags' => $device->tags ?? [],
                'status' => $device->status->value,
            ],
        ]);
    }

    public function update(DeviceRequest $request, Device $device): RedirectResponse
    {
        $data = $request->validated();
        $clearEnable = (bool) ($data['clear_enable_password'] ?? false);
        $clearWeb = (bool) ($data['clear_web_password'] ?? false);
        unset($data['clear_enable_password'], $data['clear_web_password']);

        if (! isset($data['password']) || $data['password'] === '') {
            unset($data['password']);
        }

        if ($clearEnable) {
            $data['enable_password'] = null;
        } elseif (! isset($data['enable_password']) || $data['enable_password'] === '') {
            unset($data['enable_password']);
        }

        if ($clearWeb) {
            $data['web_password'] = null;
        } elseif (! isset($data['web_password']) || $data['web_password'] === '') {
            unset($data['web_password']);
        }

        $device->update($data);

        return back()->with('success', "Device '{$device->name}' updated.");
    }

    public function destroy(Device $device): RedirectResponse
    {
        $name = $device->name;
        $device->delete();

        return redirect()
            ->route('devices.index')
            ->with('success', "Device '{$name}' deleted.");
    }

    public function resetBreaker(Request $request, Device $device, CircuitBreaker $circuitBreaker): RedirectResponse
    {
        $circuitBreaker->reset($device);

        $device->forceFill([
            'status' => $device->last_seen_at !== null ? DeviceStatus::Online : DeviceStatus::Unknown,
            'last_error' => null,
        ])->save();

        $actor = $request->user();

        CommandLog::query()->create([
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'device_id' => $device->id,
            'action_key' => 'breaker.reset',
            'command' => 'devices.reset-breaker',
            'status' => 'success',
            'duration_ms' => 0,
        ]);

        return back()->with('success', "Circuit breaker reset for {$device->name}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'groups' => DeviceGroup::query()->orderBy('name')->get(['id', 'name']),
            'profiles' => CommandProfile::query()->orderBy('name')->get(['id', 'name', 'vendor']),
            'types' => array_map(
                static fn (DeviceType $t): array => ['value' => $t->value, 'label' => $t->label()],
                DeviceType::cases(),
            ),
            'transports' => array_map(
                static fn (DeviceTransport $t): array => ['value' => $t->value, 'label' => $t->label()],
                DeviceTransport::cases(),
            ),
            'drivers' => [
                ['value' => '', 'label' => 'ProfileDriver (Default)'],
                ['value' => HisfocusWebDriver::class, 'label' => 'HisfocusWebDriver (HTTP)'],
            ],
        ];
    }
}

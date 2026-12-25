<?php

namespace App\Http\Controllers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OnuIdentifier;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetSlotTimeoutException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Enums\DeviceType;
use App\Jobs\SyncOnuInventoryJob;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OnuInventoryController extends Controller
{
    /** @var array<int, string> */
    private const array ONLINE_STATUSES = ['up', 'online', 'normal', 'working', 'activated'];

    /** @var array<int, string> */
    private const array OFFLINE_STATUSES = ['down', 'offline', 'los', 'dyinggasp', 'dying_gasp', 'deregistered'];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $deviceId = $request->query('device_id');
        $ponPort = trim((string) $request->query('pon_port', ''));
        $status = (string) $request->query('status', '');
        $signal = (string) $request->query('signal', '');

        $allowedSorts = ['onu_id', 'name', 'status', 'rx_power', 'tx_power', 'distance', 'synced_at'];
        $sort = in_array((string) $request->query('sort'), $allowedSorts, true)
            ? (string) $request->query('sort')
            : 'onu_id';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        $rxThreshold = (float) Setting::get('bot.rx_warn_threshold_dbm', -27);

        $baseQuery = $this->filteredQuery($search, $deviceId, $ponPort, $status, $signal, $rxThreshold);

        $onus = (clone $baseQuery)
            ->with(['device:id,name,host'])
            ->orderBy($sort, $direction)
            ->paginate(25)
            ->withQueryString()
            ->through(static fn (OnuInventory $onu): array => [
                'id' => $onu->id,
                'device' => $onu->device !== null
                    ? ['id' => $onu->device->id, 'name' => $onu->device->name, 'host' => $onu->device->host]
                    : null,
                'onu_id' => $onu->onu_id,
                'pon_port' => $onu->pon_port,
                'sn' => $onu->sn,
                'mac' => $onu->mac,
                'name' => $onu->name,
                'status' => $onu->status,
                'rx_power' => $onu->rx_power,
                'tx_power' => $onu->tx_power,
                'distance' => $onu->distance,
                'reason' => $onu->reason,
                'synced_at' => $onu->synced_at?->toIso8601String(),
            ]);

        $statsQuery = OnuInventory::query()
            ->when($deviceId !== null && $deviceId !== '', static fn ($q) => $q->where('device_id', (int) $deviceId));

        $totalCount = (clone $statsQuery)->count();
        $onlineCount = (clone $statsQuery)->whereIn(DB::raw('LOWER(status)'), self::ONLINE_STATUSES)->count();
        $offlineCount = (clone $statsQuery)->whereIn(DB::raw('LOWER(status)'), self::OFFLINE_STATUSES)->count();
        $weakCount = (clone $statsQuery)
            ->whereNotNull('rx_power')
            ->where('rx_power', '<', $rxThreshold)
            ->where('rx_power', '>=', -40)
            ->count();

        $olts = Device::query()
            ->where('type', DeviceType::Olt->value)
            ->withCount('onuInventories')
            ->orderBy('name')
            ->get(['id', 'name', 'host', 'is_active', 'last_synced_at'])
            ->map(static fn (Device $d): array => [
                'id' => $d->id,
                'name' => $d->name,
                'host' => $d->host,
                'is_active' => $d->is_active,
                'last_synced_at' => $d->last_synced_at?->toIso8601String(),
                'onu_count' => (int) $d->onu_inventories_count,
            ])
            ->all();

        $ponPorts = OnuInventory::query()
            ->when($deviceId !== null && $deviceId !== '', static fn ($q) => $q->where('device_id', (int) $deviceId))
            ->whereNotNull('pon_port')
            ->distinct()
            ->orderBy('pon_port')
            ->pluck('pon_port')
            ->values()
            ->all();

        return Inertia::render('onu-inventory/Index', [
            'onus' => $onus,
            'olts' => $olts,
            'ponPorts' => $ponPorts,
            'rxThreshold' => $rxThreshold,
            'stats' => [
                'total' => $totalCount,
                'online' => $onlineCount,
                'offline' => $offlineCount,
                'weak' => $weakCount,
            ],
            'filters' => [
                'search' => $search,
                'device_id' => $deviceId !== null ? (string) $deviceId : '',
                'pon_port' => $ponPort,
                'status' => $status,
                'signal' => $signal,
                'sort' => $sort,
                'direction' => $direction,
            ],
        ]);
    }

    public function sync(Request $request, ActionService $actionService): RedirectResponse
    {
        $validated = $request->validate([
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'immediate' => ['nullable', 'boolean'],
        ]);

        $deviceId = isset($validated['device_id']) ? (int) $validated['device_id'] : null;
        $immediate = (bool) ($validated['immediate'] ?? false);

        if ($immediate) {
            @set_time_limit(120);
            $job = new SyncOnuInventoryJob($deviceId);

            if ($deviceId !== null) {
                $device = Device::query()->findOrFail($deviceId);

                try {
                    $count = $job->syncDevice($device, $actionService);

                    return back()->with('success', "Fetched {$count} ONUs from '{$device->name}'.");
                } catch (Throwable $e) {
                    return back()->with('error', "Failed to fetch ONUs from '{$device->name}': {$e->getMessage()}");
                }
            }

            $devices = Device::query()
                ->where('is_active', true)
                ->where('type', DeviceType::Olt->value)
                ->get();

            $totalOnus = 0;
            $succeeded = 0;

            foreach ($devices as $device) {
                try {
                    $totalOnus += $job->syncDevice($device, $actionService);
                    $succeeded++;
                } catch (Throwable) {
                    // Continue syncing remaining OLTs
                }
            }

            return back()->with('success', "Fetched {$totalOnus} ONUs from {$succeeded}/{$devices->count()} active OLTs.");
        }

        SyncOnuInventoryJob::dispatch($deviceId);

        if ($deviceId !== null) {
            $device = Device::query()->find($deviceId, ['id', 'name']);

            return back()->with('success', "ONU inventory sync queued for '{$device?->name}'.");
        }

        return back()->with('success', 'ONU inventory sync queued for all active OLTs.');
    }

    public function export(Request $request): HttpResponse
    {
        $search = trim((string) $request->query('search', ''));
        $deviceId = $request->query('device_id');
        $ponPort = trim((string) $request->query('pon_port', ''));
        $status = (string) $request->query('status', '');
        $signal = (string) $request->query('signal', '');
        $rxThreshold = (float) Setting::get('bot.rx_warn_threshold_dbm', -27);

        $rows = $this->filteredQuery($search, $deviceId, $ponPort, $status, $signal, $rxThreshold)
            ->with(['device:id,name'])
            ->orderBy('device_id')
            ->orderBy('onu_id')
            ->limit(10000)
            ->get();

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['OLT', 'PON Port', 'ONU ID', 'Name', 'MAC', 'SN', 'Status', 'Rx Power (dBm)', 'Tx Power (dBm)', 'Distance (m)', 'Reason', 'Synced At']);

        foreach ($rows as $row) {
            fputcsv($handle, [
                $row->device?->name ?? '',
                $row->pon_port ?? '',
                $row->onu_id,
                $row->name ?? '',
                $row->mac ?? '',
                $row->sn ?? '',
                $row->status ?? '',
                $row->rx_power !== null ? (string) $row->rx_power : '',
                $row->tx_power !== null ? (string) $row->tx_power : '',
                $row->distance !== null ? (string) $row->distance : '',
                $row->reason ?? '',
                $row->synced_at?->toIso8601String() ?? '',
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="onu-inventory.csv"',
        ]);
    }

    public function check(Request $request, OnuInventory $onuInventory, ActionService $actionService): JsonResponse
    {
        $onuInventory->loadMissing('device');
        $device = $onuInventory->device;

        if ($device === null) {
            return response()->json([
                'ok' => false,
                'is_last_known' => true,
                'error' => 'OLT device not found for this ONU.',
            ], 404);
        }

        @set_time_limit(60);

        $params = OnuIdentifier::parse($onuInventory->onu_id, $onuInventory->pon_port)->toParams();
        $start = hrtime(true);
        $ok = true;
        $isLastKnown = false;
        $error = null;
        $optical = null;
        $liveStatus = null;
        $liveReason = null;

        try {
            $results = $actionService->runMany(
                device: $device,
                requests: [
                    ['action' => ActionKey::OnuOptical, 'params' => $params],
                    ['action' => ActionKey::OnuFind, 'params' => ['query' => $onuInventory->onu_id]],
                ],
                actor: $request->user(),
                forceFresh: $request->boolean('force_fresh', true),
            );

            $optResult = $results[ActionKey::OnuOptical->value] ?? null;

            if ($optResult !== null) {
                if ($optResult->data instanceof OpticalInfo) {
                    $optical = $optResult->data;
                } elseif (is_array($optResult->data)) {
                    $optical = OpticalInfo::fromArray($optResult->data);
                }

                if ($optical?->status !== null) {
                    $liveStatus = $optical->status;
                }

                if ($optical?->reason !== null && trim($optical->reason) !== '') {
                    $liveReason = trim($optical->reason);
                }
            }

            if ($liveStatus === null || $liveReason === null) {
                $findResult = $results[ActionKey::OnuFind->value] ?? null;

                if ($findResult !== null && is_array($findResult->data) && isset($findResult->data[0])) {
                    $first = $findResult->data[0];
                    $onu = $first instanceof Onu ? $first : (is_array($first) ? Onu::fromArray($first) : null);

                    if ($liveStatus === null && $onu?->status !== null) {
                        $liveStatus = $onu->status;
                    }

                    if ($liveReason === null && $onu?->reason !== null && trim($onu->reason) !== '') {
                        $liveReason = trim($onu->reason);
                    }
                }
            }

            if ($liveStatus === null && $optical !== null && $this->hasValidOpticalReading($optical)) {
                $liveStatus = 'Online';
            }

            $effectiveStatus = $liveStatus ?? $onuInventory->status;
            $isOnline = $this->isOnlineStatus($effectiveStatus);
            $isOffline = $this->isOfflineStatus($effectiveStatus);

            if ($isOffline && $liveReason === null && ! $device->usesWebTransport()) {
                $driver = app(DriverResolver::class)->resolve($device);

                if ($driver->supports($device, ActionKey::OnuOffline)) {
                    try {
                        $offlineResult = $actionService->run(
                            device: $device,
                            action: ActionKey::OnuOffline,
                            params: [],
                            actor: $request->user(),
                            forceFresh: false,
                        );

                        if (is_array($offlineResult->data)) {
                            foreach ($offlineResult->data as $item) {
                                $off = $item instanceof Onu ? $item : (is_array($item) ? Onu::fromArray($item) : null);

                                if ($off !== null && $off->id === $onuInventory->onu_id && $off->reason !== null && trim($off->reason) !== '') {
                                    $liveReason = trim($off->reason);

                                    break;
                                }
                            }
                        }
                    } catch (Throwable) {
                        // Best-effort offline reason lookup
                    }
                }
            }

            if ($optical === null && $liveStatus === null) {
                $isLastKnown = true;
            } else {
                $updates = ['synced_at' => Date::now()];

                if ($optical?->rxPower !== null) {
                    $updates['rx_power'] = $optical->rxPower;
                }

                if ($optical?->txPower !== null) {
                    $updates['tx_power'] = $optical->txPower;
                }

                if ($liveStatus !== null) {
                    $updates['status'] = $liveStatus;
                }

                if ($isOnline) {
                    $updates['reason'] = null;
                } elseif ($liveReason !== null) {
                    $updates['reason'] = $liveReason;
                }

                $onuInventory->update($updates);
                $onuInventory->refresh();
            }
        } catch (Throwable $e) {
            $ok = false;
            $isLastKnown = true;
            $error = $e->getMessage();
        }

        $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);
        $resolvedStatus = $liveStatus ?? $onuInventory->status;
        $resolvedIsOnline = $this->isOnlineStatus($resolvedStatus);

        return response()->json([
            'ok' => $ok,
            'is_last_known' => $isLastKnown,
            'duration_ms' => $durationMs,
            'error' => $error,
            'onu' => [
                'id' => $onuInventory->id,
                'device_name' => $device->name,
                'onu_id' => $onuInventory->onu_id,
                'pon_port' => $onuInventory->pon_port,
                'name' => $onuInventory->name,
                'mac' => $onuInventory->mac,
                'sn' => $onuInventory->sn,
                'status' => $resolvedStatus,
                'reason' => $resolvedIsOnline ? null : ($liveReason ?? $onuInventory->reason),
                'rx_power' => $optical?->rxPower ?? $onuInventory->rx_power,
                'tx_power' => $optical?->txPower ?? $onuInventory->tx_power,
                'temperature' => $optical?->temperature,
                'voltage' => $optical?->voltage,
                'bias_current' => $optical?->biasCurrent,
                'distance' => $onuInventory->distance,
                'synced_at' => $onuInventory->synced_at?->toIso8601String(),
            ],
        ]);
    }

    public function restart(Request $request, OnuInventory $onuInventory, ActionService $actionService): JsonResponse
    {
        $onuInventory->loadMissing('device');
        $device = $onuInventory->device;

        if ($device === null) {
            return response()->json([
                'ok' => false,
                'error' => 'OLT device not found for this ONU.',
            ], 404);
        }

        @set_time_limit(60);

        $params = OnuIdentifier::parse($onuInventory->onu_id, $onuInventory->pon_port)->toParams();
        $start = hrtime(true);

        try {
            $result = $actionService->run(
                device: $device,
                action: ActionKey::OnuReboot,
                params: $params,
                actor: $request->user(),
                forceFresh: true,
            );
        } catch (ActionNotSupportedException) {
            return response()->json([
                'ok' => false,
                'duration_ms' => (int) round((hrtime(true) - $start) / 1_000_000),
                'error' => "Restart ONU is not supported on {$device->name}.",
            ], 422);
        } catch (TelnetSlotTimeoutException) {
            return response()->json([
                'ok' => false,
                'duration_ms' => (int) round((hrtime(true) - $start) / 1_000_000),
                'error' => 'OLT is busy executing another request. Please try again.',
            ], 503);
        } catch (TelnetTimeoutException) {
            return response()->json([
                'ok' => false,
                'duration_ms' => (int) round((hrtime(true) - $start) / 1_000_000),
                'error' => 'Timed out waiting for OLT response.',
            ], 504);
        } catch (TelnetConnectionException|CircuitBreakerOpenException $e) {
            return response()->json([
                'ok' => false,
                'duration_ms' => (int) round((hrtime(true) - $start) / 1_000_000),
                'error' => $e->getMessage() !== '' ? $e->getMessage() : 'OLT is unreachable.',
            ], 503);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'duration_ms' => (int) round((hrtime(true) - $start) / 1_000_000),
                'error' => $e->getMessage() !== '' ? $e->getMessage() : 'Failed to restart ONU.',
            ], 500);
        }

        $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

        if (! $result->success) {
            return response()->json([
                'ok' => false,
                'duration_ms' => $durationMs,
                'error' => $result->error ?: 'Device reported restart command failure.',
            ], 422);
        }

        $label = ($onuInventory->name !== null && trim($onuInventory->name) !== '')
            ? "{$onuInventory->name} ({$onuInventory->onu_id})"
            : $onuInventory->onu_id;

        return response()->json([
            'ok' => true,
            'duration_ms' => $durationMs,
            'message' => "Restart command sent to {$label}.",
        ]);
    }

    /**
     * @return Builder<OnuInventory>
     */
    private function filteredQuery(
        string $search,
        mixed $deviceId,
        string $ponPort,
        string $status,
        string $signal,
        float $rxThreshold,
    ): Builder {
        return OnuInventory::query()
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';
                $query->where(static function (Builder $inner) use ($like): void {
                    $inner->where('name_normalized', 'like', $like)
                        ->orWhereRaw('LOWER(onu_id) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(mac) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(sn) LIKE ?', [$like])
                        ->orWhereHas('device', static fn (Builder $d) => $d->whereRaw('LOWER(name) LIKE ?', [$like]));
                });
            })
            ->when($deviceId !== null && $deviceId !== '', static fn (Builder $q) => $q->where('device_id', (int) $deviceId))
            ->when($ponPort !== '', static fn (Builder $q) => $q->where('pon_port', $ponPort))
            ->when($status === 'online', static fn (Builder $q) => $q->whereIn(DB::raw('LOWER(status)'), self::ONLINE_STATUSES))
            ->when($status === 'offline', static fn (Builder $q) => $q->whereIn(DB::raw('LOWER(status)'), self::OFFLINE_STATUSES))
            ->when($signal === 'weak', static fn (Builder $q) => $q->whereNotNull('rx_power')->where('rx_power', '<', $rxThreshold)->where('rx_power', '>=', -40))
            ->when($signal === 'good', static fn (Builder $q) => $q->whereNotNull('rx_power')->where('rx_power', '>=', $rxThreshold)->where('rx_power', '<=', 0))
            ->when($signal === 'unknown', static fn (Builder $q) => $q->where(static function (Builder $inner): void {
                $inner->whereNull('rx_power')->orWhere('rx_power', '>', 0)->orWhere('rx_power', '<', -40);
            }));
    }

    private function isOnlineStatus(?string $status): bool
    {
        return in_array(mb_strtolower(trim((string) $status)), self::ONLINE_STATUSES, true);
    }

    private function hasValidOpticalReading(OpticalInfo $optical): bool
    {
        $validRx = $optical->rxPower !== null && $optical->rxPower >= -40.0 && $optical->rxPower <= 0.0;
        $validTx = $optical->txPower !== null && $optical->txPower >= -40.0 && $optical->txPower <= 10.0;

        return $validRx || $validTx;
    }

    private function isOfflineStatus(?string $status): bool
    {
        $lower = mb_strtolower(trim((string) $status));

        if ($lower === '') {
            return false;
        }

        return in_array($lower, self::OFFLINE_STATUSES, true)
            || str_contains($lower, 'off')
            || str_contains($lower, 'los')
            || str_contains($lower, 'dying');
    }
}

<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\PonPort;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\OnuInventory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncOnuInventoryJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly ?int $deviceId = null,
    ) {
        $this->onQueue('telnet-bulk');
    }

    public function handle(ActionService $actionService): void
    {
        $devices = Device::query()
            ->where('is_active', true)
            ->where('type', DeviceType::Olt->value)
            ->when($this->deviceId !== null, fn ($q) => $q->where('id', $this->deviceId))
            ->get();

        foreach ($devices as $device) {
            $start = hrtime(true);

            try {
                $this->syncDevice($device, $actionService);
            } catch (Throwable $e) {
                $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

                $device->forceFill([
                    'inventory_status' => 'failed',
                    'last_sync_duration_ms' => $durationMs,
                    'last_sync_error' => mb_substr($e->getMessage(), 0, 500),
                ])->save();

                Log::warning('ONU inventory sync failed for device', [
                    'device_id' => $device->id,
                    'device_name' => $device->name,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function syncDevice(Device $device, ActionService $actionService, ?ProfileResolver $profileResolver = null): int
    {
        $start = hrtime(true);
        $resolver = $profileResolver ?? new ProfileResolver;
        $rawItems = $this->fetchOnuItems($device, $actionService, $resolver);

        $now = Date::now();
        $rowsByOnuId = [];

        foreach ($rawItems as $item) {
            $onu = $item instanceof Onu ? $item : (is_array($item) ? Onu::fromArray($item) : null);

            if ($onu === null || $onu->id === '') {
                continue;
            }

            $rowsByOnuId[$onu->id] = [
                'device_id' => $device->id,
                'onu_id' => $onu->id,
                'pon_port' => $onu->ponPort,
                'sn' => $onu->sn,
                'mac' => $onu->mac,
                'name' => $onu->name,
                'name_normalized' => OnuInventory::normalizeName($onu->name),
                'status' => $onu->status,
                'rx_power' => $onu->rxPower,
                'tx_power' => $onu->txPower,
                'distance' => $onu->distance,
                'reason' => $this->isOnlineStatus($onu->status) ? null : $onu->reason,
                'synced_at' => $now,
                'missing_since' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $rowsByOnuId = $this->enrichOfflineReasons($device, $actionService, $rowsByOnuId);

        $rows = array_values($rowsByOnuId);

        foreach (array_chunk($rows, 500) as $chunk) {
            OnuInventory::query()->upsert(
                $chunk,
                ['device_id', 'onu_id'],
                [
                    'pon_port',
                    'sn',
                    'mac',
                    'name',
                    'name_normalized',
                    'status',
                    'rx_power',
                    'tx_power',
                    'distance',
                    'reason',
                    'synced_at',
                    'missing_since',
                    'updated_at',
                ],
            );
        }

        if ($rowsByOnuId !== []) {
            OnuInventory::query()
                ->where('device_id', $device->id)
                ->whereNotIn('onu_id', array_keys($rowsByOnuId))
                ->whereNull('missing_since')
                ->update(['missing_since' => $now]);
        }

        OnuInventory::query()
            ->where('device_id', $device->id)
            ->whereNotNull('missing_since')
            ->where('missing_since', '<', $now->subDays(7))
            ->delete();

        $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

        $device->forceFill([
            'last_synced_at' => $now,
            'inventory_status' => 'ok',
            'last_sync_duration_ms' => $durationMs,
            'last_sync_error' => null,
        ])->save();

        return count($rows);
    }

    /**
     * @param  array<string, array<string, mixed>>  $rowsByOnuId
     * @return array<string, array<string, mixed>>
     */
    private function enrichOfflineReasons(Device $device, ActionService $actionService, array $rowsByOnuId): array
    {
        if ($device->usesWebTransport()) {
            return $rowsByOnuId;
        }

        $needsOfflineReason = false;

        foreach ($rowsByOnuId as $row) {
            $status = is_string($row['status'] ?? null) ? $row['status'] : null;

            if ($this->isOfflineStatus($status) && ($row['reason'] ?? null) === null) {
                $needsOfflineReason = true;

                break;
            }
        }

        if (! $needsOfflineReason) {
            return $rowsByOnuId;
        }

        $driver = app(DriverResolver::class)->resolve($device);

        if (! $driver->supports($device, ActionKey::OnuOffline)) {
            return $rowsByOnuId;
        }

        try {
            $offlineResult = $actionService->run($device, ActionKey::OnuOffline, [], forceFresh: true);
        } catch (Throwable) {
            return $rowsByOnuId;
        }

        if (! is_array($offlineResult->data)) {
            return $rowsByOnuId;
        }

        foreach ($offlineResult->data as $item) {
            $off = $item instanceof Onu ? $item : (is_array($item) ? Onu::fromArray($item) : null);

            if ($off === null || $off->id === '' || ! isset($rowsByOnuId[$off->id])) {
                continue;
            }

            if ($off->reason !== null && trim($off->reason) !== '') {
                $rowsByOnuId[$off->id]['reason'] = trim($off->reason);
            }

            $existingStatus = $rowsByOnuId[$off->id]['status'] ?? null;

            if (! is_string($existingStatus) || trim($existingStatus) === '') {
                $rowsByOnuId[$off->id]['status'] = $off->status ?? 'Offline';
            }
        }

        return $rowsByOnuId;
    }

    private function isOnlineStatus(?string $status): bool
    {
        $lower = mb_strtolower(trim((string) $status));

        return in_array($lower, ['up', 'online', 'normal', 'working', 'activated'], true);
    }

    private function isOfflineStatus(?string $status): bool
    {
        $lower = mb_strtolower(trim((string) $status));

        if ($lower === '') {
            return false;
        }

        return in_array($lower, ['down', 'offline', 'los', 'dyinggasp', 'dying_gasp', 'deregistered'], true)
            || str_contains($lower, 'off')
            || str_contains($lower, 'los')
            || str_contains($lower, 'dying');
    }

    /**
     * @return array<int, mixed>
     */
    private function fetchOnuItems(Device $device, ActionService $actionService, ProfileResolver $profileResolver): array
    {
        $resolved = $profileResolver->resolveForDevice($device);
        $onuListAction = $resolved?->action(ActionKey::OnuList);
        $needsPort = false;

        if ($onuListAction !== null) {
            foreach ($onuListAction->commands as $template) {
                if (is_string($template) && str_contains($template, '{port}')) {
                    $needsPort = true;

                    break;
                }
            }
        }

        if (! $needsPort) {
            $result = $actionService->run($device, ActionKey::OnuList, [], null, true);

            return ($result->success && is_array($result->data)) ? $result->data : [];
        }

        $ports = $this->resolvePorts($device, $actionService, $resolved?->login ?? []);

        if ($ports === []) {
            return [];
        }

        $aggregated = [];

        foreach ($ports as $port) {
            $result = $actionService->run($device, ActionKey::OnuList, ['port' => $port], null, true);

            if ($result->success && is_array($result->data)) {
                array_push($aggregated, ...$result->data);
            }
        }

        return $aggregated;
    }

    /**
     * @param  array<string, mixed>  $loginConfig
     * @return array<int, string>
     */
    private function resolvePorts(Device $device, ActionService $actionService, array $loginConfig): array
    {
        try {
            $ponResult = $actionService->run($device, ActionKey::PonList, [], null, false);

            if ($ponResult->success && is_array($ponResult->data)) {
                $ports = [];

                foreach ($ponResult->data as $entry) {
                    $pon = $entry instanceof PonPort ? $entry : (is_array($entry) ? PonPort::fromArray($entry) : null);

                    if ($pon !== null && $pon->port !== '') {
                        $ports[] = $pon->port;
                    }
                }

                if ($ports !== []) {
                    return array_values(array_unique($ports));
                }
            }
        } catch (Throwable) {
            // Fall back to profile pon_ports list
        }

        $configured = $loginConfig['pon_ports'] ?? [];

        if (! is_array($configured)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $port): string => is_string($port) ? trim($port) : '', $configured),
            static fn (string $port): bool => $port !== '',
        ));
    }
}

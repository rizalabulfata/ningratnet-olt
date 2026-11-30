<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\DTO\Onu;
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
        $this->onQueue('telnet');
    }

    public function handle(ActionService $actionService): void
    {
        $devices = Device::query()
            ->where('is_active', true)
            ->where('type', DeviceType::Olt->value)
            ->when($this->deviceId !== null, fn ($q) => $q->where('id', $this->deviceId))
            ->get();

        foreach ($devices as $device) {
            try {
                $this->syncDevice($device, $actionService);
            } catch (Throwable $e) {
                Log::warning('ONU inventory sync failed for device', [
                    'device_id' => $device->id,
                    'device_name' => $device->name,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function syncDevice(Device $device, ActionService $actionService): int
    {
        $result = $actionService->run($device, ActionKey::OnuList, [], null, true);

        if (! $result->success || ! is_array($result->data)) {
            return 0;
        }

        $now = Date::now();
        $count = 0;

        foreach ($result->data as $item) {
            $onu = $item instanceof Onu ? $item : (is_array($item) ? Onu::fromArray($item) : null);

            if ($onu === null || $onu->id === '') {
                continue;
            }

            OnuInventory::query()->updateOrCreate(
                [
                    'device_id' => $device->id,
                    'onu_id' => $onu->id,
                ],
                [
                    'pon_port' => $onu->ponPort,
                    'sn' => $onu->sn,
                    'mac' => $onu->mac,
                    'name' => $onu->name,
                    'name_normalized' => OnuInventory::normalizeName($onu->name),
                    'status' => $onu->status,
                    'rx_power' => $onu->rxPower,
                    'tx_power' => $onu->txPower,
                    'distance' => $onu->distance,
                    'reason' => $onu->reason,
                    'synced_at' => $now,
                ],
            );

            $count++;
        }

        $device->forceFill(['last_synced_at' => $now])->save();

        return $count;
    }
}

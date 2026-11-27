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
                $result = $actionService->run($device, ActionKey::OnuList, [], null, true);

                if (! $result->success || ! is_array($result->data)) {
                    continue;
                }

                $now = Date::now();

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
                }

                $device->forceFill(['last_synced_at' => $now])->save();
            } catch (Throwable $e) {
                Log::warning('ONU inventory sync failed for device', [
                    'device_id' => $device->id,
                    'device_name' => $device->name,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}

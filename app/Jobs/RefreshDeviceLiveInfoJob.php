<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Models\Device;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class RefreshDeviceLiveInfoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        public readonly int $deviceId,
    ) {
        $this->onQueue('telnet-interactive');
    }

    public function handle(ActionService $actionService): void
    {
        $device = Device::query()->find($this->deviceId);

        if ($device === null) {
            return;
        }

        try {
            $actionService->run($device, ActionKey::DeviceInfo, [], null, true);
        } catch (Throwable $e) {
            Log::warning('Background device live info refresh failed', [
                'device_id' => $device->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Models\Device;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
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

    public static function snapshotKey(int $deviceId): string
    {
        return "olt:live_info:snapshot:{$deviceId}";
    }

    public static function pendingKey(int $deviceId): string
    {
        return "olt:live_info:pending:{$deviceId}";
    }

    public function handle(ActionService $actionService): void
    {
        $device = Device::query()->find($this->deviceId);

        if ($device === null) {
            Cache::forget(self::pendingKey($this->deviceId));

            return;
        }

        try {
            $result = $actionService->run($device, ActionKey::DeviceInfo, [], null, true);
            $serialized = $result->toArray();

            Cache::put(self::snapshotKey($device->id), [
                'success' => $result->success,
                'data' => is_array($serialized['data']) ? $serialized['data'] : [],
                'partial' => $result->partial,
                'error' => $result->error,
                'stored_at' => Date::now()->getTimestamp(),
            ], 300);
        } catch (Throwable $e) {
            Log::warning('Background device live info refresh failed', [
                'device_id' => $device->id,
                'error' => $e->getMessage(),
            ]);

            Cache::put(self::snapshotKey($device->id), [
                'success' => false,
                'data' => [],
                'partial' => false,
                'error' => $e->getMessage(),
                'stored_at' => Date::now()->getTimestamp(),
            ], 60);
        } finally {
            Cache::forget(self::pendingKey($device->id));
        }
    }

    public function failed(?Throwable $exception): void
    {
        Cache::put(self::snapshotKey($this->deviceId), [
            'success' => false,
            'data' => [],
            'partial' => false,
            'error' => $exception?->getMessage() ?? 'Background refresh timed out.',
            'stored_at' => Date::now()->getTimestamp(),
        ], 60);

        Cache::forget(self::pendingKey($this->deviceId));
    }
}

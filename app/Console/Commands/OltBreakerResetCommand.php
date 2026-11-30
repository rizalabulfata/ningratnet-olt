<?php

namespace App\Console\Commands;

use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Enums\DeviceStatus;
use App\Models\CommandLog;
use App\Models\Device;
use Illuminate\Console\Command;

class OltBreakerResetCommand extends Command
{
    protected $signature = 'olt:breaker:reset {device : Device ID or name}';

    protected $description = 'Manually reset the Telnet circuit breaker for a device';

    public function handle(CircuitBreaker $circuitBreaker): int
    {
        $identifier = (string) $this->argument('device');

        $device = ctype_digit($identifier)
            ? Device::query()->find((int) $identifier)
            : Device::query()->where('name', $identifier)->first();

        if ($device === null) {
            $this->error("Device '{$identifier}' not found.");

            return self::FAILURE;
        }

        $circuitBreaker->reset($device);

        $device->forceFill([
            'status' => $device->last_seen_at !== null ? DeviceStatus::Online : DeviceStatus::Unknown,
            'last_error' => null,
        ])->save();

        CommandLog::query()->create([
            'device_id' => $device->id,
            'action_key' => 'breaker.reset',
            'command' => 'olt:breaker:reset',
            'status' => 'success',
            'duration_ms' => 0,
        ]);

        $this->info("Circuit breaker reset for device '{$device->name}'.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Device;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class OltSessionsCommand extends Command
{
    protected $signature = 'olt:sessions';

    protected $description = 'Display configured Telnet session slots and active lock usage per device';

    public function handle(): int
    {
        $transport = (string) config('olt.transport', 'direct');
        $devices = Device::query()->orderBy('name')->get();

        $rows = [];

        foreach ($devices as $device) {
            $maxSessions = max(1, $device->max_sessions);
            $activeSlots = 0;

            for ($slot = 0; $slot < $maxSessions; $slot++) {
                if (Cache::has("olt:device:{$device->id}:slot:{$slot}")) {
                    $activeSlots++;
                }
            }

            $rows[] = [
                $device->id,
                $device->name,
                "{$device->host}:{$device->port}",
                "{$activeSlots}/{$maxSessions}",
                $device->status->value,
                $transport,
            ];
        }

        $this->table(
            ['ID', 'Device', 'Endpoint', 'Slots Active', 'Status', 'Transport'],
            $rows,
        );

        return self::SUCCESS;
    }
}

<?php

namespace App\Http\Controllers;

use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Enums\DeviceStatus;
use App\Models\CommandLog;
use App\Models\Device;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

class DeviceHealthController extends Controller
{
    public function index(CircuitBreaker $circuitBreaker): Response
    {
        $devices = Device::query()
            ->with(['group:id,name', 'commandProfile:id,name'])
            ->orderBy('name')
            ->get();

        $since = Date::now()->subDay();
        $staleThreshold = Date::now()->subMinutes(15);

        $logsByDevice = CommandLog::query()
            ->whereNotNull('device_id')
            ->where('created_at', '>=', $since)
            ->get(['device_id', 'status', 'duration_ms'])
            ->groupBy('device_id');

        $rows = [];
        $summary = [
            'total' => $devices->count(),
            'online' => 0,
            'offline' => 0,
            'breaker_open' => 0,
            'stale_inventory' => 0,
        ];

        foreach ($devices as $device) {
            if ($device->status === DeviceStatus::Online) {
                $summary['online']++;
            } elseif ($device->status === DeviceStatus::Offline) {
                $summary['offline']++;
            }

            $cbState = $circuitBreaker->state($device);
            $breakerOpen = ! $circuitBreaker->canAttempt($device);

            if ($breakerOpen) {
                $summary['breaker_open']++;
            }

            $isStale = $device->last_synced_at === null || $device->last_synced_at->lt($staleThreshold);

            if ($isStale) {
                $summary['stale_inventory']++;
            }

            $deviceLogs = $logsByDevice->get($device->id, collect());
            $total24h = $deviceLogs->count();
            $successCount = $deviceLogs->whereIn('status', ['success', 'cached'])->count();
            $successRate24h = $total24h > 0 ? round(($successCount / $total24h) * 100, 1) : null;

            $durations = $deviceLogs
                ->pluck('duration_ms')
                ->filter(static fn (mixed $v): bool => is_numeric($v) && (int) $v > 0)
                ->map(static fn (mixed $v): int => (int) $v)
                ->sort()
                ->values()
                ->all();

            $rows[] = [
                'id' => $device->id,
                'name' => $device->name,
                'host' => $device->host,
                'type' => $device->type->value,
                'status' => $device->status->value,
                'is_active' => $device->is_active,
                'group' => $device->group?->name,
                'profile' => $device->commandProfile?->name,
                'breaker_open' => $breakerOpen,
                'breaker_failures' => $cbState['failures'],
                'breaker_next_probe_at' => $cbState['next_probe_at'],
                'total_24h' => $total24h,
                'success_rate_24h' => $successRate24h,
                'p50_ms' => $this->percentile($durations, 0.50),
                'p95_ms' => $this->percentile($durations, 0.95),
                'last_synced_at' => $device->last_synced_at?->toIso8601String(),
                'inventory_status' => $device->inventory_status,
                'last_sync_duration_ms' => $device->last_sync_duration_ms,
                'is_stale_inventory' => $isStale,
                'last_error' => $device->last_error,
            ];
        }

        return Inertia::render('device-health/Index', [
            'summary' => $summary,
            'devices' => $rows,
        ]);
    }

    /**
     * @param  array<int, int>  $sorted
     */
    private function percentile(array $sorted, float $ratio): ?int
    {
        $count = count($sorted);

        if ($count === 0) {
            return null;
        }

        $index = (int) ceil($count * $ratio) - 1;
        $index = max(0, min($count - 1, $index));

        return $sorted[$index];
    }
}

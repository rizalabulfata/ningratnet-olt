<?php

namespace App\Http\Controllers\Settings;

use App\Enums\DeviceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\SyncScheduleUpdateRequest;
use App\Models\Device;
use App\Models\Setting;
use App\Services\Ops\OnuSyncSchedule;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SyncScheduleController extends Controller
{
    public function edit(): Response
    {
        $activeOlts = Device::query()
            ->where('is_active', true)
            ->where('type', DeviceType::Olt->value);

        $activeOltCount = (clone $activeOlts)->count();
        $durations = (clone $activeOlts)
            ->whereNotNull('last_sync_duration_ms')
            ->pluck('last_sync_duration_ms');

        $totalEstimatedCycleMs = $durations->isNotEmpty() ? (int) $durations->sum() : null;
        $avgSyncDurationMs = $durations->isNotEmpty() ? (int) round((float) $durations->avg()) : null;
        $maxSyncDurationMs = $durations->isNotEmpty() ? (int) $durations->max() : null;
        $lastSyncedAt = (clone $activeOlts)->max('last_synced_at');

        $interval = OnuSyncSchedule::currentInterval();

        return Inertia::render('settings/SyncSchedule', [
            'interval' => $interval,
            'defaultInterval' => OnuSyncSchedule::DEFAULT_INTERVAL,
            'cronExpression' => OnuSyncSchedule::cronExpression($interval),
            'overlapLockMinutes' => OnuSyncSchedule::OVERLAP_LOCK_MINUTES,
            'jobTimeoutSeconds' => 180,
            'queueName' => 'telnet-bulk',
            'options' => OnuSyncSchedule::options(),
            'metrics' => [
                'activeOltCount' => $activeOltCount,
                'avgSyncDurationMs' => $avgSyncDurationMs,
                'maxSyncDurationMs' => $maxSyncDurationMs,
                'totalEstimatedCycleMs' => $totalEstimatedCycleMs,
                'lastSyncedAt' => $lastSyncedAt,
                'inventoryStaleMinutes' => (int) Setting::get('bot.inventory_stale_minutes', 30),
            ],
        ]);
    }

    public function update(SyncScheduleUpdateRequest $request): RedirectResponse
    {
        Setting::set(OnuSyncSchedule::SETTING_KEY, $request->validated('interval'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ONU inventory sync schedule updated.'),
        ]);

        return to_route('sync-schedule.edit');
    }
}

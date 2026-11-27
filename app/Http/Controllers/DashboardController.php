<?php

namespace App\Http\Controllers;

use App\Enums\TelegramUserStatus;
use App\Models\CommandLog;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\TelegramUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Dashboard', [
            'stats' => Inertia::defer(static function (): array {
                $onlineDevices = Device::query()
                    ->where('status', 'online')
                    ->where('is_active', true)
                    ->count();

                $totalDevices = Device::query()->where('is_active', true)->count();

                $pendingBotUsers = TelegramUser::query()
                    ->where('status', TelegramUserStatus::Pending->value)
                    ->count();

                $commandsToday = CommandLog::query()
                    ->whereDate('created_at', today())
                    ->count();

                $commandsSuccess = CommandLog::query()
                    ->whereDate('created_at', today())
                    ->where('status', 'success')
                    ->count();

                $offlineOnus = OnuInventory::query()
                    ->whereIn('status', ['offline', 'los', 'dying_gasp', 'down'])
                    ->count();

                return [
                    'online_devices' => $onlineDevices,
                    'total_devices' => $totalDevices,
                    'offline_onus' => $offlineOnus,
                    'pending_bot_users' => $pendingBotUsers,
                    'commands_today' => $commandsToday,
                    'commands_success_today' => $commandsSuccess,
                ];
            }),

            'recentLogs' => Inertia::defer(static function (): array {
                return CommandLog::query()
                    ->with(['device:id,name'])
                    ->orderBy('created_at', 'desc')
                    ->limit(10)
                    ->get()
                    ->map(static fn (CommandLog $log): array => [
                        'id' => $log->id,
                        'device_name' => $log->device !== null ? $log->device->name : '—',
                        'action_key' => $log->action_key,
                        'status' => $log->status,
                        'duration_ms' => $log->duration_ms,
                        'created_at' => $log->created_at?->toIso8601String(),
                    ])
                    ->all();
            }),
        ]);
    }
}

<?php

namespace App\Services\Telegram;

use App\Domain\Olt\ActionKey;
use App\Enums\TelegramUserRole;
use App\Models\Device;
use App\Models\TelegramUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class TelegramAccessGuard
{
    public function canPerformAction(TelegramUser $user, ActionKey $action): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($user->role_id !== null && $user->roleModel !== null) {
            return match ($action) {
                ActionKey::Raw => $user->roleModel->hasPermission('telegram.cmd.raw'),
                ActionKey::OnuReboot => $user->roleModel->hasPermission('telegram.cmd.reboot')
                    || $user->roleModel->hasPermission('telegram.cmd.restart'),
                ActionKey::DeviceInfo => $user->roleModel->hasPermission('telegram.cmd.olt'),
                ActionKey::DeviceAlarms => $user->roleModel->hasPermission('telegram.cmd.alarms'),
                ActionKey::PonList => $user->roleModel->hasPermission('telegram.cmd.olt'),
                ActionKey::PortList => $user->roleModel->hasPermission('telegram.cmd.ports'),
                ActionKey::OnuList => $user->roleModel->hasPermission('telegram.cmd.onustatus')
                    || $user->roleModel->hasPermission('telegram.cmd.list'),
                ActionKey::OnuOffline => $user->roleModel->hasPermission('telegram.cmd.offline'),
                ActionKey::OnuOptical => $user->roleModel->hasPermission('telegram.cmd.optic')
                    || $user->roleModel->hasPermission('telegram.cmd.cek'),
                ActionKey::OnuFind => $user->roleModel->hasPermission('telegram.cmd.onu')
                    || $user->roleModel->hasPermission('telegram.cmd.cek'),
            };
        }

        if ($action === ActionKey::Raw) {
            return $user->role === TelegramUserRole::Admin;
        }

        if ($action->isWrite()) {
            return in_array($user->role, [TelegramUserRole::Admin, TelegramUserRole::Technician], true);
        }

        return in_array($user->role, [
            TelegramUserRole::Admin,
            TelegramUserRole::Technician,
            TelegramUserRole::Viewer,
        ], true);
    }

    public function canRunCommand(TelegramUser $user, string $command): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        $cmd = strtolower(ltrim($command, '/'));

        if ($user->role_id !== null && $user->roleModel !== null) {
            return $user->roleModel->hasPermission("telegram.cmd.{$cmd}");
        }

        if ($cmd === 'raw') {
            return $user->role === TelegramUserRole::Admin;
        }

        if (in_array($cmd, ['reboot', 'restart'], true)) {
            return in_array($user->role, [TelegramUserRole::Admin, TelegramUserRole::Technician], true);
        }

        return in_array($user->role, [
            TelegramUserRole::Admin,
            TelegramUserRole::Technician,
            TelegramUserRole::Viewer,
        ], true);
    }

    public function canAccessDevice(TelegramUser $user, Device $device): bool
    {
        if (! $user->isActive() || ! $device->is_active) {
            return false;
        }

        return in_array($device->id, $this->accessibleDeviceIds($user), true);
    }

    public function authorize(TelegramUser $user, Device $device, ActionKey $action): void
    {
        if (! $this->canPerformAction($user, $action)) {
            throw new TelegramAccessDeniedException(
                "Your role ({$user->role->label()}) is not permitted to perform '{$action->value}'.",
            );
        }

        if (! $this->canAccessDevice($user, $device)) {
            throw new TelegramAccessDeniedException(
                "You do not have access to device '{$device->name}'.",
            );
        }
    }

    /**
     * @return Builder<Device>
     */
    public function accessibleDevices(TelegramUser $user): Builder
    {
        if (! $user->isActive()) {
            return Device::query()->whereRaw('1 = 0');
        }

        $ids = $this->accessibleDeviceIds($user);

        if ($ids === []) {
            return Device::query()->whereRaw('1 = 0');
        }

        return Device::query()
            ->where('is_active', true)
            ->whereIn('id', $ids);
    }

    public function invalidateCache(TelegramUser $user): void
    {
        Cache::forget($this->cacheKey($user));
    }

    /**
     * @return array<int, int>
     */
    private function accessibleDeviceIds(TelegramUser $user): array
    {
        /** @var array<int, int> $ids */
        $ids = Cache::remember($this->cacheKey($user), 300, static function () use ($user): array {
            $directIds = $user->devices()->pluck('devices.id')->all();
            $groupIds = $user->deviceGroups()->pluck('device_groups.id')->all();

            $groupDeviceIds = $groupIds === []
                ? []
                : Device::query()->whereIn('group_id', $groupIds)->pluck('id')->all();

            return array_values(array_unique(array_map('intval', [...$directIds, ...$groupDeviceIds])));
        });

        return $ids;
    }

    private function cacheKey(TelegramUser $user): string
    {
        return "telegram:user:{$user->id}:accessible_devices";
    }
}

<?php

namespace App\Telegram\Handlers;

use App\Models\Device;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;

class DeviceTargetResolver
{
    public function __construct(
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
    ) {}

    public function findByName(TelegramUser $user, string $name): ?Device
    {
        $trimmed = trim($name);

        if ($trimmed === '') {
            return null;
        }

        $exact = $this->guard->accessibleDevices($user)
            ->whereRaw('LOWER(name) = ?', [strtolower($trimmed)])
            ->first();

        if ($exact !== null) {
            return $exact;
        }

        return $this->guard->accessibleDevices($user)
            ->whereRaw('LOWER(name) LIKE ?', ['%'.strtolower($trimmed).'%'])
            ->orderBy('name')
            ->first();
    }

    public function findById(TelegramUser $user, int $id): ?Device
    {
        return $this->guard->accessibleDevices($user)
            ->where('id', $id)
            ->first();
    }
}

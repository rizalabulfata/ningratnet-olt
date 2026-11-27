<?php

namespace App\Services\Telegram;

use App\Models\Device;
use App\Models\Setting;
use Illuminate\Support\Facades\RateLimiter;

class DeviceRateLimiter
{
    public function ensureWithinLimit(Device $device): void
    {
        $limit = max(1, (int) Setting::get('bot.rate_limit_per_device', 30));
        $key = "tg:device:{$device->id}";

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $seconds = RateLimiter::availableIn($key);

            throw new TelegramRateLimitException(
                "Device '{$device->name}' is receiving too many requests. Try again in {$seconds}s.",
                $seconds,
            );
        }

        RateLimiter::hit($key, 60);
    }
}

<?php

namespace App\Services\Telegram;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BotTokenResolver
{
    public function resolveToken(): ?string
    {
        try {
            if (Schema::hasTable('settings')) {
                $settingToken = Setting::get('bot.token');

                if (is_string($settingToken) && $settingToken !== '') {
                    return $settingToken;
                }
            }
        } catch (Throwable) {
            // Fall back to config when DB is unavailable
        }

        $configToken = config('olt.telegram.token') ?? config('nutgram.token');

        return is_string($configToken) && $configToken !== '' ? $configToken : null;
    }

    public function resolveWebhookSecret(): ?string
    {
        try {
            if (Schema::hasTable('settings')) {
                $settingSecret = Setting::get('bot.webhook_secret');

                if (is_string($settingSecret) && $settingSecret !== '') {
                    return $settingSecret;
                }
            }
        } catch (Throwable) {
            // Fall back to config when DB is unavailable
        }

        $configSecret = config('olt.telegram.webhook_secret');

        return is_string($configSecret) && $configSecret !== '' ? $configSecret : null;
    }
}

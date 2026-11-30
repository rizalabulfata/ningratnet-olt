<?php

namespace App\Services\Telegram;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Throwable;

class BotTokenResolver
{
    public const string TOKEN_CACHE_KEY = 'telegram:bot_token';

    public const string WEBHOOK_SECRET_CACHE_KEY = 'telegram:webhook_secret';

    public function resolveToken(): ?string
    {
        $settingToken = $this->resolveCachedSetting(self::TOKEN_CACHE_KEY, 'bot.token');

        if ($settingToken !== null) {
            return $settingToken;
        }

        $configToken = config('olt.telegram.token') ?? config('nutgram.token');

        return is_string($configToken) && $configToken !== '' ? $configToken : null;
    }

    public function resolveWebhookSecret(): ?string
    {
        $settingSecret = $this->resolveCachedSetting(self::WEBHOOK_SECRET_CACHE_KEY, 'bot.webhook_secret');

        if ($settingSecret !== null) {
            return $settingSecret;
        }

        $configSecret = config('olt.telegram.webhook_secret');

        return is_string($configSecret) && $configSecret !== '' ? $configSecret : null;
    }

    private function resolveCachedSetting(string $cacheKey, string $settingKey): ?string
    {
        try {
            /** @var array{value: string|null} $cached */
            $cached = Cache::remember($cacheKey, 60, static function () use ($settingKey): array {
                $value = Setting::get($settingKey);

                return [
                    'value' => is_string($value) && $value !== '' ? $value : null,
                ];
            });

            return $cached['value'] ?? null;
        } catch (Throwable) {
            return null;
        }
    }
}

<?php

namespace App\Models;

use App\Services\Telegram\BotTokenResolver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * @property int $id
 * @property string $key
 * @property string|null $value
 * @property bool $is_encrypted
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'value', 'is_encrypted'])]
class Setting extends Model
{
    private const string CACHE_PREFIX = 'settings.';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $cached = Cache::rememberForever(self::cacheKey($key), function () use ($key): array {
            $record = self::query()->where('key', $key)->first();

            if ($record === null) {
                return ['found' => false, 'value' => null];
            }

            $raw = $record->value;

            if ($raw === null) {
                return ['found' => true, 'value' => null];
            }

            if ($record->is_encrypted) {
                $raw = Crypt::decryptString($raw);
            }

            $decoded = json_decode($raw, true);

            return [
                'found' => true,
                'value' => json_last_error() === JSON_ERROR_NONE ? $decoded : $raw,
            ];
        });

        if (! $cached['found']) {
            return $default;
        }

        return $cached['value'] ?? $default;
    }

    public static function set(string $key, mixed $value, bool $encrypted = false): void
    {
        $encoded = $value === null
            ? null
            : (is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR));

        if ($encoded !== null && $encrypted) {
            $encoded = Crypt::encryptString($encoded);
        }

        self::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $encoded,
                'is_encrypted' => $encrypted,
            ],
        );

        Cache::forget(self::cacheKey($key));
        self::forgetDerivedCaches($key);
    }

    public static function forget(string $key): void
    {
        self::query()->where('key', $key)->delete();
        Cache::forget(self::cacheKey($key));
        self::forgetDerivedCaches($key);
    }

    private static function forgetDerivedCaches(string $key): void
    {
        if ($key === 'bot.token') {
            Cache::forget(BotTokenResolver::TOKEN_CACHE_KEY);
        } elseif ($key === 'bot.webhook_secret') {
            Cache::forget(BotTokenResolver::WEBHOOK_SECRET_CACHE_KEY);
        }
    }

    private static function cacheKey(string $key): string
    {
        return self::CACHE_PREFIX.$key;
    }
}

<?php

namespace App\Telegram\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use SergiX44\Nutgram\Nutgram;

class PendingMessageWatchdog
{
    public const string CACHE_KEY = 'tg:watchdog:pending';

    public static function register(int $chatId, int $messageId, int $timeoutSeconds = 120): void
    {
        /** @var array<string, array{chat_id: int, message_id: int, expires_at: int}> $pending */
        $pending = Cache::get(self::CACHE_KEY, []);

        if (! is_array($pending)) {
            $pending = [];
        }

        $key = self::entryKey($chatId, $messageId);
        $pending[$key] = [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'expires_at' => Date::now()->getTimestamp() + max(10, $timeoutSeconds),
        ];

        Cache::put(self::CACHE_KEY, $pending, 3600);
    }

    public static function resolve(int $chatId, int $messageId): void
    {
        /** @var array<string, array{chat_id: int, message_id: int, expires_at: int}> $pending */
        $pending = Cache::get(self::CACHE_KEY, []);

        if (! is_array($pending) || $pending === []) {
            return;
        }

        $key = self::entryKey($chatId, $messageId);

        if (! array_key_exists($key, $pending)) {
            return;
        }

        unset($pending[$key]);
        Cache::put(self::CACHE_KEY, $pending, 3600);
    }

    public static function sweep(Nutgram $bot): int
    {
        /** @var array<string, array{chat_id: int, message_id: int, expires_at: int}> $pending */
        $pending = Cache::get(self::CACHE_KEY, []);

        if (! is_array($pending) || $pending === []) {
            return 0;
        }

        $now = Date::now()->getTimestamp();
        $expired = [];
        $remaining = [];

        foreach ($pending as $key => $entry) {
            if (! is_array($entry) || ! isset($entry['chat_id'], $entry['message_id'], $entry['expires_at'])) {
                continue;
            }

            if ((int) $entry['expires_at'] <= $now) {
                $expired[] = $entry;
            } else {
                $remaining[$key] = $entry;
            }
        }

        if ($expired === []) {
            return 0;
        }

        Cache::put(self::CACHE_KEY, $remaining, 3600);

        foreach ($expired as $entry) {
            SafeTelegramEditor::editMessageText(
                bot: $bot,
                chatId: (int) $entry['chat_id'],
                messageId: (int) $entry['message_id'],
                text: '⏱️ Permintaan melebihi batas waktu. Silakan coba lagi.',
            );
        }

        return count($expired);
    }

    private static function entryKey(int $chatId, int $messageId): string
    {
        return "{$chatId}:{$messageId}";
    }
}

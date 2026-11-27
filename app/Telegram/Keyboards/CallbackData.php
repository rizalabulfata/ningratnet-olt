<?php

namespace App\Telegram\Keyboards;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CallbackData
{
    public const int MAX_BYTES = 64;

    public static function encode(string $prefix, string ...$parts): string
    {
        $raw = $prefix.($parts === [] ? '' : ':'.implode(':', $parts));

        if (strlen($raw) <= self::MAX_BYTES) {
            return $raw;
        }

        $token = Str::random(12);
        $sig = substr(hash_hmac('sha256', $token, (string) config('app.key')), 0, 8);
        $shortKey = "t:{$token}:{$sig}";

        Cache::put("tg:cb:{$token}", [
            'prefix' => $prefix,
            'parts' => $parts,
        ], 3600);

        return $shortKey;
    }

    /**
     * @return array{prefix: string, parts: array<int, string>}|null
     */
    public static function decode(string $data): ?array
    {
        if (str_starts_with($data, 't:')) {
            $segments = explode(':', $data, 3);

            if (count($segments) !== 3) {
                return null;
            }

            [, $token, $sig] = $segments;
            $expected = substr(hash_hmac('sha256', $token, (string) config('app.key')), 0, 8);

            if (! hash_equals($expected, $sig)) {
                return null;
            }

            $cached = Cache::get("tg:cb:{$token}");

            if (! is_array($cached) || ! isset($cached['prefix'], $cached['parts'])) {
                return null;
            }

            return [
                'prefix' => (string) $cached['prefix'],
                'parts' => array_map('strval', (array) $cached['parts']),
            ];
        }

        $segments = explode(':', $data);
        $prefix = array_shift($segments);

        if ($prefix === '') {
            return null;
        }

        return [
            'prefix' => $prefix,
            'parts' => $segments,
        ];
    }
}

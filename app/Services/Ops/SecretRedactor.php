<?php

namespace App\Services\Ops;

use App\Models\Device;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SecretRedactor
{
    /** @var array<int, string>|null */
    private ?array $cachedSecrets = null;

    public function redact(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $secrets = $this->collectSecrets();

        if ($secrets !== []) {
            $text = str_replace($secrets, '[REDACTED]', $text);
        }

        $text = preg_replace('/(Bearer\s+)[A-Za-z0-9._~+\/-]+=*/i', '$1[REDACTED]', $text) ?? $text;
        $text = preg_replace('/\bbot\d{6,}:[A-Za-z0-9_-]{20,}/', 'bot[REDACTED]', $text) ?? $text;
        $text = preg_replace('/(Password\s*[=:]\s*)\S+/i', '$1[REDACTED]', $text) ?? $text;

        return $text;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function redactArray(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/(password|secret|token|api_key)/i', $key) === 1) {
                $result[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $result[$key] = $this->redactArray($value);
            } elseif (is_string($value)) {
                $result[$key] = $this->redact($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    private function collectSecrets(): array
    {
        if ($this->cachedSecrets !== null) {
            return $this->cachedSecrets;
        }

        $secrets = [
            config('app.key'),
            config('nutgram.token'),
            config('olt.telegram.token'),
            config('olt.telegram.webhook_secret'),
            config('ops.token'),
            config('database.connections.pgsql.password'),
            config('database.connections.mysql.password'),
            config('database.redis.default.password'),
        ];

        try {
            if (Schema::hasTable('devices')) {
                foreach (Device::query()->get(['password', 'enable_password']) as $device) {
                    $secrets[] = $device->password;
                    $secrets[] = $device->enable_password;
                }
            }
        } catch (Throwable) {
            // DB may be unavailable during early failures
        }

        $filtered = [];

        foreach ($secrets as $secret) {
            if (is_string($secret) && strlen($secret) >= 4) {
                $filtered[] = $secret;
            }
        }

        usort($filtered, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $this->cachedSecrets = array_values(array_unique($filtered));
    }
}

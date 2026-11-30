<?php

namespace App\Domain\Olt\Telnet;

use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Domain\Olt\Telnet\Exceptions\TelnetAuthenticationException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetSlotTimeoutException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Enums\DeviceStatus;
use App\Models\Device;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Throwable;

class CircuitBreaker
{
    public function __construct(
        private readonly ?int $failureThreshold = null,
        private readonly ?int $baseCooldownSeconds = null,
        private readonly ?int $maxCooldownSeconds = null,
    ) {}

    public function canAttempt(Device $device): bool
    {
        $state = $this->state($device);

        if ($state['next_probe_at'] === null) {
            return true;
        }

        return Date::now()->getTimestamp() >= $state['next_probe_at'];
    }

    public function ensureCanAttempt(Device $device): void
    {
        $state = $this->state($device);

        if ($state['next_probe_at'] === null) {
            return;
        }

        if (Date::now()->getTimestamp() < $state['next_probe_at']) {
            throw new CircuitBreakerOpenException(
                "Circuit breaker is open for device {$device->name}; skipping connection attempt.",
            );
        }

        // Half-open: allow only a single probe concurrently
        if (! Cache::lock($this->probeLockKey($device), 30)->get()) {
            throw new CircuitBreakerOpenException(
                "Circuit breaker is half-open for device {$device->name}; another probe is in progress.",
            );
        }
    }

    public function shouldTrip(Throwable $exception): bool
    {
        if ($exception instanceof TelnetConnectionException || $exception instanceof TelnetAuthenticationException) {
            return true;
        }

        if ($exception instanceof TelnetTimeoutException && ! ($exception instanceof TelnetSlotTimeoutException)) {
            return in_array($exception->phase, ['connect', 'login'], true);
        }

        return false;
    }

    public function recordSuccess(Device $device): void
    {
        Cache::forget($this->cacheKey($device));
        Cache::lock($this->probeLockKey($device))->forceRelease();

        $needsUpdate = $device->status !== DeviceStatus::Online
            || $device->last_error !== null
            || $device->last_seen_at === null
            || $device->last_seen_at->lt(Date::now()->subSeconds(60));

        if ($needsUpdate) {
            $device->forceFill([
                'status' => DeviceStatus::Online,
                'last_seen_at' => Date::now(),
                'last_error' => null,
            ])->save();
        }
    }

    public function recordFailure(Device $device, string $error): void
    {
        Cache::lock($this->probeLockKey($device))->forceRelease();
        $state = $this->state($device);
        $failures = $state['failures'] + 1;
        $threshold = $this->threshold();
        $now = Date::now()->getTimestamp();

        $nextProbeAt = null;
        $openedAt = $state['opened_at'];

        if ($failures >= $threshold) {
            $openedAt ??= $now;
            $exponent = max(0, $failures - $threshold);
            $cooldown = min($this->maxCooldown(), $this->baseCooldown() * (2 ** $exponent));
            $nextProbeAt = $now + $cooldown;

            $device->forceFill([
                'status' => DeviceStatus::Offline,
                'last_error' => $error,
            ])->save();
        } else {
            $device->forceFill([
                'last_error' => $error,
            ])->save();
        }

        Cache::put($this->cacheKey($device), [
            'failures' => $failures,
            'opened_at' => $openedAt,
            'next_probe_at' => $nextProbeAt,
        ], $this->maxCooldown() * 2);
    }

    /**
     * @return array{failures: int, opened_at: int|null, next_probe_at: int|null}
     */
    public function state(Device $device): array
    {
        $cached = Cache::get($this->cacheKey($device));

        if (! is_array($cached)) {
            return [
                'failures' => 0,
                'opened_at' => null,
                'next_probe_at' => null,
            ];
        }

        return [
            'failures' => (int) ($cached['failures'] ?? 0),
            'opened_at' => isset($cached['opened_at']) ? (int) $cached['opened_at'] : null,
            'next_probe_at' => isset($cached['next_probe_at']) ? (int) $cached['next_probe_at'] : null,
        ];
    }

    public function reset(Device $device): void
    {
        Cache::forget($this->cacheKey($device));
        Cache::lock($this->probeLockKey($device))->forceRelease();
    }

    private function threshold(): int
    {
        return $this->failureThreshold ?? (int) config('olt.circuit_breaker.failure_threshold', 3);
    }

    private function baseCooldown(): int
    {
        return $this->baseCooldownSeconds ?? (int) config('olt.circuit_breaker.base_cooldown_seconds', 30);
    }

    private function maxCooldown(): int
    {
        return $this->maxCooldownSeconds ?? (int) config('olt.circuit_breaker.max_cooldown_seconds', 600);
    }

    private function cacheKey(Device $device): string
    {
        return "olt:cb:device:{$device->id}";
    }

    private function probeLockKey(Device $device): string
    {
        return "olt:cb:probe:{$device->id}";
    }
}

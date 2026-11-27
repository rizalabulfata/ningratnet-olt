<?php

use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Enums\DeviceStatus;
use App\Models\Device;
use Illuminate\Support\Facades\Date;

test('CircuitBreaker opens after N failures, fails fast, and closes on half-open probe success', function () {
    Date::setTestNow('2026-11-27 09:00:00');

    $device = Device::factory()->create(['status' => DeviceStatus::Online]);
    $breaker = new CircuitBreaker(failureThreshold: 3, baseCooldownSeconds: 30, maxCooldownSeconds: 300);

    // Failures 1 & 2 keep breaker closed
    $breaker->recordFailure($device, 'Timeout 1');
    expect($breaker->canAttempt($device))->toBeTrue()
        ->and($device->fresh()->status)->toBe(DeviceStatus::Online);

    $breaker->recordFailure($device, 'Timeout 2');
    expect($breaker->canAttempt($device))->toBeTrue();

    // Failure 3 opens the breaker and marks device offline
    $breaker->recordFailure($device, 'Connection refused');
    expect($breaker->canAttempt($device))->toBeFalse()
        ->and($device->fresh()->status)->toBe(DeviceStatus::Offline)
        ->and($device->fresh()->last_error)->toBe('Connection refused');

    // Fails fast while open
    expect(fn () => $breaker->ensureCanAttempt($device))
        ->toThrow(CircuitBreakerOpenException::class);

    // Advance past 30s cooldown -> half-open probe allowed
    Date::setTestNow('2026-11-27 09:00:31');
    expect($breaker->canAttempt($device))->toBeTrue();

    // Probe failure doubles cooldown (60s)
    $breaker->recordFailure($device, 'Still down');
    expect($breaker->canAttempt($device))->toBeFalse();

    Date::setTestNow('2026-11-27 09:01:02'); // +31s not enough for 60s backoff
    expect($breaker->canAttempt($device))->toBeFalse();

    Date::setTestNow('2026-11-27 09:01:32'); // +61s -> probe allowed
    expect($breaker->canAttempt($device))->toBeTrue();

    // Probe succeeds -> closes breaker and marks device online
    $breaker->recordSuccess($device);
    $fresh = $device->fresh();

    expect($breaker->canAttempt($device))->toBeTrue()
        ->and($breaker->state($device)['failures'])->toBe(0)
        ->and($fresh->status)->toBe(DeviceStatus::Online)
        ->and($fresh->last_error)->toBeNull()
        ->and($fresh->last_seen_at)->not->toBeNull();
});

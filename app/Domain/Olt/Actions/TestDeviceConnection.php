<?php

namespace App\Domain\Olt\Actions;

use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Domain\Olt\Telnet\SessionPool;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Models\Device;
use Throwable;

class TestDeviceConnection
{
    public function __construct(
        private readonly CircuitBreaker $circuitBreaker = new CircuitBreaker,
        private readonly SessionPool $sessionPool = new SessionPool,
        private readonly ProfileResolver $profileResolver = new ProfileResolver,
    ) {}

    /**
     * @return array{success: bool, message: string, latency_ms: int}
     */
    public function execute(Device $device): array
    {
        $start = hrtime(true);
        $resolved = $this->profileResolver->resolveForDevice($device);

        /** @var array<string, mixed> $loginConfig */
        $loginConfig = $resolved?->login ?? [];

        $timeouts = [
            'connect' => 3.0,
            'login' => 5.0,
            'command' => 5.0,
        ];

        try {
            $this->sessionPool->withSession(
                device: $device,
                loginConfig: $loginConfig,
                timeouts: $timeouts,
                callback: static fn (TelnetSession $session): bool => $session->isAlive(),
                maxWaitSeconds: 5,
            );
            $latencyMs = (int) round((hrtime(true) - $start) / 1_000_000);
            $this->circuitBreaker->recordSuccess($device);

            return [
                'success' => true,
                'message' => 'Connection and authentication succeeded.',
                'latency_ms' => $latencyMs,
            ];
        } catch (Throwable $e) {
            $latencyMs = (int) round((hrtime(true) - $start) / 1_000_000);

            return [
                'success' => false,
                'message' => $this->sanitizeMessage($e->getMessage(), $device),
                'latency_ms' => $latencyMs,
            ];
        } finally {
            $this->sessionPool->closeDevice($device->id);
        }
    }

    private function sanitizeMessage(string $message, Device $device): string
    {
        $secrets = array_filter([
            $device->password,
            $device->enable_password,
        ], static fn (?string $secret): bool => is_string($secret) && $secret !== '');

        if ($secrets === []) {
            return $message;
        }

        return str_replace($secrets, '[REDACTED]', $message);
    }
}

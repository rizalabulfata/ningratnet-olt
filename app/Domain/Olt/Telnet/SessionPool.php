<?php

namespace App\Domain\Olt\Telnet;

use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetSlotTimeoutException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Models\Device;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SessionPool
{
    /** @var array<int, array{session: TelnetSession, last_used_at: float}> */
    private array $sessions = [];

    public function __construct(
        private readonly float $idleTtlSeconds = 60.0,
        private readonly int $lockLeaseSeconds = 30,
    ) {}

    public function __destruct()
    {
        $this->closeAll();
    }

    /**
     * @template T
     *
     * @param  array<string, mixed>  $loginConfig
     * @param  array<string, mixed>  $timeouts
     * @param  callable(TelnetSession): T  $callback
     * @return T
     */
    public function withSession(
        Device $device,
        array $loginConfig,
        array $timeouts,
        callable $callback,
        int $maxWaitSeconds = 10,
    ): mixed {
        $leaseSeconds = max(
            $this->lockLeaseSeconds,
            min(180, (int) ceil((float) ($timeouts['action'] ?? ($timeouts['command'] ?? 30))) + 15),
        );
        $lock = $this->acquireSlotLock($device, $maxWaitSeconds, $leaseSeconds);

        try {
            $session = $this->acquireSession($device, $loginConfig, $timeouts);

            try {
                $result = $callback($session);
                $this->sessions[$device->id] = [
                    'session' => $session,
                    'last_used_at' => microtime(true),
                ];

                return $result;
            } catch (TelnetConnectionException|TelnetTimeoutException $e) {
                $this->closeDevice($device->id);

                throw $e;
            } catch (Throwable $e) {
                if (! $session->isAlive()) {
                    $this->closeDevice($device->id);
                }

                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    public function closeDevice(int $deviceId): void
    {
        if (isset($this->sessions[$deviceId])) {
            $this->sessions[$deviceId]['session']->close();
            unset($this->sessions[$deviceId]);
        }
    }

    public function closeAll(): void
    {
        foreach ($this->sessions as $entry) {
            $entry['session']->close();
        }

        $this->sessions = [];
    }

    public function hasCachedSession(int $deviceId): bool
    {
        return isset($this->sessions[$deviceId]);
    }

    /**
     * @param  array<string, mixed>  $loginConfig
     * @param  array<string, mixed>  $timeouts
     */
    private function acquireSession(Device $device, array $loginConfig, array $timeouts): TelnetSession
    {
        $entry = $this->sessions[$device->id] ?? null;

        if ($entry !== null) {
            $idleAge = microtime(true) - $entry['last_used_at'];

            if ($idleAge < $this->idleTtlSeconds && $entry['session']->isAlive()) {
                return $entry['session'];
            }

            $this->closeDevice($device->id);
        }

        $session = new TelnetSession($device, $loginConfig, $timeouts);
        $session->connect();

        $this->sessions[$device->id] = [
            'session' => $session,
            'last_used_at' => microtime(true),
        ];

        return $session;
    }

    private function acquireSlotLock(Device $device, int $maxWaitSeconds, ?int $leaseSeconds = null): Lock
    {
        $maxSessions = max(1, $device->max_sessions);
        $deadline = microtime(true) + $maxWaitSeconds;
        $lease = $leaseSeconds ?? $this->lockLeaseSeconds;

        while (true) {
            for ($slot = 0; $slot < $maxSessions; $slot++) {
                $lock = Cache::lock("olt:device:{$device->id}:slot:{$slot}", $lease);

                if ($lock->get()) {
                    return $lock;
                }
            }

            if (microtime(true) >= $deadline) {
                throw new TelnetSlotTimeoutException(
                    "Timed out waiting for a Telnet session slot on device {$device->name}.",
                );
            }

            usleep(50_000);
        }
    }
}

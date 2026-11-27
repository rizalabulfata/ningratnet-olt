<?php

namespace App\Domain\Olt;

use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Domain\Olt\Telnet\Exceptions\TelnetException;
use App\Models\CommandLog;
use App\Models\Device;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Throwable;

class ActionService
{
    public function __construct(
        private readonly DriverResolver $driverResolver = new DriverResolver,
        private readonly ProfileResolver $profileResolver = new ProfileResolver,
        private readonly CircuitBreaker $circuitBreaker = new CircuitBreaker,
    ) {}

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function run(
        Device $device,
        ActionKey $action,
        array $params = [],
        ?Model $actor = null,
        bool $forceFresh = false,
    ): ActionResult {
        $cacheTtl = $this->resolveCacheTtl($device, $action);
        $cacheKey = $this->cacheKey($device, $action, $params);
        $commandSummary = $this->commandSummary($action, $params);

        if (! $forceFresh && $cacheTtl > 0) {
            $cachedResult = $this->getCachedResult($cacheKey);

            if ($cachedResult !== null) {
                $this->writeLog($device, $action, $commandSummary, 'cached', 0, null, null, $actor);

                return $cachedResult;
            }
        }

        $lock = Cache::lock("olt:coalesce:{$cacheKey}", 30);

        return $lock->block(15, function () use ($device, $action, $params, $actor, $forceFresh, $cacheTtl, $cacheKey, $commandSummary): ActionResult {
            if (! $forceFresh && $cacheTtl > 0) {
                $cachedResult = $this->getCachedResult($cacheKey);

                if ($cachedResult !== null) {
                    $this->writeLog($device, $action, $commandSummary, 'cached', 0, null, null, $actor);

                    return $cachedResult;
                }
            }

            $start = hrtime(true);

            try {
                $this->circuitBreaker->ensureCanAttempt($device);
                $driver = $this->driverResolver->resolve($device);
                $result = $driver->execute($device, $action, $params);
                $this->circuitBreaker->recordSuccess($device);

                if ($cacheTtl > 0 && $result->success) {
                    Cache::put($cacheKey, [
                        'result' => $result->toArray(),
                        'stored_at' => Date::now()->getTimestamp(),
                    ], $cacheTtl);
                }

                $durationMs = $result->durationMs > 0
                    ? $result->durationMs
                    : (int) round((hrtime(true) - $start) / 1_000_000);

                $this->writeLog(
                    device: $device,
                    action: $action,
                    command: $commandSummary,
                    status: 'success',
                    durationMs: $durationMs,
                    output: $result->rawOutput,
                    error: null,
                    actor: $actor,
                );

                return $result->withCacheMeta(false, 0);
            } catch (Throwable $e) {
                if ($e instanceof TelnetException && ! ($e instanceof CircuitBreakerOpenException)) {
                    $this->circuitBreaker->recordFailure($device, $e->getMessage());
                }

                $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

                $this->writeLog(
                    device: $device,
                    action: $action,
                    command: $commandSummary,
                    status: 'failed',
                    durationMs: $durationMs,
                    output: null,
                    error: $e->getMessage(),
                    actor: $actor,
                );

                throw $e;
            }
        });
    }

    private function resolveCacheTtl(Device $device, ActionKey $action): int
    {
        if ($action->isWrite()) {
            return 0;
        }

        $resolved = $this->profileResolver->resolveForDevice($device);
        $profileAction = $resolved?->action($action);

        return max(0, $profileAction !== null ? $profileAction->cache_ttl : 0);
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    private function cacheKey(Device $device, ActionKey $action, array $params): string
    {
        ksort($params);

        return "olt:action:{$device->id}:{$action->value}:".md5(json_encode($params, JSON_THROW_ON_ERROR));
    }

    private function getCachedResult(string $cacheKey): ?ActionResult
    {
        $cached = Cache::get($cacheKey);

        if (! is_array($cached) || ! isset($cached['result'], $cached['stored_at']) || ! is_array($cached['result'])) {
            return null;
        }

        $ageSeconds = max(0, Date::now()->getTimestamp() - (int) $cached['stored_at']);

        return ActionResult::fromArray($cached['result'])->withCacheMeta(true, $ageSeconds);
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    private function commandSummary(ActionKey $action, array $params): string
    {
        if ($action === ActionKey::Raw && isset($params['command'])) {
            return (string) $params['command'];
        }

        return $params === []
            ? $action->value
            : $action->value.' '.json_encode($params, JSON_THROW_ON_ERROR);
    }

    private function writeLog(
        Device $device,
        ActionKey $action,
        string $command,
        string $status,
        int $durationMs,
        ?string $output,
        ?string $error,
        ?Model $actor,
    ): void {
        CommandLog::query()->create([
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'device_id' => $device->id,
            'action_key' => $action->value,
            'command' => $command,
            'status' => $status,
            'duration_ms' => $durationMs,
            'output' => $output,
            'error' => $error,
        ]);
    }
}

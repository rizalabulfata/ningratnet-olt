<?php

namespace App\Domain\Olt;

use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\Drivers\ProfileDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Domain\Olt\Telnet\Exceptions\TelnetSlotTimeoutException;
use App\Models\CommandLog;
use App\Models\Device;
use App\Services\Telegram\TelegramErrorNotifier;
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
        private readonly ?TelegramErrorNotifier $errorNotifier = null,
    ) {}

    /**
     * Read cached result for an action without acquiring locks or opening a Telnet session.
     *
     * @param  array<string, scalar|null>  $params
     */
    public function peekCached(Device $device, ActionKey $action, array $params = []): ?ActionResult
    {
        $cacheTtl = $this->resolveCacheTtl($device, $action);

        if ($cacheTtl <= 0) {
            return null;
        }

        return $this->getCachedResult($this->cacheKey($device, $action, $params));
    }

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

        $resolved = $this->profileResolver->resolveForDevice($device);
        $actionTimeout = (int) ceil((float) ($resolved?->timeouts['action'] ?? 30));
        $lockLease = max(30, min(120, $actionTimeout + 15));

        $lock = Cache::lock("olt:coalesce:{$cacheKey}", $lockLease);
        $acquired = false;
        $waitDeadline = microtime(true) + 15.0;

        while (true) {
            if ($lock->get()) {
                $acquired = true;

                break;
            }

            if (! $forceFresh && $cacheTtl > 0) {
                $cachedResult = $this->getCachedResult($cacheKey);

                if ($cachedResult !== null) {
                    $this->writeLog($device, $action, $commandSummary, 'cached', 0, null, null, $actor);

                    return $cachedResult;
                }
            }

            if (microtime(true) >= $waitDeadline) {
                throw new TelnetSlotTimeoutException(
                    "Device {$device->name} is busy executing this request; please try again.",
                );
            }

            usleep(100_000);
        }

        try {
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

                $execute = static fn () => $driver instanceof ProfileDriver
                    ? $driver->execute($device, $action, $params, $forceFresh)
                    : $driver->execute($device, $action, $params);

                try {
                    $result = $execute();
                } catch (TelnetSlotTimeoutException) {
                    usleep(250_000);
                    $result = $execute();
                }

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
                if ($this->circuitBreaker->shouldTrip($e)) {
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
                    errorClass: class_basename($e),
                );

                $this->notifier()->notifyFailedAction(
                    device: $device,
                    action: $action,
                    errorClass: class_basename($e),
                    errorMessage: $e->getMessage(),
                    actor: $actor,
                    durationMs: $durationMs,
                    exception: $e,
                );

                throw $e;
            }
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    /**
     * Execute multiple actions on a device, sharing a single Telnet session
     * when supported by the resolved driver.
     *
     * @param  list<array{action: ActionKey, params?: array<string, scalar|null>}>  $requests
     * @return array<string, ActionResult>
     */
    public function runMany(
        Device $device,
        array $requests,
        ?Model $actor = null,
        bool $forceFresh = false,
        bool $skipUnsupported = true,
    ): array {
        if ($requests === []) {
            return [];
        }

        /** @var array<string, ActionResult> $results */
        $results = [];

        /** @var list<array{action: ActionKey, params: array<string, scalar|null>, cacheTtl: int, cacheKey: string, commandSummary: string}> $pending */
        $pending = [];

        foreach ($requests as $request) {
            $action = $request['action'];
            $params = $request['params'] ?? [];
            $cacheTtl = $this->resolveCacheTtl($device, $action);
            $cacheKey = $this->cacheKey($device, $action, $params);
            $commandSummary = $this->commandSummary($action, $params);

            if (! $forceFresh && $cacheTtl > 0) {
                $cachedResult = $this->getCachedResult($cacheKey);

                if ($cachedResult !== null) {
                    $this->writeLog($device, $action, $commandSummary, 'cached', 0, null, null, $actor);
                    $results[$action->value] = $cachedResult;

                    continue;
                }
            }

            $pending[] = [
                'action' => $action,
                'params' => $params,
                'cacheTtl' => $cacheTtl,
                'cacheKey' => $cacheKey,
                'commandSummary' => $commandSummary,
            ];
        }

        if ($pending === []) {
            return $results;
        }

        $driver = $this->driverResolver->resolve($device);

        if (! $driver instanceof ProfileDriver) {
            foreach ($pending as $item) {
                if ($skipUnsupported && ! $driver->supports($device, $item['action'])) {
                    continue;
                }

                $results[$item['action']->value] = $this->run(
                    device: $device,
                    action: $item['action'],
                    params: $item['params'],
                    actor: $actor,
                    forceFresh: $forceFresh,
                );
            }

            return $results;
        }

        $start = hrtime(true);

        try {
            $this->circuitBreaker->ensureCanAttempt($device);

            $driverRequests = array_map(
                static fn (array $item): array => [
                    'action' => $item['action'],
                    'params' => $item['params'],
                ],
                $pending,
            );

            $batchResults = $driver->executeMany($device, $driverRequests, $skipUnsupported);
            $this->circuitBreaker->recordSuccess($device);

            $pendingByAction = [];
            foreach ($pending as $item) {
                $pendingByAction[$item['action']->value] = $item;
            }

            foreach ($batchResults as $actionValue => $result) {
                $item = $pendingByAction[$actionValue] ?? null;

                if ($item === null) {
                    $results[$actionValue] = $result->withCacheMeta(false, 0);

                    continue;
                }

                if ($item['cacheTtl'] > 0 && $result->success) {
                    Cache::put($item['cacheKey'], [
                        'result' => $result->toArray(),
                        'stored_at' => Date::now()->getTimestamp(),
                    ], $item['cacheTtl']);
                }

                $durationMs = $result->durationMs > 0
                    ? $result->durationMs
                    : (int) round((hrtime(true) - $start) / 1_000_000);

                $this->writeLog(
                    device: $device,
                    action: $item['action'],
                    command: $item['commandSummary'],
                    status: 'success',
                    durationMs: $durationMs,
                    output: $result->rawOutput,
                    error: null,
                    actor: $actor,
                );

                $results[$actionValue] = $result->withCacheMeta(false, 0);
            }

            return $results;
        } catch (Throwable $e) {
            if ($this->circuitBreaker->shouldTrip($e)) {
                $this->circuitBreaker->recordFailure($device, $e->getMessage());
            }

            $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

            foreach ($pending as $item) {
                $this->writeLog(
                    device: $device,
                    action: $item['action'],
                    command: $item['commandSummary'],
                    status: 'failed',
                    durationMs: $durationMs,
                    output: null,
                    error: $e->getMessage(),
                    actor: $actor,
                    errorClass: class_basename($e),
                );

                $this->notifier()->notifyFailedAction(
                    device: $device,
                    action: $item['action'],
                    errorClass: class_basename($e),
                    errorMessage: $e->getMessage(),
                    actor: $actor,
                    durationMs: $durationMs,
                    exception: $e,
                );
            }

            throw $e;
        }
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

    private function notifier(): TelegramErrorNotifier
    {
        return $this->errorNotifier ?? app(TelegramErrorNotifier::class);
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
        ?string $errorClass = null,
        ?int $execMs = null,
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
            'error_class' => $errorClass,
            'exec_ms' => $execMs,
        ]);
    }
}

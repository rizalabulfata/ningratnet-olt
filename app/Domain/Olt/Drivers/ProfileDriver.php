<?php

namespace App\Domain\Olt\Drivers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\Parsers\DtoMapper;
use App\Domain\Olt\Parsers\ParserFactory;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\BrokerClient;
use App\Domain\Olt\Telnet\SessionPool;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Domain\Olt\Templates\CommandTemplateRenderer;
use App\Enums\ProfileActionStatus;
use App\Models\Device;
use App\Models\ProfileAction;
use Illuminate\Support\Facades\Cache;

class ProfileDriver implements OltDriver
{
    public function __construct(
        private readonly ProfileResolver $profileResolver = new ProfileResolver,
        private readonly CommandTemplateRenderer $renderer = new CommandTemplateRenderer,
        private readonly SessionPool $sessionPool = new SessionPool,
        private readonly ParserFactory $parserFactory = new ParserFactory,
        private readonly DtoMapper $dtoMapper = new DtoMapper,
        private readonly BrokerClient $brokerClient = new BrokerClient,
    ) {}

    public function supports(Device $device, ActionKey $action): bool
    {
        $resolved = $this->profileResolver->resolveForDevice($device);

        if ($resolved === null) {
            return false;
        }

        return $this->isActionAllowed($device, $resolved->action($action));
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function execute(Device $device, ActionKey $action, array $params = [], bool $forceFresh = false): ActionResult
    {
        $resolved = $this->profileResolver->resolveForDevice($device);
        $profileAction = $resolved?->action($action);

        if ($resolved === null || ! $this->isActionAllowed($device, $profileAction)) {
            throw new ActionNotSupportedException(
                "Action '{$action->value}' is not supported on device '{$device->name}'.",
            );
        }

        $commands = $action === ActionKey::Raw && isset($params['command']) && is_string($params['command'])
            ? [$params['command']]
            : $this->renderer->renderMany($profileAction->commands, $params);

        $start = hrtime(true);
        $rawCacheTtl = ! $action->isWrite() ? max(0, $profileAction->cache_ttl) : 0;
        $rawCacheKey = 'olt:raw:'.$device->id.':'.md5(implode("\n", $commands));
        $cachedRaw = (! $forceFresh && $rawCacheTtl > 0) ? Cache::get($rawCacheKey) : null;

        if (is_string($cachedRaw)) {
            $rawOutput = $cachedRaw;
        } else {
            $actionTimeout = min(
                90.0,
                (float) ($resolved->timeouts['action'] ?? max(30.0, count($commands) * (float) ($resolved->timeouts['command'] ?? 15.0))),
            );

            if (config('olt.transport') === 'broker') {
                $brokerReply = $this->brokerClient->execute(
                    device: $device,
                    commands: $commands,
                    loginConfig: $resolved->login,
                    timeouts: array_merge($resolved->timeouts, ['action' => $actionTimeout]),
                    timeoutSeconds: $actionTimeout + 10.0,
                );
                $rawOutput = implode("\n", array_filter($brokerReply['outputs'], static fn (string $out): bool => $out !== ''));
            } else {
                $actionDeadline = microtime(true) + $actionTimeout;

                $rawOutput = $this->sessionPool->withSession(
                    device: $device,
                    loginConfig: $resolved->login,
                    timeouts: array_merge($resolved->timeouts, ['action' => $actionTimeout]),
                    callback: static function (TelnetSession $session) use ($commands, $actionDeadline): string {
                        $outputs = [];

                        foreach ($commands as $command) {
                            $outputs[] = $session->run($command, $actionDeadline);
                        }

                        return implode("\n", array_filter($outputs, static fn (string $out): bool => $out !== ''));
                    },
                );
            }

            if ($rawCacheTtl > 0) {
                Cache::put($rawCacheKey, $rawOutput, $rawCacheTtl);
            }
        }

        $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

        $parsed = is_array($profileAction->parser) && $profileAction->parser !== []
            ? $this->parserFactory->parse($rawOutput, $profileAction->parser)
            : [];

        $result = $this->dtoMapper->map($action, $parsed, $rawOutput, $durationMs, $params);
        $result = $this->filterByPortIfNeeded($action, $profileAction, $result, $params);

        return $this->validateWriteResult($action, $profileAction, $result, $rawOutput, $durationMs);
    }

    /**
     * Execute multiple actions for the same device within a single Telnet session.
     *
     * @param  array<int, array{action: ActionKey, params?: array<string, scalar|null>}>  $requests
     * @return array<string, ActionResult>
     */
    public function executeMany(Device $device, array $requests, bool $skipUnsupported = true): array
    {
        $resolved = $this->profileResolver->resolveForDevice($device);

        if ($resolved === null) {
            if ($skipUnsupported) {
                return [];
            }

            throw new ActionNotSupportedException("Device '{$device->name}' has no command profile.");
        }

        /** @var array<int, array{action: ActionKey, profileAction: ProfileAction, params: array<string, scalar|null>, commands: array<int, string>}> $prepared */
        $prepared = [];

        foreach ($requests as $request) {
            $action = $request['action'];
            $params = $request['params'] ?? [];
            $profileAction = $resolved->action($action);

            if (! $this->isActionAllowed($device, $profileAction)) {
                if ($skipUnsupported) {
                    continue;
                }

                throw new ActionNotSupportedException(
                    "Action '{$action->value}' is not supported on device '{$device->name}'.",
                );
            }

            /** @var ProfileAction $profileAction */
            $commands = $action === ActionKey::Raw && isset($params['command']) && is_string($params['command'])
                ? [$params['command']]
                : $this->renderer->renderMany($profileAction->commands, $params);

            $prepared[] = [
                'action' => $action,
                'profileAction' => $profileAction,
                'params' => $params,
                'commands' => $commands,
            ];
        }

        if ($prepared === []) {
            return [];
        }

        $totalCommands = array_sum(array_map(static fn (array $item): int => count($item['commands']), $prepared));
        $actionTimeout = min(
            90.0,
            (float) ($resolved->timeouts['action'] ?? max(30.0, $totalCommands * (float) ($resolved->timeouts['command'] ?? 15.0))),
        );
        $actionDeadline = microtime(true) + $actionTimeout;

        $rawOutputs = $this->sessionPool->withSession(
            device: $device,
            loginConfig: $resolved->login,
            timeouts: array_merge($resolved->timeouts, ['action' => $actionTimeout]),
            callback: static function (TelnetSession $session) use ($prepared, $actionDeadline): array {
                $byAction = [];

                foreach ($prepared as $item) {
                    $itemStart = hrtime(true);
                    $outputs = [];

                    foreach ($item['commands'] as $command) {
                        $outputs[] = $session->run($command, $actionDeadline);
                    }

                    $byAction[$item['action']->value] = [
                        'raw' => implode("\n", array_filter($outputs, static fn (string $out): bool => $out !== '')),
                        'durationMs' => (int) round((hrtime(true) - $itemStart) / 1_000_000),
                    ];
                }

                return $byAction;
            },
        );

        $results = [];

        foreach ($prepared as $item) {
            $key = $item['action']->value;
            $rawOutput = $rawOutputs[$key]['raw'];
            $durationMs = $rawOutputs[$key]['durationMs'];
            $parserConfig = $item['profileAction']->parser;

            $parsed = is_array($parserConfig) && $parserConfig !== []
                ? $this->parserFactory->parse($rawOutput, $parserConfig)
                : [];

            $mapped = $this->dtoMapper->map($item['action'], $parsed, $rawOutput, $durationMs, $item['params']);
            $mapped = $this->filterByPortIfNeeded($item['action'], $item['profileAction'], $mapped, $item['params']);

            $results[$key] = $this->validateWriteResult($item['action'], $item['profileAction'], $mapped, $rawOutput, $durationMs);
        }

        return $results;
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    private function filterByPortIfNeeded(
        ActionKey $action,
        ProfileAction $profileAction,
        ActionResult $result,
        array $params,
    ): ActionResult {
        if (! in_array($action, [ActionKey::OnuList, ActionKey::OnuOffline], true)) {
            return $result;
        }

        $requestedPort = isset($params['port']) && is_string($params['port']) ? trim($params['port']) : '';

        if ($requestedPort === '' || ! is_array($result->data)) {
            return $result;
        }

        foreach ($profileAction->commands as $template) {
            if (is_string($template) && str_contains($template, '{port}')) {
                return $result;
            }
        }

        $filtered = array_values(array_filter(
            $result->data,
            static function (mixed $item) use ($requestedPort): bool {
                if (! $item instanceof Onu) {
                    return true;
                }

                if ($item->ponPort !== null && $item->ponPort !== '') {
                    return $item->ponPort === $requestedPort;
                }

                return str_starts_with($item->id, $requestedPort.':');
            },
        ));

        return new ActionResult(
            action: $result->action,
            success: $result->success,
            data: $filtered,
            partial: $result->partial,
            rawOutput: $result->rawOutput,
            error: $result->error,
            cached: $result->cached,
            ageSeconds: $result->ageSeconds,
            durationMs: $result->durationMs,
        );
    }

    private function validateWriteResult(
        ActionKey $action,
        ProfileAction $profileAction,
        ActionResult $result,
        string $rawOutput,
        int $durationMs,
    ): ActionResult {
        if (! $action->isWrite()) {
            return $result;
        }

        $failurePattern = is_string($profileAction->failure_pattern) ? trim($profileAction->failure_pattern) : '';

        if ($failurePattern !== '' && preg_match($failurePattern, $rawOutput) === 1) {
            return new ActionResult(
                action: $action,
                success: false,
                data: $result->data,
                partial: false,
                rawOutput: $rawOutput,
                error: 'Device reported write command failure.',
                durationMs: $durationMs,
            );
        }

        $successPattern = is_string($profileAction->success_pattern) ? trim($profileAction->success_pattern) : '';

        if ($successPattern !== '' && preg_match($successPattern, $rawOutput) !== 1) {
            return new ActionResult(
                action: $action,
                success: false,
                data: $result->data,
                partial: true,
                rawOutput: $rawOutput,
                error: 'Write command outcome could not be verified.',
                durationMs: $durationMs,
            );
        }

        return $result;
    }

    public function isActionAllowed(Device $device, ?ProfileAction $action): bool
    {
        if ($action === null) {
            return false;
        }

        $status = $action->status ?? ProfileActionStatus::Verified;

        if ($status === ProfileActionStatus::Unsupported) {
            return false;
        }

        if ($status === ProfileActionStatus::Verified) {
            return true;
        }

        return (bool) $device->allow_unverified;
    }
}

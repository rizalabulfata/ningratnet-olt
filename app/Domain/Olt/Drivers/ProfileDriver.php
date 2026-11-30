<?php

namespace App\Domain\Olt\Drivers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\Parsers\DtoMapper;
use App\Domain\Olt\Parsers\ParserFactory;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\SessionPool;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Domain\Olt\Templates\CommandTemplateRenderer;
use App\Enums\ProfileActionStatus;
use App\Models\Device;
use App\Models\ProfileAction;

class ProfileDriver implements OltDriver
{
    public function __construct(
        private readonly ProfileResolver $profileResolver = new ProfileResolver,
        private readonly CommandTemplateRenderer $renderer = new CommandTemplateRenderer,
        private readonly SessionPool $sessionPool = new SessionPool,
        private readonly ParserFactory $parserFactory = new ParserFactory,
        private readonly DtoMapper $dtoMapper = new DtoMapper,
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
    public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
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

        $rawOutput = $this->sessionPool->withSession(
            device: $device,
            loginConfig: $resolved->login,
            timeouts: $resolved->timeouts,
            callback: static function (TelnetSession $session) use ($commands): string {
                $outputs = [];

                foreach ($commands as $command) {
                    $outputs[] = $session->run($command);
                }

                return implode("\n", array_filter($outputs, static fn (string $out): bool => $out !== ''));
            },
        );

        $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

        $parsed = is_array($profileAction->parser) && $profileAction->parser !== []
            ? $this->parserFactory->parse($rawOutput, $profileAction->parser)
            : [];

        return $this->dtoMapper->map($action, $parsed, $rawOutput, $durationMs, $params);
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

        $rawOutputs = $this->sessionPool->withSession(
            device: $device,
            loginConfig: $resolved->login,
            timeouts: $resolved->timeouts,
            callback: static function (TelnetSession $session) use ($prepared): array {
                $byAction = [];

                foreach ($prepared as $item) {
                    $itemStart = hrtime(true);
                    $outputs = [];

                    foreach ($item['commands'] as $command) {
                        $outputs[] = $session->run($command);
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

            $results[$key] = $this->dtoMapper->map($item['action'], $parsed, $rawOutput, $durationMs, $item['params']);
        }

        return $results;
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

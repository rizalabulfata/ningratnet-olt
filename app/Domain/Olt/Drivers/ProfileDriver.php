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
use App\Models\Device;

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

        return $resolved->action($action) !== null;
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
    {
        $resolved = $this->profileResolver->resolveForDevice($device);
        $profileAction = $resolved?->action($action);

        if ($resolved === null || $profileAction === null) {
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
}

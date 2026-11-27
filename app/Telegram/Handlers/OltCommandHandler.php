<?php

namespace App\Telegram\Handlers;

use App\Domain\Olt\ActionKey;
use App\Models\TelegramUser;
use SergiX44\Nutgram\Nutgram;

class OltCommandHandler
{
    public function __construct(
        private readonly DeviceTargetResolver $devices = new DeviceTargetResolver,
        private readonly BotActionDispatcher $dispatcher = new BotActionDispatcher,
        private readonly StartHelpOltsHandler $menuHandler = new StartHelpOltsHandler,
    ) {}

    public function olt(Nutgram $bot, ?string $name = null): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        if ($name === null || trim($name) === '') {
            $this->menuHandler->olts($bot);

            return;
        }

        $device = $this->devices->findByName($user, $name);

        if ($device === null) {
            $bot->sendMessage('❌ Device not found or not in your access scope.');

            return;
        }

        $this->dispatcher->dispatch(
            bot: $bot,
            user: $user,
            device: $device,
            action: ActionKey::DeviceInfo,
            withDeviceActionsKeyboard: true,
        );
    }

    public function offline(Nutgram $bot, ?string $name = null): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        if ($name === null || trim($name) === '') {
            $bot->sendMessage('Usage: /offline <olt-name>');

            return;
        }

        $device = $this->devices->findByName($user, $name);

        if ($device === null) {
            $bot->sendMessage('❌ Device not found or not in your access scope.');

            return;
        }

        $this->dispatcher->dispatch(
            bot: $bot,
            user: $user,
            device: $device,
            action: ActionKey::OnuOffline,
        );
    }

    public function ports(Nutgram $bot, ?string $name = null): void
    {
        $this->dispatchSimpleDeviceCommand($bot, $name, ActionKey::PortList, 'Usage: /ports <switch-name>');
    }

    public function alarms(Nutgram $bot, ?string $name = null): void
    {
        $this->dispatchSimpleDeviceCommand($bot, $name, ActionKey::DeviceAlarms, 'Usage: /alarms <olt-name>');
    }

    private function dispatchSimpleDeviceCommand(Nutgram $bot, ?string $name, ActionKey $action, string $usage): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        if ($name === null || trim($name) === '') {
            $bot->sendMessage($usage);

            return;
        }

        $device = $this->devices->findByName($user, $name);

        if ($device === null) {
            $bot->sendMessage('❌ Device not found or not in your access scope.');

            return;
        }

        $this->dispatcher->dispatch($bot, $user, $device, $action);
    }

    public function handleCallback(Nutgram $bot, int $deviceId, string $code, ?string $arg = null): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        $device = $this->devices->findById($user, $deviceId);

        if ($device === null) {
            $bot->answerCallbackQuery(text: '⛔ Device not found or access denied.', show_alert: true);

            return;
        }

        match ($code) {
            'info' => $this->dispatcher->dispatch($bot, $user, $device, ActionKey::DeviceInfo, forceFresh: false, withDeviceActionsKeyboard: true),
            'ref' => $this->dispatcher->dispatch($bot, $user, $device, ActionKey::DeviceInfo, forceFresh: true, withDeviceActionsKeyboard: true),
            'off' => $this->dispatcher->dispatch($bot, $user, $device, ActionKey::OnuOffline, forceFresh: $arg === 'ref'),
            'pon' => $this->dispatcher->dispatch($bot, $user, $device, ActionKey::PonList, forceFresh: $arg === 'ref'),
            'ports' => $this->dispatcher->dispatch($bot, $user, $device, ActionKey::PortList, forceFresh: $arg === 'ref'),
            'alm' => $this->dispatcher->dispatch($bot, $user, $device, ActionKey::DeviceAlarms, forceFresh: $arg === 'ref'),
            default => $bot->answerCallbackQuery(text: 'Unknown action.'),
        };
    }

    private function user(Nutgram $bot): ?TelegramUser
    {
        $user = $bot->get('telegram_user');

        return $user instanceof TelegramUser ? $user : null;
    }
}

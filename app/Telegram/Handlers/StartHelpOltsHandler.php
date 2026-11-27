<?php

namespace App\Telegram\Handlers;

use App\Domain\Olt\ActionKey;
use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use App\Services\Telegram\TelegramCommandRegistry;
use App\Telegram\Keyboards\TelegramKeyboardBuilder;
use SergiX44\Nutgram\Nutgram;

class StartHelpOltsHandler
{
    public const int DEVICES_PER_PAGE = 8;

    public function __construct(
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
        private readonly TelegramKeyboardBuilder $keyboards = new TelegramKeyboardBuilder,
        private readonly TelegramCommandRegistry $registry = new TelegramCommandRegistry,
    ) {}

    public function start(Nutgram $bot): void
    {
        $user = $this->telegramUser($bot);

        if ($user === null) {
            return;
        }

        $welcome = Setting::get('bot.welcome_message');
        $greeting = is_string($welcome) && $welcome !== ''
            ? htmlspecialchars($welcome, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            : 'Welcome to <b>Ningrat OLT Bot</b>!';

        $text = "{$greeting}\nRole: <b>{$user->role->label()}</b>\n\nChoose an option below or type /help.";

        if ($bot->callbackQuery() !== null) {
            $bot->answerCallbackQuery();
            $bot->editMessageText(
                text: $text,
                parse_mode: 'HTML',
                reply_markup: $this->keyboards->mainMenu($user),
            );

            return;
        }

        $bot->sendMessage(
            text: $text,
            parse_mode: 'HTML',
            reply_markup: $this->keyboards->mainMenu($user),
        );
    }

    public function help(Nutgram $bot): void
    {
        $user = $this->telegramUser($bot);

        if ($user === null) {
            return;
        }

        $lines = ["<b>Available Commands ({$user->role->label()})</b>", ''];

        foreach ($this->registry->enabledCommands() as $item) {
            $cmd = $item['command'];

            if ($cmd === 'raw' && ! $this->guard->canPerformAction($user, ActionKey::Raw)) {
                continue;
            }

            if ($cmd === 'reboot' && ! $this->guard->canPerformAction($user, ActionKey::OnuReboot)) {
                continue;
            }

            $lines[] = "/{$cmd} — {$item['description']}";
        }

        $text = implode("\n", $lines);

        if ($bot->callbackQuery() !== null) {
            $bot->answerCallbackQuery();
            $bot->editMessageText(text: $text, parse_mode: 'HTML', reply_markup: $this->keyboards->mainMenu($user));

            return;
        }

        $bot->sendMessage(text: $text, parse_mode: 'HTML');
    }

    public function olts(Nutgram $bot, int $page = 1): void
    {
        $user = $this->telegramUser($bot);

        if ($user === null) {
            return;
        }

        $query = $this->guard->accessibleDevices($user)->orderBy('name');
        $total = $query->count();

        if ($total === 0) {
            $text = '<i>No devices are currently assigned to your account.</i>';

            if ($bot->callbackQuery() !== null) {
                $bot->answerCallbackQuery();
                $bot->editMessageText(text: $text, parse_mode: 'HTML', reply_markup: $this->keyboards->mainMenu($user));

                return;
            }

            $bot->sendMessage(text: $text, parse_mode: 'HTML');

            return;
        }

        $totalPages = max(1, (int) ceil($total / self::DEVICES_PER_PAGE));
        $page = max(1, min($page, $totalPages));

        $devices = $query
            ->forPage($page, self::DEVICES_PER_PAGE)
            ->get();

        $lines = ["<b>Accessible Devices</b> (Page {$page}/{$totalPages})", ''];

        /** @var Device $device */
        foreach ($devices as $device) {
            $emoji = match ($device->status) {
                DeviceStatus::Online => '🟢',
                DeviceStatus::Offline => '🔴',
                DeviceStatus::Unknown => '⚪',
            };
            $name = htmlspecialchars($device->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $vendor = $device->vendor ? ' ('.htmlspecialchars($device->vendor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').')' : '';
            $lines[] = "{$emoji} <b>{$name}</b>{$vendor}";
        }

        $text = implode("\n", $lines);
        $markup = $this->keyboards->deviceList($devices, $page, $totalPages);

        if ($bot->callbackQuery() !== null) {
            $bot->answerCallbackQuery();
            $bot->editMessageText(text: $text, parse_mode: 'HTML', reply_markup: $markup);

            return;
        }

        $bot->sendMessage(text: $text, parse_mode: 'HTML', reply_markup: $markup);
    }

    private function telegramUser(Nutgram $bot): ?TelegramUser
    {
        $user = $bot->get('telegram_user');

        return $user instanceof TelegramUser ? $user : null;
    }
}

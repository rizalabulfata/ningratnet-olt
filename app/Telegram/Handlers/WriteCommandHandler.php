<?php

namespace App\Telegram\Handlers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\OnuIdentifier;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Keyboards\CallbackData;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class WriteCommandHandler
{
    public function __construct(
        private readonly DeviceTargetResolver $devices = new DeviceTargetResolver,
        private readonly BotActionDispatcher $dispatcher = new BotActionDispatcher,
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
    ) {}

    public function reboot(Nutgram $bot, ?string $args = null): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        if (! $this->guard->canPerformAction($user, ActionKey::OnuReboot)) {
            $bot->sendMessage('⛔ Your role is not permitted to reboot ONUs.');

            return;
        }

        $parts = $this->splitArgs($args);

        if (count($parts) < 2) {
            $bot->sendMessage(
                text: "Usage: <code>/reboot &lt;olt-name&gt; &lt;onu-id&gt;</code>\nExample: <code>/reboot OLT-1 1/1/1:1</code>",
                parse_mode: 'HTML',
            );

            return;
        }

        $device = $this->devices->findByName($user, $parts[0]);

        if ($device === null) {
            $bot->sendMessage('❌ Device not found or not in your access scope.');

            return;
        }

        $port = '';
        $onu = $parts[1];

        if (isset($parts[2])) {
            $port = $parts[1];
            $onu = $parts[2];
        } elseif (str_contains($parts[1], ':')) {
            [$port] = explode(':', $parts[1], 2);
        }

        $keyboard = InlineKeyboardMarkup::make()->addRow(
            InlineKeyboardButton::make(
                text: '✅ Confirm Reboot',
                callback_data: CallbackData::encode('rb', 'go', (string) $device->id, $port, $onu),
            ),
            InlineKeyboardButton::make(
                text: '❌ Cancel',
                callback_data: CallbackData::encode('rb', 'cancel'),
            ),
        );

        $bot->sendMessage(
            text: "⚠️ <b>Confirm ONU Reboot</b>\nDevice: <b>{$this->e($device->name)}</b>\nONU: <code>{$this->e($onu)}</code>",
            parse_mode: 'HTML',
            reply_markup: $keyboard,
        );
    }

    public function handleRebootCallback(Nutgram $bot, string $action, ?string $deviceId = null, ?string $port = null, ?string $onu = null): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        if ($action === 'cancel') {
            $bot->answerCallbackQuery(text: 'Cancelled');
            $bot->editMessageText(text: '❌ ONU reboot cancelled.');

            return;
        }

        if (! $this->guard->canPerformAction($user, ActionKey::OnuReboot)) {
            $bot->answerCallbackQuery(text: '⛔ Permission denied.', show_alert: true);

            return;
        }

        $device = $deviceId !== null ? $this->devices->findById($user, (int) $deviceId) : null;

        if ($device === null || $onu === null || $onu === '') {
            $bot->answerCallbackQuery(text: '❌ Device or ONU not found.', show_alert: true);

            return;
        }

        $bot->answerCallbackQuery();

        $params = OnuIdentifier::parse($onu, $port !== '' ? $port : null)->toParams(legacyOnuIsIndex: false);

        $this->dispatcher->dispatch(
            bot: $bot,
            user: $user,
            device: $device,
            action: ActionKey::OnuReboot,
            params: $params,
            forceFresh: true,
        );
    }

    public function raw(Nutgram $bot, ?string $args = null): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        if (! $this->guard->canPerformAction($user, ActionKey::Raw)) {
            $bot->sendMessage('⛔ Raw command execution is restricted to Bot Admins.');

            return;
        }

        $trimmed = trim((string) $args);

        if ($trimmed === '' || ! preg_match('/^(\S+)\s+(.+)$/s', $trimmed, $matches)) {
            $bot->sendMessage(
                text: "Usage: <code>/raw &lt;olt-name&gt; &lt;command&gt;</code>\nExample: <code>/raw OLT-1 show version</code>",
                parse_mode: 'HTML',
            );

            return;
        }

        $device = $this->devices->findByName($user, $matches[1]);

        if ($device === null) {
            $bot->sendMessage('❌ Device not found or not in your access scope.');

            return;
        }

        $command = trim($matches[2]);
        $denyPattern = (string) Setting::get(
            'bot.raw_deny_pattern',
            '/\b(reload|reboot|erase|write\s+erase|delete|format|shutdown|reset\s+saved-configuration|factory-reset)\b/i',
        );

        if ($denyPattern !== '' && preg_match($denyPattern, $command) === 1) {
            $bot->sendMessage('⛔ Command blocked by safety policy.');

            return;
        }

        $this->dispatcher->dispatch(
            bot: $bot,
            user: $user,
            device: $device,
            action: ActionKey::Raw,
            params: ['command' => $command],
            forceFresh: true,
        );
    }

    /**
     * @return array<int, string>
     */
    private function splitArgs(?string $args): array
    {
        $trimmed = trim((string) $args);

        if ($trimmed === '') {
            return [];
        }

        $parts = preg_split('/\s+/', $trimmed);

        return is_array($parts) ? array_values(array_filter($parts, static fn (string $v): bool => $v !== '')) : [];
    }

    private function user(Nutgram $bot): ?TelegramUser
    {
        $user = $bot->get('telegram_user');

        return $user instanceof TelegramUser ? $user : null;
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

<?php

namespace App\Telegram\Handlers;

use App\Enums\DeviceType;
use App\Jobs\RunQuickListOnuJob;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Keyboards\CallbackData;
use Illuminate\Support\Facades\DB;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class ListOnuHandler
{
    public function __construct(
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
        private readonly DeviceTargetResolver $devices = new DeviceTargetResolver,
    ) {}

    public function handle(Nutgram $bot, ?string $args = null): void
    {
        $user = $bot->get('telegram_user');

        if (! $user instanceof TelegramUser) {
            return;
        }

        $locale = (string) Setting::get('bot.language', 'id');
        $accessible = $this->guard->accessibleDevices($user)
            ->where('type', DeviceType::Olt->value)
            ->orderBy('name')
            ->get();

        if ($accessible->isEmpty()) {
            $bot->sendMessage(__('bot.messages.no_devices', locale: $locale));

            return;
        }

        $tokens = $this->parseTokens($args);
        $oltArg = $tokens['olt'];
        $portArg = $tokens['port'];

        if ($oltArg === null) {
            if ($accessible->count() === 1) {
                $this->showPortPicker($bot, $user, $accessible->first(), null, $locale);

                return;
            }

            $keyboard = InlineKeyboardMarkup::make();

            foreach ($accessible as $dev) {
                $keyboard->addRow(
                    InlineKeyboardButton::make(
                        text: $dev->name,
                        callback_data: CallbackData::encode('qlo', (string) $user->id, (string) $dev->id),
                    ),
                );
            }

            $bot->sendMessage(text: __('bot.messages.pick_olt', locale: $locale), reply_markup: $keyboard);

            return;
        }

        $device = $this->devices->findByName($user, $oltArg);

        if ($device === null) {
            $bot->sendMessage(__('bot.errors.no_permission', locale: $locale));

            return;
        }

        if ($portArg === null) {
            $this->showPortPicker($bot, $user, $device, null, $locale);

            return;
        }

        $chatId = $bot->chatId();

        if ($chatId === null) {
            return;
        }

        $msg = $bot->sendMessage(__('bot.messages.loading', locale: $locale));

        if ($msg === null) {
            return;
        }

        RunQuickListOnuJob::dispatch(
            chatId: (int) $chatId,
            messageId: $msg->message_id,
            telegramUserId: $user->id,
            deviceId: $device->id,
            port: $portArg,
            page: 1,
            forceFresh: false,
        );
    }

    public function handleOltCallback(Nutgram $bot, int $ownerId, int $deviceId): void
    {
        $user = $bot->get('telegram_user');
        $locale = (string) Setting::get('bot.language', 'id');

        if (! $user instanceof TelegramUser || $user->id !== $ownerId) {
            $bot->answerCallbackQuery(text: __('bot.errors.no_permission', locale: $locale), show_alert: true);

            return;
        }

        $device = $this->devices->findById($user, $deviceId);

        if ($device === null) {
            $bot->answerCallbackQuery(text: __('bot.errors.no_permission', locale: $locale), show_alert: true);

            return;
        }

        $messageId = $bot->callbackQuery()?->message?->message_id;
        $bot->answerCallbackQuery();

        $this->showPortPicker($bot, $user, $device, $messageId, $locale);
    }

    public function handlePageCallback(
        Nutgram $bot,
        int $ownerId,
        int $deviceId,
        string $port,
        int $page,
        bool $forceFresh,
    ): void {
        $user = $bot->get('telegram_user');
        $locale = (string) Setting::get('bot.language', 'id');

        if (! $user instanceof TelegramUser || $user->id !== $ownerId) {
            $bot->answerCallbackQuery(text: __('bot.errors.no_permission', locale: $locale), show_alert: true);

            return;
        }

        $device = $this->devices->findById($user, $deviceId);

        if ($device === null) {
            $bot->answerCallbackQuery(text: __('bot.errors.no_permission', locale: $locale), show_alert: true);

            return;
        }

        $chatId = $bot->chatId();
        $messageId = $bot->callbackQuery()?->message?->message_id;

        if ($chatId === null || $messageId === null) {
            return;
        }

        $bot->answerCallbackQuery();
        $bot->editMessageText(
            text: __('bot.messages.loading', locale: $locale),
            chat_id: $chatId,
            message_id: $messageId,
        );

        RunQuickListOnuJob::dispatch(
            chatId: (int) $chatId,
            messageId: (int) $messageId,
            telegramUserId: $user->id,
            deviceId: $device->id,
            port: $port,
            page: $page,
            forceFresh: $forceFresh,
        );
    }

    private function showPortPicker(
        Nutgram $bot,
        TelegramUser $user,
        Device $device,
        ?int $editMessageId,
        string $locale,
    ): void {
        $ports = OnuInventory::query()
            ->where('device_id', $device->id)
            ->whereNotNull('pon_port')
            ->select('pon_port', DB::raw('COUNT(*) as total'))
            ->groupBy('pon_port')
            ->orderBy('pon_port')
            ->get();

        $keyboard = InlineKeyboardMarkup::make();

        foreach ($ports as $row) {
            $portName = (string) $row->pon_port;
            $count = (int) $row->total;
            $keyboard->addRow(
                InlineKeyboardButton::make(
                    text: "{$portName} ({$count} ONUs)",
                    callback_data: CallbackData::encode('qlp', (string) $user->id, (string) $device->id, $portName, '1', '0'),
                ),
            );
        }

        $keyboard->addRow(
            InlineKeyboardButton::make(
                text: 'All Ports',
                callback_data: CallbackData::encode('qlp', (string) $user->id, (string) $device->id, 'all', '1', '0'),
            ),
        );

        $text = __('bot.messages.pick_port', ['olt' => $device->name], $locale);
        $chatId = $bot->chatId();

        if ($editMessageId !== null && $chatId !== null) {
            $bot->editMessageText(text: $text, chat_id: $chatId, message_id: $editMessageId, reply_markup: $keyboard);
        } else {
            $bot->sendMessage(text: $text, reply_markup: $keyboard);
        }
    }

    /**
     * @return array{olt: ?string, port: ?string}
     */
    private function parseTokens(?string $args): array
    {
        $trimmed = trim((string) preg_replace('/\s+/', ' ', (string) $args));
        $trimmed = preg_replace('/^onu\b\s*/i', '', $trimmed) ?? '';
        $trimmed = trim($trimmed);

        if ($trimmed === '') {
            return ['olt' => null, 'port' => null];
        }

        $parts = explode(' ', $trimmed);

        if (count($parts) === 1) {
            return ['olt' => $parts[0], 'port' => null];
        }

        $last = end($parts);

        if (is_string($last) && preg_match('/^\d+\/\d+(?:\/\d+)?$/', $last) === 1) {
            array_pop($parts);

            return ['olt' => implode(' ', $parts), 'port' => $last];
        }

        return ['olt' => $trimmed, 'port' => null];
    }
}

<?php

namespace App\Telegram\Handlers;

use App\Domain\Olt\ActionKey;
use App\Jobs\ExecuteBotDeviceActionJob;
use App\Models\Device;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessDeniedException;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Support\PendingMessageWatchdog;
use SergiX44\Nutgram\Nutgram;

class BotActionDispatcher
{
    public function __construct(
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
    ) {}

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function dispatch(
        Nutgram $bot,
        TelegramUser $user,
        Device $device,
        ActionKey $action,
        array $params = [],
        bool $forceFresh = false,
        bool $withDeviceActionsKeyboard = false,
    ): void {
        try {
            $this->guard->authorize($user, $device, $action);
        } catch (TelegramAccessDeniedException $e) {
            $msg = '⛔ '.$e->getMessage();

            if ($bot->callbackQuery() !== null) {
                $bot->answerCallbackQuery(text: $msg, show_alert: true);

                return;
            }

            $bot->sendMessage($msg);

            return;
        }

        $deviceName = htmlspecialchars($device->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $loadingText = "⏳ Running <b>{$action->label()}</b> on <b>{$deviceName}</b>…";

        $chatId = $bot->chatId();

        if ($chatId === null) {
            return;
        }

        $callbackMessage = $bot->callbackQuery()?->message;

        if ($bot->callbackQuery() !== null && $callbackMessage !== null) {
            $bot->answerCallbackQuery();
            $message = $bot->editMessageText(text: $loadingText, parse_mode: 'HTML');
            $messageId = is_object($message) ? $message->message_id : $callbackMessage->message_id;
        } else {
            $message = $bot->sendMessage(text: $loadingText, parse_mode: 'HTML');
            $messageId = $message?->message_id;
        }

        if ($messageId === null) {
            return;
        }

        PendingMessageWatchdog::register((int) $chatId, (int) $messageId, 120);

        ExecuteBotDeviceActionJob::dispatch(
            chatId: (int) $chatId,
            messageId: (int) $messageId,
            telegramUserId: $user->id,
            deviceId: $device->id,
            actionKey: $action->value,
            params: $params,
            forceFresh: $forceFresh,
            withDeviceActionsKeyboard: $withDeviceActionsKeyboard,
        );
    }
}

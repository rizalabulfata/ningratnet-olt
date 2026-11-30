<?php

namespace App\Telegram\Support;

use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use SergiX44\Nutgram\Telegram\Types\Message\Message;
use Throwable;

class SafeTelegramEditor
{
    /**
     * Safely edit a Telegram message, ignoring "message is not modified" errors
     * and logging warnings for transient or rate-limit failures without throwing.
     */
    public static function editMessageText(
        Nutgram $bot,
        int|string $chatId,
        int $messageId,
        string $text,
        ?string $parseMode = null,
        ?InlineKeyboardMarkup $replyMarkup = null,
    ): ?Message {
        PendingMessageWatchdog::resolve((int) $chatId, $messageId);

        try {
            return $bot->editMessageText(
                text: mb_substr($text, 0, 4096),
                chat_id: $chatId,
                message_id: $messageId,
                parse_mode: $parseMode,
                reply_markup: $replyMarkup,
            );
        } catch (Throwable $e) {
            if (str_contains(strtolower($e->getMessage()), 'message is not modified')) {
                return null;
            }

            Log::warning('Telegram editMessageText failed', [
                'chat_id' => $chatId,
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}

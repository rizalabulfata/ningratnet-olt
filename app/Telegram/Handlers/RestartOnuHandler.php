<?php

namespace App\Telegram\Handlers;

use App\Domain\Olt\ActionKey;
use App\Jobs\RunQuickRestartOnuJob;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\OnuNameResolver;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Formatters\OnuDetailFormatter;
use App\Telegram\Keyboards\CallbackData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class RestartOnuHandler
{
    public function __construct(
        private readonly OnuNameResolver $resolver = new OnuNameResolver,
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
        private readonly OnuDetailFormatter $detailFormatter = new OnuDetailFormatter,
    ) {}

    public function handle(Nutgram $bot, ?string $args = null): void
    {
        $user = $bot->get('telegram_user');

        if (! $user instanceof TelegramUser) {
            return;
        }

        $locale = (string) Setting::get('bot.language', 'id');

        if (! $this->guard->canPerformAction($user, ActionKey::OnuReboot)) {
            $bot->sendMessage(__('bot.errors.no_permission', locale: $locale));

            return;
        }

        $query = $this->extractOnuName($args);

        if ($query === null) {
            $bot->sendMessage(__('bot.messages.restart_usage', locale: $locale));

            return;
        }

        $resolved = $this->resolver->resolve($user, $query);

        if ($resolved['status'] === 'no_devices') {
            $bot->sendMessage(__('bot.messages.no_devices', locale: $locale));

            return;
        }

        if ($resolved['status'] === 'na_ambiguous') {
            $bot->sendMessage(__('bot.messages.ambiguous_name', ['name' => $query], $locale));

            return;
        }

        if ($resolved['status'] === 'not_found' || $resolved['status'] === 'stale_inventory') {
            $msg = __('bot.messages.not_found', ['name' => $query], $locale);

            if ($resolved['suggestions'] !== []) {
                $msg .= "\n".__('bot.messages.suggestions', locale: $locale).' '.implode(', ', $resolved['suggestions']);
            }

            $bot->sendMessage($msg);

            return;
        }

        if ($resolved['status'] === 'ambiguous' || $resolved['status'] === 'too_many') {
            $header = $resolved['status'] === 'too_many'
                ? __('bot.messages.too_many_matches', ['count' => $resolved['total']], $locale)
                : __('bot.messages.pick_candidate', ['count' => $resolved['total']], $locale);

            $keyboard = InlineKeyboardMarkup::make();

            foreach ($resolved['candidates'] as $candidate) {
                $label = ($candidate->name ?: 'NA').' · '.($candidate->device?->name ?? 'OLT').' · '.$candidate->onu_id;
                $keyboard->addRow(
                    InlineKeyboardButton::make(
                        text: mb_substr($label, 0, 64),
                        callback_data: CallbackData::encode('qr', (string) $user->id, (string) $candidate->id),
                    ),
                );
            }

            $bot->sendMessage(text: $header, reply_markup: $keyboard);

            return;
        }

        /** @var OnuInventory $match */
        $match = $resolved['match'];
        $chatId = $bot->chatId();

        if ($chatId === null) {
            return;
        }

        $this->initiateRestart($bot, $user, $match, (int) $chatId, null, $locale);
    }

    public function handleCandidateCallback(Nutgram $bot, int $ownerId, int $inventoryId): void
    {
        $user = $bot->get('telegram_user');
        $locale = (string) Setting::get('bot.language', 'id');

        if (! $user instanceof TelegramUser || $user->id !== $ownerId || ! $this->guard->canPerformAction($user, ActionKey::OnuReboot)) {
            $bot->answerCallbackQuery(text: __('bot.errors.no_permission', locale: $locale), show_alert: true);

            return;
        }

        $inventory = OnuInventory::query()->with('device')->find($inventoryId);

        if ($inventory === null || $inventory->device === null || ! $this->guard->accessibleDevices($user)->where('devices.id', $inventory->device_id)->exists()) {
            $bot->answerCallbackQuery(text: __('bot.errors.no_permission', locale: $locale), show_alert: true);

            return;
        }

        $chatId = $bot->chatId();
        $messageId = $bot->callbackQuery()?->message?->message_id;

        if ($chatId === null || $messageId === null) {
            return;
        }

        $bot->answerCallbackQuery();
        $this->initiateRestart($bot, $user, $inventory, (int) $chatId, (int) $messageId, $locale);
    }

    public function handleConfirmCallback(Nutgram $bot, string $action, string $token): void
    {
        $user = $bot->get('telegram_user');
        $locale = (string) Setting::get('bot.language', 'id');

        if (! $user instanceof TelegramUser) {
            return;
        }

        /** @var array{user_id: int, inventory_id: int}|null $payload */
        $payload = Cache::pull("tg:qrb:{$token}");

        if ($payload === null) {
            $bot->answerCallbackQuery(text: __('bot.errors.confirm_expired', locale: $locale), show_alert: true);

            return;
        }

        if ((int) $payload['user_id'] !== $user->id || ! $this->guard->canPerformAction($user, ActionKey::OnuReboot)) {
            Cache::put("tg:qrb:{$token}", $payload, 60);
            $bot->answerCallbackQuery(text: __('bot.errors.no_permission', locale: $locale), show_alert: true);

            return;
        }

        $chatId = $bot->chatId();
        $messageId = $bot->callbackQuery()?->message?->message_id;

        if ($chatId === null || $messageId === null) {
            return;
        }

        if ($action === 'cancel') {
            $bot->answerCallbackQuery();
            $bot->editMessageText(
                text: __('bot.buttons.cancel', locale: $locale),
                chat_id: $chatId,
                message_id: $messageId,
            );

            return;
        }

        $inventory = OnuInventory::query()->find((int) $payload['inventory_id']);

        if ($inventory === null) {
            $bot->answerCallbackQuery(text: __('bot.errors.confirm_expired', locale: $locale), show_alert: true);

            return;
        }

        $remaining = $this->cooldownRemaining($inventory->id);

        if ($remaining > 0) {
            $bot->answerCallbackQuery(
                text: __('bot.messages.restart_cooldown', ['seconds' => $remaining], $locale),
                show_alert: true,
            );

            return;
        }

        $bot->answerCallbackQuery();
        $bot->editMessageText(
            text: __('bot.messages.loading', locale: $locale),
            chat_id: $chatId,
            message_id: $messageId,
        );

        RunQuickRestartOnuJob::dispatch(
            chatId: (int) $chatId,
            messageId: (int) $messageId,
            telegramUserId: $user->id,
            inventoryId: $inventory->id,
        );
    }

    private function initiateRestart(
        Nutgram $bot,
        TelegramUser $user,
        OnuInventory $inventory,
        int $chatId,
        ?int $editMessageId,
        string $locale,
    ): void {
        $remaining = $this->cooldownRemaining($inventory->id);

        if ($remaining > 0) {
            $msg = __('bot.messages.restart_cooldown', ['seconds' => $remaining], $locale);

            if ($editMessageId !== null) {
                $bot->editMessageText(text: $msg, chat_id: $chatId, message_id: $editMessageId);
            } else {
                $bot->sendMessage($msg);
            }

            return;
        }

        $requireConfirm = (bool) Setting::get('bot.restart_confirmation', true);

        if ($requireConfirm) {
            $token = Str::random(16);
            Cache::put("tg:qrb:{$token}", [
                'user_id' => $user->id,
                'inventory_id' => $inventory->id,
            ], 60);

            $card = $this->detailFormatter->format($inventory, isLastKnown: true, locale: $locale);
            $text = __('bot.messages.restart_confirm', locale: $locale)."\n\n".$card;

            $keyboard = InlineKeyboardMarkup::make()->addRow(
                InlineKeyboardButton::make(
                    text: __('bot.buttons.confirm_restart', locale: $locale),
                    callback_data: CallbackData::encode('qrb', 'go', $token),
                ),
                InlineKeyboardButton::make(
                    text: __('bot.buttons.cancel', locale: $locale),
                    callback_data: CallbackData::encode('qrb', 'cancel', $token),
                ),
            );

            if ($editMessageId !== null) {
                $bot->editMessageText(text: $text, chat_id: $chatId, message_id: $editMessageId, reply_markup: $keyboard);
            } else {
                $bot->sendMessage(text: $text, reply_markup: $keyboard);
            }

            return;
        }

        if ($editMessageId !== null) {
            $bot->editMessageText(
                text: __('bot.messages.loading', locale: $locale),
                chat_id: $chatId,
                message_id: $editMessageId,
            );
            $messageId = $editMessageId;
        } else {
            $msg = $bot->sendMessage(__('bot.messages.loading', locale: $locale));

            if ($msg === null) {
                return;
            }

            $messageId = $msg->message_id;
        }

        RunQuickRestartOnuJob::dispatch(
            chatId: $chatId,
            messageId: $messageId,
            telegramUserId: $user->id,
            inventoryId: $inventory->id,
        );
    }

    private function cooldownRemaining(int $inventoryId): int
    {
        $expiresAt = Cache::get("tg:restart_cd:{$inventoryId}");

        if (! is_numeric($expiresAt)) {
            return 0;
        }

        return max(0, (int) $expiresAt - time());
    }

    private function extractOnuName(?string $args): ?string
    {
        $trimmed = trim((string) preg_replace('/\s+/', ' ', (string) $args));

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^onu\s+(.+)$/i', $trimmed, $m) === 1) {
            $name = trim($m[1]);

            return $name !== '' ? $name : null;
        }

        return null;
    }
}

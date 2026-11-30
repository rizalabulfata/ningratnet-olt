<?php

namespace App\Telegram\Handlers;

use App\Enums\DeviceType;
use App\Jobs\RefreshInventoryAndRecheckOnuJob;
use App\Jobs\RunQuickCekOnuJob;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\OnuNameResolver;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Keyboards\CallbackData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class CekOnuHandler
{
    public function __construct(
        private readonly OnuNameResolver $resolver = new OnuNameResolver,
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
    ) {}

    public function handle(Nutgram $bot, ?string $args = null): void
    {
        $user = $bot->get('telegram_user');

        if (! $user instanceof TelegramUser) {
            return;
        }

        $locale = (string) Setting::get('bot.language', 'id');
        $query = $this->extractOnuName($args);

        if ($query === null) {
            $bot->sendMessage(__('bot.messages.cek_usage', locale: $locale));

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
            $staleCutoff = Date::now()->subMinutes(10);
            $staleDevices = $this->guard->accessibleDevices($user)
                ->where('type', DeviceType::Olt->value)
                ->where(static function ($q) use ($staleCutoff): void {
                    $q->whereNull('last_synced_at')
                        ->orWhere('last_synced_at', '<', $staleCutoff);
                })
                ->get(['id']);

            $hasRefreshableDevice = $staleDevices->contains(
                static fn ($dev): bool => ! Cache::has("olt:ondemand_sync:{$dev->id}"),
            );

            if ($resolved['status'] === 'stale_inventory' || $hasRefreshableDevice) {
                $chatId = $bot->chatId();

                if ($chatId !== null) {
                    $msg = $bot->sendMessage('🔄 Menyinkronkan data OLT…');

                    if ($msg !== null) {
                        RefreshInventoryAndRecheckOnuJob::dispatch(
                            chatId: (int) $chatId,
                            messageId: $msg->message_id,
                            telegramUserId: $user->id,
                            query: $query,
                        );

                        return;
                    }
                }
            }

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
                        callback_data: CallbackData::encode('qc', (string) $user->id, (string) $candidate->id),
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

        $message = $bot->sendMessage(__('bot.messages.loading', locale: $locale));

        if ($message === null) {
            return;
        }

        RunQuickCekOnuJob::dispatch(
            chatId: (int) $chatId,
            messageId: $message->message_id,
            telegramUserId: $user->id,
            inventoryId: $match->id,
            forceFresh: false,
        );
    }

    public function handleCandidateCallback(Nutgram $bot, int $ownerId, int $inventoryId, bool $forceFresh = false): void
    {
        $user = $bot->get('telegram_user');
        $locale = (string) Setting::get('bot.language', 'id');

        if (! $user instanceof TelegramUser || $user->id !== $ownerId) {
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
        $bot->editMessageText(
            text: __('bot.messages.loading', locale: $locale),
            chat_id: $chatId,
            message_id: $messageId,
        );

        RunQuickCekOnuJob::dispatch(
            chatId: (int) $chatId,
            messageId: (int) $messageId,
            telegramUserId: $user->id,
            inventoryId: $inventory->id,
            forceFresh: $forceFresh,
        );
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

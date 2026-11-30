<?php

namespace App\Jobs;

use App\Domain\Olt\ActionService;
use App\Enums\DeviceType;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\OnuNameResolver;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Keyboards\CallbackData;
use App\Telegram\Support\SafeTelegramEditor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Throwable;

class RefreshInventoryAndRecheckOnuJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly int $chatId,
        public readonly int $messageId,
        public readonly int $telegramUserId,
        public readonly string $query,
    ) {
        $this->onQueue('telnet-bulk');
    }

    public function handle(
        ActionService $actionService,
        TelegramAccessGuard $guard,
        OnuNameResolver $resolver,
        Nutgram $bot,
    ): void {
        $locale = (string) Setting::get('bot.language', 'id');
        $user = TelegramUser::query()->find($this->telegramUserId);

        if ($user === null) {
            return;
        }

        $staleCutoff = Date::now()->subMinutes(10);
        $staleDevices = $guard->accessibleDevices($user)
            ->where('type', DeviceType::Olt->value)
            ->where(static function ($q) use ($staleCutoff): void {
                $q->whereNull('last_synced_at')
                    ->orWhere('last_synced_at', '<', $staleCutoff);
            })
            ->orderBy('last_synced_at')
            ->limit(3)
            ->get();

        $syncJob = new SyncOnuInventoryJob;

        foreach ($staleDevices as $device) {
            if (! Cache::add("olt:ondemand_sync:{$device->id}", true, 120)) {
                continue;
            }

            try {
                $syncJob->syncDevice($device, $actionService);
            } catch (Throwable $e) {
                Log::warning('On-demand inventory refresh failed for device', [
                    'device_id' => $device->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $resolved = $resolver->resolve($user, $this->query);

        if ($resolved['status'] === 'matched') {
            /** @var OnuInventory $match */
            $match = $resolved['match'];

            RunQuickCekOnuJob::dispatch(
                chatId: $this->chatId,
                messageId: $this->messageId,
                telegramUserId: $user->id,
                inventoryId: $match->id,
                forceFresh: false,
            );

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

            SafeTelegramEditor::editMessageText(
                bot: $bot,
                chatId: $this->chatId,
                messageId: $this->messageId,
                text: $header,
                replyMarkup: $keyboard,
            );

            return;
        }

        $msg = __('bot.messages.not_found', ['name' => $this->query], $locale);

        if ($resolved['suggestions'] !== []) {
            $msg .= "\n".__('bot.messages.suggestions', locale: $locale).' '.implode(', ', $resolved['suggestions']);
        }

        SafeTelegramEditor::editMessageText(
            bot: $bot,
            chatId: $this->chatId,
            messageId: $this->messageId,
            text: $msg,
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('RefreshInventoryAndRecheckOnuJob failed', [
            'chat_id' => $this->chatId,
            'message_id' => $this->messageId,
            'query' => $this->query,
            'error' => $exception?->getMessage(),
        ]);

        $locale = (string) Setting::get('bot.language', 'id');

        SafeTelegramEditor::editMessageText(
            bot: app(Nutgram::class),
            chatId: $this->chatId,
            messageId: $this->messageId,
            text: __('bot.errors.olt_unreachable', locale: $locale),
        );
    }
}

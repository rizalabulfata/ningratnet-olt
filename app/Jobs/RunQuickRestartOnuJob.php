<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
use App\Domain\Olt\DTO\OnuIdentifier;
use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Domain\Olt\Telnet\Exceptions\TelnetCommandErrorException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetSlotTimeoutException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\DeviceRateLimiter;
use App\Services\Telegram\TelegramAccessGuard;
use App\Services\Telegram\TelegramRateLimitException;
use App\Telegram\Formatters\OnuRestartFormatter;
use App\Telegram\Keyboards\CallbackData;
use App\Telegram\Support\SafeTelegramEditor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Throwable;

class RunQuickRestartOnuJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(
        public readonly int $chatId,
        public readonly int $messageId,
        public readonly int $telegramUserId,
        public readonly int $inventoryId,
    ) {
        $this->onQueue('telnet-interactive');
    }

    public function handle(
        ActionService $actionService,
        TelegramAccessGuard $guard,
        DeviceRateLimiter $deviceLimiter,
        OnuRestartFormatter $formatter,
        Nutgram $bot,
    ): void {
        $locale = (string) Setting::get('bot.language', 'id');
        $user = TelegramUser::query()->find($this->telegramUserId);
        $inventory = OnuInventory::query()->with('device')->find($this->inventoryId);

        if ($user === null || $inventory === null || $inventory->device === null) {
            return;
        }

        $device = $inventory->device;

        try {
            $guard->authorize($user, $device, ActionKey::OnuReboot);
        } catch (Throwable) {
            SafeTelegramEditor::editMessageText(
                bot: $bot,
                chatId: $this->chatId,
                messageId: $this->messageId,
                text: __('bot.errors.no_permission', locale: $locale),
            );

            return;
        }

        $params = $this->buildOnuParams($inventory);
        $succeeded = false;
        $reason = '';

        try {
            $deviceLimiter->ensureWithinLimit($device);
            $result = $actionService->run($device, ActionKey::OnuReboot, $params, $user, true);

            if ($result->success) {
                $succeeded = true;

                $cooldown = max(0, (int) Setting::get('bot.restart_cooldown_seconds', 60));

                if ($cooldown > 0) {
                    Cache::put("tg:restart_cd:{$inventory->id}", time() + $cooldown, $cooldown);
                }
            } else {
                $reason = $result->error !== null && trim($result->error) !== ''
                    ? trim($result->error)
                    : __('bot.errors.olt_unreachable', locale: $locale);
            }
        } catch (TelegramRateLimitException $e) {
            $reason = '⏳ '.$e->getMessage();
        } catch (ActionNotSupportedException) {
            $reason = __('bot.errors.unsupported', locale: $locale);
        } catch (TelnetSlotTimeoutException) {
            $reason = '⏳ Perangkat sedang sibuk, silakan coba lagi.';
        } catch (TelnetTimeoutException) {
            $reason = __('bot.errors.telnet_timeout', locale: $locale);
        } catch (TelnetCommandErrorException $e) {
            $reason = trim($e->getMessage()) !== '' ? trim($e->getMessage()) : __('bot.errors.olt_unreachable', locale: $locale);
        } catch (TelnetConnectionException|CircuitBreakerOpenException) {
            $reason = __('bot.errors.olt_unreachable', locale: $locale);
        } catch (Throwable $e) {
            Log::warning('Quick ONU restart failed unexpectedly', [
                'device_id' => $device->id,
                'inventory_id' => $inventory->id,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
            $reason = __('bot.errors.olt_unreachable', locale: $locale);
        }

        $text = $succeeded
            ? $formatter->formatSuccess($inventory, $locale)
            : $formatter->formatFailure($inventory, $reason, $locale);

        $keyboard = InlineKeyboardMarkup::make()->addRow(
            InlineKeyboardButton::make(
                text: __('bot.buttons.check_status', locale: $locale),
                callback_data: CallbackData::encode('qcr', (string) $user->id, (string) $inventory->id),
            ),
        );

        SafeTelegramEditor::editMessageText(
            bot: $bot,
            chatId: $this->chatId,
            messageId: $this->messageId,
            text: $text,
            replyMarkup: $keyboard,
        );

        $notifyGroupId = trim((string) Setting::get('bot.restart_notify_group_id', ''));

        if ($notifyGroupId !== '') {
            $statusText = $succeeded
                ? __('bot.statuses.restart_success', locale: $locale)
                : __('bot.statuses.restart_failed', locale: $locale);

            $notifyText = __('bot.messages.restart_notify', [
                'actor' => $user->name,
                'device' => $device->name,
                'port' => $inventory->onu_id,
                'name' => $inventory->name ?: 'NA',
                'status' => $statusText,
            ], $locale);

            try {
                $bot->sendMessage(text: $notifyText, chat_id: $notifyGroupId);
            } catch (Throwable) {
                // Non-critical notification failure
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function buildOnuParams(OnuInventory $inventory): array
    {
        return OnuIdentifier::parse($inventory->onu_id, $inventory->pon_port)->toParams();
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('RunQuickRestartOnuJob failed', [
            'chat_id' => $this->chatId,
            'message_id' => $this->messageId,
            'inventory_id' => $this->inventoryId,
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

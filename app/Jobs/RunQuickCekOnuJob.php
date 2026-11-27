<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Formatters\OnuDetailFormatter;
use App\Telegram\Keyboards\CallbackData;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Throwable;

class RunQuickCekOnuJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public readonly int $chatId,
        public readonly int $messageId,
        public readonly int $telegramUserId,
        public readonly int $inventoryId,
        public readonly bool $forceFresh = false,
    ) {
        $this->onQueue('telnet');
    }

    public function handle(
        ActionService $actionService,
        TelegramAccessGuard $guard,
        OnuDetailFormatter $formatter,
        Nutgram $bot,
    ): void {
        $locale = (string) Setting::get('bot.language', 'id');
        $user = TelegramUser::query()->find($this->telegramUserId);
        $inventory = OnuInventory::query()->with('device')->find($this->inventoryId);

        if ($user === null || $inventory === null || $inventory->device === null) {
            return;
        }

        if (! $guard->accessibleDevices($user)->where('devices.id', $inventory->device_id)->exists()) {
            $bot->editMessageText(
                text: __('bot.errors.no_permission', locale: $locale),
                chat_id: $this->chatId,
                message_id: $this->messageId,
            );

            return;
        }

        $device = $inventory->device;
        $optical = null;
        $liveStatus = null;
        $isLastKnown = false;

        $params = $this->buildOnuParams($inventory);

        try {
            $optResult = $actionService->run($device, ActionKey::OnuOptical, $params, $user, $this->forceFresh);

            if ($optResult->data instanceof OpticalInfo) {
                $optical = $optResult->data;
            } elseif (is_array($optResult->data)) {
                $optical = OpticalInfo::fromArray($optResult->data);
            }

            if ($optical?->status !== null) {
                $liveStatus = $optical->status;
            }
        } catch (ActionNotSupportedException) {
            $isLastKnown = true;
        } catch (TelnetTimeoutException|TelnetConnectionException|CircuitBreakerOpenException) {
            $isLastKnown = true;
        } catch (Throwable) {
            $isLastKnown = true;
        }

        if ($liveStatus === null) {
            try {
                $findResult = $actionService->run($device, ActionKey::OnuFind, ['query' => $inventory->onu_id], $user, $this->forceFresh);

                if (is_array($findResult->data) && isset($findResult->data[0])) {
                    $first = $findResult->data[0];
                    $onu = $first instanceof Onu ? $first : (is_array($first) ? Onu::fromArray($first) : null);

                    if ($onu?->status !== null) {
                        $liveStatus = $onu->status;
                    }
                }
            } catch (Throwable) {
                // Fall back to inventory status
            }
        }

        $text = $formatter->format(
            inventory: $inventory,
            optical: $optical,
            liveStatus: $liveStatus,
            isLastKnown: $isLastKnown,
            locale: $locale,
        );

        $keyboard = InlineKeyboardMarkup::make()->addRow(
            InlineKeyboardButton::make(
                text: __('bot.buttons.refresh', locale: $locale),
                callback_data: CallbackData::encode('qcr', (string) $user->id, (string) $inventory->id),
            ),
        );

        $bot->editMessageText(
            text: mb_substr($text, 0, 4096),
            chat_id: $this->chatId,
            message_id: $this->messageId,
            reply_markup: $keyboard,
        );
    }

    /**
     * @return array<string, string>
     */
    private function buildOnuParams(OnuInventory $inventory): array
    {
        $onuId = $inventory->onu_id;
        $port = $inventory->pon_port ?? '';
        $onuNum = $onuId;

        if (str_contains($onuId, ':')) {
            [$parsedPort, $parsedNum] = explode(':', $onuId, 2);
            $port = $port !== '' ? $port : $parsedPort;
            $onuNum = $parsedNum;
        }

        return [
            'port' => $port,
            'onu' => $onuNum,
            'onu_id' => $onuId,
        ];
    }
}

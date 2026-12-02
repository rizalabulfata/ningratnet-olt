<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OnuIdentifier;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\DeviceRateLimiter;
use App\Services\Telegram\TelegramAccessGuard;
use App\Services\Telegram\TelegramRateLimitException;
use App\Telegram\Formatters\OnuDetailFormatter;
use App\Telegram\Keyboards\CallbackData;
use App\Telegram\Support\SafeTelegramEditor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Throwable;

class RunQuickCekOnuJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(
        public readonly int $chatId,
        public readonly int $messageId,
        public readonly int $telegramUserId,
        public readonly int $inventoryId,
        public readonly bool $forceFresh = false,
    ) {
        $this->onQueue('telnet-interactive');
    }

    public function handle(
        ActionService $actionService,
        TelegramAccessGuard $guard,
        DeviceRateLimiter $deviceLimiter,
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
            SafeTelegramEditor::editMessageText(
                bot: $bot,
                chatId: $this->chatId,
                messageId: $this->messageId,
                text: __('bot.errors.no_permission', locale: $locale),
            );

            return;
        }

        $device = $inventory->device;
        $optical = null;
        $liveStatus = null;
        $liveReason = null;
        $isLastKnown = false;

        $params = $this->buildOnuParams($inventory);

        try {
            $deviceLimiter->ensureWithinLimit($device);

            $results = $actionService->runMany(
                device: $device,
                requests: [
                    ['action' => ActionKey::OnuOptical, 'params' => $params],
                    ['action' => ActionKey::OnuFind, 'params' => ['query' => $inventory->onu_id]],
                ],
                actor: $user,
                forceFresh: $this->forceFresh,
            );

            $optResult = $results[ActionKey::OnuOptical->value] ?? null;

            if ($optResult !== null) {
                if ($optResult->data instanceof OpticalInfo) {
                    $optical = $optResult->data;
                } elseif (is_array($optResult->data)) {
                    $optical = OpticalInfo::fromArray($optResult->data);
                }

                if ($optical?->status !== null) {
                    $liveStatus = $optical->status;
                }

                if ($optical?->reason !== null && trim($optical->reason) !== '') {
                    $liveReason = trim($optical->reason);
                }
            } else {
                $isLastKnown = true;
            }

            if ($liveStatus === null || $liveReason === null) {
                $findResult = $results[ActionKey::OnuFind->value] ?? null;

                if ($findResult !== null && is_array($findResult->data) && isset($findResult->data[0])) {
                    $first = $findResult->data[0];
                    $onu = $first instanceof Onu ? $first : (is_array($first) ? Onu::fromArray($first) : null);

                    if ($liveStatus === null && $onu?->status !== null) {
                        $liveStatus = $onu->status;
                    }

                    if ($liveReason === null && $onu?->reason !== null && trim($onu->reason) !== '') {
                        $liveReason = trim($onu->reason);
                    }
                }
            }

            if ($liveStatus === null && $optical !== null && $this->hasValidOpticalReading($optical)) {
                $liveStatus = 'Online';
            }

            $effectiveStatus = mb_strtolower(trim((string) ($liveStatus ?? $inventory->status)));
            $isOnline = in_array($effectiveStatus, ['up', 'online', 'normal', 'working', 'activated'], true);
            $isOffline = $effectiveStatus !== '' && (in_array($effectiveStatus, ['down', 'offline', 'los', 'dyinggasp', 'dying_gasp', 'deregistered'], true) || str_contains($effectiveStatus, 'off') || str_contains($effectiveStatus, 'los') || str_contains($effectiveStatus, 'dying'));

            if ($isOffline && $liveReason === null && ! $device->usesWebTransport() && app(DriverResolver::class)->resolve($device)->supports($device, ActionKey::OnuOffline)) {
                try {
                    $offlineResult = $actionService->run(
                        device: $device,
                        action: ActionKey::OnuOffline,
                        params: [],
                        actor: $user,
                        forceFresh: false,
                    );

                    if (is_array($offlineResult->data)) {
                        foreach ($offlineResult->data as $item) {
                            $off = $item instanceof Onu ? $item : (is_array($item) ? Onu::fromArray($item) : null);

                            if ($off !== null && $off->id === $inventory->onu_id && $off->reason !== null && trim($off->reason) !== '') {
                                $liveReason = trim($off->reason);

                                break;
                            }
                        }
                    }
                } catch (Throwable) {
                    // Best-effort offline reason lookup
                }
            }

            if ($optical !== null || $liveStatus !== null) {
                $updates = ['synced_at' => Date::now()];

                if ($optical?->rxPower !== null) {
                    $updates['rx_power'] = $optical->rxPower;
                }

                if ($optical?->txPower !== null) {
                    $updates['tx_power'] = $optical->txPower;
                }

                if ($liveStatus !== null) {
                    $updates['status'] = $liveStatus;
                }

                if ($isOnline) {
                    $updates['reason'] = null;
                    $liveReason = null;
                } elseif ($liveReason !== null) {
                    $updates['reason'] = $liveReason;
                }

                $inventory->update($updates);
            }
        } catch (TelegramRateLimitException $e) {
            SafeTelegramEditor::editMessageText(
                bot: $bot,
                chatId: $this->chatId,
                messageId: $this->messageId,
                text: '⏳ '.$e->getMessage(),
            );

            return;
        } catch (Throwable) {
            $isLastKnown = true;
        }

        $text = $formatter->format(
            inventory: $inventory,
            optical: $optical,
            liveStatus: $liveStatus,
            isLastKnown: $isLastKnown,
            extra: $liveReason !== null ? ['reason' => $liveReason] : [],
            locale: $locale,
        );

        $keyboard = InlineKeyboardMarkup::make()->addRow(
            InlineKeyboardButton::make(
                text: __('bot.buttons.refresh', locale: $locale),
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
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('RunQuickCekOnuJob failed', [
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

    /**
     * @return array<string, string>
     */
    private function buildOnuParams(OnuInventory $inventory): array
    {
        return OnuIdentifier::parse($inventory->onu_id, $inventory->pon_port)->toParams();
    }

    private function hasValidOpticalReading(OpticalInfo $optical): bool
    {
        $validRx = $optical->rxPower !== null && $optical->rxPower >= -40.0 && $optical->rxPower <= 0.0;
        $validTx = $optical->txPower !== null && $optical->txPower >= -40.0 && $optical->txPower <= 10.0;

        return $validRx || $validTx;
    }
}

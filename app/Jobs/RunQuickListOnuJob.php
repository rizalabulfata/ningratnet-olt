<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Formatters\OnuListFormatter;
use App\Telegram\Keyboards\CallbackData;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Throwable;

class RunQuickListOnuJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public readonly int $chatId,
        public readonly int $messageId,
        public readonly int $telegramUserId,
        public readonly int $deviceId,
        public readonly string $port = 'all',
        public readonly int $page = 1,
        public readonly bool $forceFresh = false,
    ) {
        $this->onQueue('telnet');
    }

    public function handle(
        ActionService $actionService,
        TelegramAccessGuard $guard,
        OnuListFormatter $formatter,
        Nutgram $bot,
    ): void {
        $locale = (string) Setting::get('bot.language', 'id');
        $user = TelegramUser::query()->find($this->telegramUserId);
        $device = Device::query()->find($this->deviceId);

        if ($user === null || $device === null) {
            return;
        }

        if (! $guard->accessibleDevices($user)->where('devices.id', $device->id)->exists()) {
            $bot->editMessageText(
                text: __('bot.errors.no_permission', locale: $locale),
                chat_id: $this->chatId,
                message_id: $this->messageId,
            );

            return;
        }

        $inventoryById = OnuInventory::query()
            ->where('device_id', $device->id)
            ->when($this->port !== 'all', fn ($q) => $q->where('pon_port', $this->port))
            ->get()
            ->keyBy('onu_id');

        $items = [];
        $usedInventoryPower = false;

        try {
            $result = $actionService->run($device, ActionKey::OnuList, [], $user, $this->forceFresh);

            if (is_array($result->data)) {
                foreach ($result->data as $entry) {
                    $onu = $entry instanceof Onu ? $entry : (is_array($entry) ? Onu::fromArray($entry) : null);

                    if ($onu === null) {
                        continue;
                    }

                    $ponPort = $onu->ponPort ?? (str_contains($onu->id, ':') ? explode(':', $onu->id, 2)[0] : '');

                    if ($this->port !== 'all' && $ponPort !== $this->port) {
                        continue;
                    }

                    /** @var OnuInventory|null $inv */
                    $inv = $inventoryById->get($onu->id);
                    $rxPower = $onu->rxPower;

                    if ($rxPower === null && $inv?->rx_power !== null) {
                        $rxPower = $inv->rx_power;
                        $usedInventoryPower = true;
                    }

                    $items[] = [
                        'id' => $onu->id,
                        'name' => $onu->name ?? $inv?->name,
                        'status' => $onu->status ?? $inv?->status,
                        'rx_power' => $rxPower,
                    ];
                }
            }
        } catch (ActionNotSupportedException) {
            $bot->editMessageText(
                text: __('bot.errors.unsupported', locale: $locale),
                chat_id: $this->chatId,
                message_id: $this->messageId,
            );

            return;
        } catch (TelnetTimeoutException) {
            $bot->editMessageText(
                text: __('bot.errors.telnet_timeout', locale: $locale),
                chat_id: $this->chatId,
                message_id: $this->messageId,
            );

            return;
        } catch (TelnetConnectionException|CircuitBreakerOpenException) {
            $bot->editMessageText(
                text: __('bot.errors.olt_unreachable', locale: $locale),
                chat_id: $this->chatId,
                message_id: $this->messageId,
            );

            return;
        } catch (Throwable $e) {
            $bot->editMessageText(
                text: $e->getMessage(),
                chat_id: $this->chatId,
                message_id: $this->messageId,
            );

            return;
        }

        if ($items === []) {
            $bot->editMessageText(
                text: __('bot.messages.list_empty', locale: $locale),
                chat_id: $this->chatId,
                message_id: $this->messageId,
            );

            return;
        }

        $pageSize = max(5, (int) Setting::get('bot.list_page_size', 25));
        $totalCount = count($items);
        $offlineCount = count(array_filter($items, static function (array $item): bool {
            $lower = mb_strtolower(trim((string) ($item['status'] ?? '')));

            return in_array($lower, ['down', 'offline', 'los', 'dying_gasp', 'deregistered'], true);
        }));

        $totalPages = max(1, (int) ceil($totalCount / $pageSize));
        $page = max(1, min($this->page, $totalPages));
        $slice = array_slice($items, ($page - 1) * $pageSize, $pageSize);

        $text = $formatter->formatPage(
            oltName: $device->name,
            portLabel: $this->port === 'all' ? 'All' : $this->port,
            items: $slice,
            page: $page,
            pageSize: $pageSize,
            totalCount: $totalCount,
            offlineCount: $offlineCount,
            usedInventoryPower: $usedInventoryPower,
            locale: $locale,
        );

        $row = [];

        if ($page > 1) {
            $row[] = InlineKeyboardButton::make(
                text: __('bot.buttons.prev', locale: $locale),
                callback_data: CallbackData::encode('qlp', (string) $user->id, (string) $device->id, $this->port, (string) ($page - 1), '0'),
            );
        }

        $row[] = InlineKeyboardButton::make(
            text: __('bot.messages.page_label', ['page' => $page, 'pages' => $totalPages], $locale),
            callback_data: 'noop',
        );

        if ($page < $totalPages) {
            $row[] = InlineKeyboardButton::make(
                text: __('bot.buttons.next', locale: $locale),
                callback_data: CallbackData::encode('qlp', (string) $user->id, (string) $device->id, $this->port, (string) ($page + 1), '0'),
            );
        }

        $row[] = InlineKeyboardButton::make(
            text: __('bot.buttons.refresh', locale: $locale),
            callback_data: CallbackData::encode('qlp', (string) $user->id, (string) $device->id, $this->port, (string) $page, '1'),
        );

        $keyboard = InlineKeyboardMarkup::make()->addRow(...$row);

        $bot->editMessageText(
            text: mb_substr($text, 0, 4096),
            chat_id: $this->chatId,
            message_id: $this->messageId,
            reply_markup: $keyboard,
        );
    }
}

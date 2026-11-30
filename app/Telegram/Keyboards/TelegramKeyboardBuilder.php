<?php

namespace App\Telegram\Keyboards;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\DTO\PonPort;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use Illuminate\Support\Collection;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class TelegramKeyboardBuilder
{
    public function __construct(
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
        private readonly DriverResolver $driverResolver = new DriverResolver,
    ) {}

    public function mainMenu(TelegramUser $user): InlineKeyboardMarkup
    {
        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(
                InlineKeyboardButton::make('📡 My Devices (/olts)', callback_data: CallbackData::encode('m', 'olts', '1')),
                InlineKeyboardButton::make('❓ Help', callback_data: CallbackData::encode('m', 'help')),
            );

        return $keyboard;
    }

    /**
     * @param  Collection<int, Device>  $devices
     */
    public function deviceList(Collection $devices, int $page, int $totalPages): InlineKeyboardMarkup
    {
        $keyboard = InlineKeyboardMarkup::make();

        foreach ($devices->chunk(2) as $row) {
            $buttons = $row->map(static fn (Device $device): InlineKeyboardButton => InlineKeyboardButton::make(
                text: ($device->status->value === 'online' ? '🟢 ' : ($device->status->value === 'offline' ? '🔴 ' : '⚪ ')).$device->name,
                callback_data: CallbackData::encode('d', (string) $device->id, 'info'),
            ))->values()->all();

            $keyboard->addRow(...$buttons);
        }

        $navRow = [];
        if ($page > 1) {
            $navRow[] = InlineKeyboardButton::make('◀️ Prev', callback_data: CallbackData::encode('m', 'olts', (string) ($page - 1)));
        }
        if ($page < $totalPages) {
            $navRow[] = InlineKeyboardButton::make('Next ▶️', callback_data: CallbackData::encode('m', 'olts', (string) ($page + 1)));
        }
        if ($navRow !== []) {
            $keyboard->addRow(...$navRow);
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('🏠 Main Menu', callback_data: CallbackData::encode('m', 'main')),
        );

        return $keyboard;
    }

    public function deviceActions(Device $device, TelegramUser $user): InlineKeyboardMarkup
    {
        $keyboard = InlineKeyboardMarkup::make();
        $id = (string) $device->id;
        $driver = $this->driverResolver->resolve($device);

        if ($device->type === DeviceType::Olt) {
            $oltRow = [];

            if ($driver->supports($device, ActionKey::PonList)) {
                $oltRow[] = InlineKeyboardButton::make('🔌 PON Ports', callback_data: CallbackData::encode('d', $id, 'pon', '1'));
            }

            if ($driver->supports($device, ActionKey::OnuOffline)) {
                $oltRow[] = InlineKeyboardButton::make('🔴 Offline ONUs', callback_data: CallbackData::encode('d', $id, 'off', '1'));
            }

            if ($oltRow !== []) {
                $keyboard->addRow(...$oltRow);
            }
        } elseif ($driver->supports($device, ActionKey::PortList)) {
            $keyboard->addRow(
                InlineKeyboardButton::make('🔌 Switch Ports', callback_data: CallbackData::encode('d', $id, 'ports', '1')),
            );
        }

        $actionRow = [];

        if ($driver->supports($device, ActionKey::DeviceAlarms)) {
            $actionRow[] = InlineKeyboardButton::make('🚨 Alarms', callback_data: CallbackData::encode('d', $id, 'alm'));
        }

        $actionRow[] = InlineKeyboardButton::make('🔄 Refresh', callback_data: CallbackData::encode('d', $id, 'ref'));
        $keyboard->addRow(...$actionRow);

        $keyboard->addRow(
            InlineKeyboardButton::make('⬅️ Back to Devices', callback_data: CallbackData::encode('m', 'olts', '1')),
        );

        return $keyboard;
    }

    /**
     * @param  array<int, PonPort>  $ponPorts
     */
    public function ponPortPicker(Device $device, array $ponPorts, int $page = 1, int $perPage = 8): InlineKeyboardMarkup
    {
        $keyboard = InlineKeyboardMarkup::make();
        $totalPages = max(1, (int) ceil(count($ponPorts) / $perPage));
        $page = max(1, min($page, $totalPages));
        $slice = array_slice($ponPorts, ($page - 1) * $perPage, $perPage);

        foreach (array_chunk($slice, 2) as $pair) {
            $buttons = array_map(
                static fn (PonPort $pon): InlineKeyboardButton => InlineKeyboardButton::make(
                    text: "PON {$pon->port}",
                    callback_data: CallbackData::encode('onu', (string) $device->id, $pon->port, '1'),
                ),
                $pair,
            );
            $keyboard->addRow(...$buttons);
        }

        $navRow = [];
        if ($page > 1) {
            $navRow[] = InlineKeyboardButton::make('◀️ Prev', callback_data: CallbackData::encode('d', (string) $device->id, 'pon', (string) ($page - 1)));
        }
        if ($page < $totalPages) {
            $navRow[] = InlineKeyboardButton::make('Next ▶️', callback_data: CallbackData::encode('d', (string) $device->id, 'pon', (string) ($page + 1)));
        }
        if ($navRow !== []) {
            $keyboard->addRow(...$navRow);
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('⬅️ Back', callback_data: CallbackData::encode('d', (string) $device->id, 'info')),
        );

        return $keyboard;
    }

    public function onuPager(Device $device, string $actionCode, int $page, int $totalPages, ?string $extra = null): InlineKeyboardMarkup
    {
        $keyboard = InlineKeyboardMarkup::make();
        $id = (string) $device->id;

        $navRow = [];
        if ($page > 1) {
            $args = $extra !== null ? [$id, $actionCode, $extra, (string) ($page - 1)] : [$id, $actionCode, (string) ($page - 1)];
            $navRow[] = InlineKeyboardButton::make('◀️ Prev', callback_data: CallbackData::encode('pg', ...$args));
        }
        if ($page < $totalPages) {
            $args = $extra !== null ? [$id, $actionCode, $extra, (string) ($page + 1)] : [$id, $actionCode, (string) ($page + 1)];
            $navRow[] = InlineKeyboardButton::make('Next ▶️', callback_data: CallbackData::encode('pg', ...$args));
        }
        if ($navRow !== []) {
            $keyboard->addRow(...$navRow);
        }

        $refreshArgs = $extra !== null ? [$id, $actionCode, $extra, (string) $page, '1'] : [$id, $actionCode, (string) $page, '1'];
        $keyboard->addRow(
            InlineKeyboardButton::make('🔄 Refresh', callback_data: CallbackData::encode('pg', ...$refreshArgs)),
            InlineKeyboardButton::make('⬅️ Back', callback_data: CallbackData::encode('d', $id, 'info')),
        );

        return $keyboard;
    }
}

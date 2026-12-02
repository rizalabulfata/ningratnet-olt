<?php

namespace App\Telegram\Handlers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\OnuIdentifier;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Keyboards\CallbackData;
use Illuminate\Support\Facades\DB;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class OnuCommandHandler
{
    public function __construct(
        private readonly DeviceTargetResolver $devices = new DeviceTargetResolver,
        private readonly BotActionDispatcher $dispatcher = new BotActionDispatcher,
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
    ) {}

    public function onustatus(Nutgram $bot, ?string $args = null): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        $parts = $this->splitArgs($args);

        if ($parts === []) {
            $this->sendGuidedDevicePicker($bot, $user, 'onustatus', 'Select an OLT for ONU status:');

            return;
        }

        $device = $this->devices->findByName($user, $parts[0]);

        if ($device === null) {
            $bot->sendMessage('❌ OLT not found or not in your access scope.');

            return;
        }

        if (! isset($parts[1])) {
            $this->sendPortPicker($bot, $device, editExisting: false);

            return;
        }

        $this->dispatcher->dispatch(
            bot: $bot,
            user: $user,
            device: $device,
            action: ActionKey::OnuList,
            params: ['port' => $parts[1]],
        );
    }

    public function optic(Nutgram $bot, ?string $args = null): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        $parts = $this->splitArgs($args);

        if ($parts === []) {
            $this->sendGuidedDevicePicker($bot, $user, 'optic', 'Select an OLT to check optical power:');

            return;
        }

        $device = $this->devices->findByName($user, $parts[0]);

        if ($device === null) {
            $bot->sendMessage('❌ OLT not found or not in your access scope.');

            return;
        }

        if (! isset($parts[1])) {
            $bot->sendMessage(
                text: "Please specify an ONU ID:\n<code>/optic {$this->e($device->name)} 1/1/1:1</code>",
                parse_mode: 'HTML',
            );

            return;
        }

        $identifier = isset($parts[2])
            ? OnuIdentifier::parse($parts[2], $parts[1])
            : OnuIdentifier::parse($parts[1]);

        $params = $identifier->toParams(legacyOnuIsIndex: false);

        $this->dispatcher->dispatch(
            bot: $bot,
            user: $user,
            device: $device,
            action: ActionKey::OnuOptical,
            params: $params,
        );
    }

    public function handleGuidedCallback(Nutgram $bot, string $command, int $deviceId): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        $device = $this->devices->findById($user, $deviceId);

        if ($device === null) {
            $bot->answerCallbackQuery(text: '⛔ Device not found or access denied.', show_alert: true);

            return;
        }

        $bot->answerCallbackQuery();

        if ($command === 'onustatus') {
            $this->sendPortPicker($bot, $device, editExisting: true);

            return;
        }

        $example = "/optic {$device->name} 1/1/1:1";

        $bot->editMessageText(
            text: "Selected <b>{$this->e($device->name)}</b>.\nRun:\n<code>{$this->e($example)}</code>",
            parse_mode: 'HTML',
        );
    }

    public function handleOnuStatusPortCallback(Nutgram $bot, int $deviceId, string $port): void
    {
        $user = $this->user($bot);

        if ($user === null) {
            return;
        }

        $device = $this->devices->findById($user, $deviceId);

        if ($device === null) {
            $bot->answerCallbackQuery(text: '⛔ Device not found or access denied.', show_alert: true);

            return;
        }

        $this->dispatcher->dispatch(
            bot: $bot,
            user: $user,
            device: $device,
            action: ActionKey::OnuList,
            params: $port === 'all' ? [] : ['port' => $port],
        );
    }

    private function sendPortPicker(Nutgram $bot, Device $device, bool $editExisting): void
    {
        $ports = OnuInventory::query()
            ->where('device_id', $device->id)
            ->whereNull('missing_since')
            ->whereNotNull('pon_port')
            ->select('pon_port', DB::raw('COUNT(*) as total'))
            ->groupBy('pon_port')
            ->orderBy('pon_port')
            ->get();

        $keyboard = InlineKeyboardMarkup::make();

        foreach ($ports as $row) {
            $portName = (string) $row->pon_port;
            $count = (int) $row->total;
            $keyboard->addRow(
                InlineKeyboardButton::make(
                    text: "{$portName} ({$count} ONUs)",
                    callback_data: CallbackData::encode('gup', (string) $device->id, $portName),
                ),
            );
        }

        $keyboard->addRow(
            InlineKeyboardButton::make(
                text: 'All Ports',
                callback_data: CallbackData::encode('gup', (string) $device->id, 'all'),
            ),
        );

        $text = "Selected <b>{$this->e($device->name)}</b>.\nSelect a PON port:";

        if ($editExisting) {
            $bot->editMessageText(
                text: $text,
                parse_mode: 'HTML',
                reply_markup: $keyboard,
            );

            return;
        }

        $bot->sendMessage(
            text: $text,
            parse_mode: 'HTML',
            reply_markup: $keyboard,
        );
    }

    private function sendGuidedDevicePicker(Nutgram $bot, TelegramUser $user, string $command, string $prompt): void
    {
        $devices = $this->guard->accessibleDevices($user)
            ->where('type', DeviceType::Olt->value)
            ->orderBy('name')
            ->limit(10)
            ->get();

        if ($devices->isEmpty()) {
            $bot->sendMessage('<i>No OLTs are assigned to your account.</i>', parse_mode: 'HTML');

            return;
        }

        $keyboard = InlineKeyboardMarkup::make();

        /** @var Device $device */
        foreach ($devices as $device) {
            $keyboard->addRow(
                InlineKeyboardButton::make(
                    text: $device->name,
                    callback_data: CallbackData::encode('gu', $command, (string) $device->id),
                ),
            );
        }

        $bot->sendMessage(text: $prompt, reply_markup: $keyboard);
    }

    /**
     * @return array<int, string>
     */
    private function splitArgs(?string $args): array
    {
        $trimmed = trim((string) $args);

        if ($trimmed === '') {
            return [];
        }

        $parts = preg_split('/\s+/', $trimmed);

        return is_array($parts) ? array_values(array_filter($parts, static fn (string $v): bool => $v !== '')) : [];
    }

    private function user(Nutgram $bot): ?TelegramUser
    {
        $user = $bot->get('telegram_user');

        return $user instanceof TelegramUser ? $user : null;
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

<?php

namespace App\Telegram\Handlers;

use App\Enums\DeviceType;
use App\Jobs\SearchOnuOnDeviceJob;
use App\Models\Device;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use SergiX44\Nutgram\Nutgram;

class OnuSearchHandler
{
    public function __construct(
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
    ) {}

    public function search(Nutgram $bot, ?string $query = null): void
    {
        $user = $bot->get('telegram_user');

        if (! $user instanceof TelegramUser) {
            return;
        }

        $trimmed = trim((string) $query);

        if (preg_match('/^status(?:\s+(.*))?$/i', $trimmed, $statusMatch) === 1) {
            app(OnuCommandHandler::class)->onustatus($bot, isset($statusMatch[1]) ? trim($statusMatch[1]) : null);

            return;
        }

        if ($trimmed === '' || preg_match('/^[A-Za-z0-9\/:._-]+$/', $trimmed) !== 1) {
            $bot->sendMessage('Usage: <code>/onu &lt;sn|mac|name&gt;</code>', parse_mode: 'HTML');

            return;
        }

        $devices = $this->guard->accessibleDevices($user)
            ->where('type', DeviceType::Olt->value)
            ->orderBy('name')
            ->get();

        if ($devices->isEmpty()) {
            $bot->sendMessage('<i>No OLTs are assigned to your account.</i>', parse_mode: 'HTML');

            return;
        }

        $inventoryMatches = $this->searchInventory($devices->pluck('id')->all(), $trimmed);

        if ($inventoryMatches !== []) {
            $lines = ['🔍 <b>ONU Inventory Match:</b> <code>'.htmlspecialchars($trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</code>', ''];

            foreach ($inventoryMatches as $row) {
                $dev = htmlspecialchars((string) $row['device_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $onu = htmlspecialchars((string) $row['onu_id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $sn = htmlspecialchars((string) ($row['sn'] ?? $row['mac'] ?? '-'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $status = htmlspecialchars((string) ($row['status'] ?? '-'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $name = isset($row['name']) && $row['name'] !== ''
                    ? ' — '.htmlspecialchars((string) $row['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    : '';
                $lines[] = "• <b>{$dev}</b> <code>{$onu}</code> ({$sn}) [{$status}]{$name}";
            }

            $bot->sendMessage(text: implode("\n", $lines), parse_mode: 'HTML');

            return;
        }

        $chatId = $bot->chatId();

        if ($chatId === null) {
            return;
        }

        $escaped = htmlspecialchars($trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $message = $bot->sendMessage(
            text: "🔍 Searching for <code>{$escaped}</code> across {$devices->count()} device(s)…",
            parse_mode: 'HTML',
        );

        if ($message === null) {
            return;
        }

        $searchId = Str::uuid()->toString();

        /** @var Device $device */
        foreach ($devices as $device) {
            SearchOnuOnDeviceJob::dispatch(
                searchId: $searchId,
                chatId: (int) $chatId,
                messageId: $message->message_id,
                telegramUserId: $user->id,
                deviceId: $device->id,
                query: $trimmed,
                totalDevices: $devices->count(),
            );
        }
    }

    /**
     * @param  array<int, int>  $deviceIds
     * @return array<int, array<string, mixed>>
     */
    private function searchInventory(array $deviceIds, string $query): array
    {
        if (! Schema::hasTable('onu_inventory')) {
            return [];
        }

        $like = '%'.strtolower($query).'%';

        return DB::table('onu_inventory')
            ->join('devices', 'devices.id', '=', 'onu_inventory.device_id')
            ->whereIn('onu_inventory.device_id', $deviceIds)
            ->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(onu_inventory.sn) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(onu_inventory.mac) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(onu_inventory.name) LIKE ?', [$like]);
            })
            ->select([
                'devices.name as device_name',
                'onu_inventory.onu_id',
                'onu_inventory.sn',
                'onu_inventory.mac',
                'onu_inventory.name',
                'onu_inventory.status',
            ])
            ->limit(25)
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();
    }
}

<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\DTO\Onu;
use App\Models\Device;
use App\Models\TelegramUser;
use App\Services\Telegram\DeviceRateLimiter;
use App\Services\Telegram\TelegramAccessGuard;
use App\Telegram\Support\SafeTelegramEditor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use Throwable;

class SearchOnuOnDeviceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        public readonly string $searchId,
        public readonly int $chatId,
        public readonly int $messageId,
        public readonly int $telegramUserId,
        public readonly int $deviceId,
        public readonly string $query,
        public readonly int $totalDevices,
    ) {
        $this->onQueue('telnet-bulk');
    }

    public function handle(
        ActionService $actionService,
        TelegramAccessGuard $guard,
        DeviceRateLimiter $deviceLimiter,
        Nutgram $bot,
    ): void {
        $user = TelegramUser::query()->find($this->telegramUserId);
        $device = Device::query()->find($this->deviceId);

        if ($user === null || $device === null) {
            return;
        }

        $matches = [];
        $error = null;

        try {
            $guard->authorize($user, $device, ActionKey::OnuFind);
            $deviceLimiter->ensureWithinLimit($device);
            $result = $actionService->run($device, ActionKey::OnuFind, ['query' => $this->query], $user);

            if (is_array($result->data)) {
                foreach ($result->data as $item) {
                    $onu = $item instanceof Onu ? $item : (is_array($item) ? Onu::fromArray($item) : null);

                    if ($onu !== null) {
                        $matches[] = $onu->toArray();
                    }
                }
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        $lock = Cache::lock("tg:onu_search:{$this->searchId}:lock", 10);

        $state = $lock->block(5, function () use ($device, $matches, $error): array {
            $key = "tg:onu_search:{$this->searchId}:state";

            /** @var array{completed: int, devices: array<string, array{matches: array<int, array<string, mixed>>, error: string|null}>} $state */
            $state = Cache::get($key, [
                'completed' => 0,
                'devices' => [],
            ]);

            $state['completed']++;
            $state['devices'][$device->name] = [
                'matches' => $matches,
                'error' => $error,
            ];

            Cache::put($key, $state, 600);

            return $state;
        });

        $this->updateMessage($bot, $state);
    }

    /**
     * @param  array{completed: int, devices: array<string, array{matches: array<int, array<string, mixed>>, error: string|null}>}  $state
     */
    private function updateMessage(Nutgram $bot, array $state): void
    {
        $escapedQuery = htmlspecialchars($this->query, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $lines = [
            "🔍 <b>ONU Search:</b> <code>{$escapedQuery}</code>",
            "<i>Checked {$state['completed']}/{$this->totalDevices} device(s)</i>",
            '',
        ];

        $foundAny = false;

        foreach ($state['devices'] as $deviceName => $info) {
            if ($info['matches'] === []) {
                continue;
            }

            $foundAny = true;
            $lines[] = '📡 <b>'.htmlspecialchars($deviceName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</b>';

            foreach ($info['matches'] as $row) {
                $id = htmlspecialchars((string) ($row['id'] ?? '-'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $sn = htmlspecialchars((string) ($row['sn'] ?? $row['mac'] ?? '-'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $status = htmlspecialchars((string) ($row['status'] ?? '-'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $name = isset($row['name']) ? ' — '.htmlspecialchars((string) $row['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '';
                $lines[] = "• <code>{$id}</code> ({$sn}) [{$status}]{$name}";
            }

            $lines[] = '';
        }

        if (! $foundAny && $state['completed'] >= $this->totalDevices) {
            $lines[] = '<i>No matching ONUs found across accessible devices.</i>';
        }

        SafeTelegramEditor::editMessageText(
            bot: $bot,
            chatId: $this->chatId,
            messageId: $this->messageId,
            text: implode("\n", $lines),
            parseMode: 'HTML',
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('SearchOnuOnDeviceJob failed', [
            'search_id' => $this->searchId,
            'chat_id' => $this->chatId,
            'message_id' => $this->messageId,
            'device_id' => $this->deviceId,
            'error' => $exception?->getMessage(),
        ]);

        SafeTelegramEditor::editMessageText(
            bot: app(Nutgram::class),
            chatId: $this->chatId,
            messageId: $this->messageId,
            text: '❌ ONU search failed due to a timeout or worker error.',
            parseMode: 'HTML',
        );
    }
}

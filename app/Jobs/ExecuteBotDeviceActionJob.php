<?php

namespace App\Jobs;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Domain\Olt\Telnet\Exceptions\TelnetAuthenticationException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetSlotTimeoutException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Models\Device;
use App\Models\TelegramUser;
use App\Services\Telegram\DeviceRateLimiter;
use App\Services\Telegram\TelegramAccessDeniedException;
use App\Services\Telegram\TelegramAccessGuard;
use App\Services\Telegram\TelegramRateLimitException;
use App\Telegram\Formatters\TelegramMessageFormatter;
use App\Telegram\Keyboards\TelegramKeyboardBuilder;
use App\Telegram\Support\SafeTelegramEditor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use Throwable;

class ExecuteBotDeviceActionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function __construct(
        public readonly int $chatId,
        public readonly int $messageId,
        public readonly int $telegramUserId,
        public readonly int $deviceId,
        public readonly string $actionKey,
        public readonly array $params = [],
        public readonly bool $forceFresh = false,
        public readonly bool $withDeviceActionsKeyboard = false,
    ) {
        $this->onQueue('telnet-interactive');
    }

    public function handle(
        ActionService $actionService,
        TelegramAccessGuard $guard,
        DeviceRateLimiter $deviceLimiter,
        TelegramMessageFormatter $formatter,
        TelegramKeyboardBuilder $keyboards,
        Nutgram $bot,
    ): void {
        $user = TelegramUser::query()->find($this->telegramUserId);
        $device = Device::query()->find($this->deviceId);

        if ($user === null || $device === null) {
            SafeTelegramEditor::editMessageText(
                bot: $bot,
                chatId: $this->chatId,
                messageId: $this->messageId,
                text: '❌ Device or Telegram user not found.',
            );

            return;
        }

        $action = ActionKey::from($this->actionKey);
        $deviceName = htmlspecialchars($device->name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        try {
            $guard->authorize($user, $device, $action);
            $deviceLimiter->ensureWithinLimit($device);

            $result = $actionService->run($device, $action, $this->params, $user, $this->forceFresh);
            $formatted = $formatter->format($device, $result);

            $replyMarkup = $this->withDeviceActionsKeyboard
                ? $keyboards->deviceActions($device, $user)
                : null;

            SafeTelegramEditor::editMessageText(
                bot: $bot,
                chatId: $this->chatId,
                messageId: $this->messageId,
                text: $formatted->html,
                parseMode: 'HTML',
                replyMarkup: $replyMarkup,
            );

            if ($formatted->hasDocument() && $formatted->documentContent !== null) {
                $stream = fopen('php://temp', 'r+');

                if (is_resource($stream)) {
                    fwrite($stream, $formatted->documentContent);
                    rewind($stream);

                    $bot->sendDocument(
                        document: InputFile::make($stream, $formatted->documentFilename ?? 'output.txt'),
                        chat_id: $this->chatId,
                    );

                    fclose($stream);
                }
            }
        } catch (TelegramAccessDeniedException $e) {
            $this->editError($bot, '⛔ Access denied: '.$this->e($e->getMessage()));
        } catch (TelegramRateLimitException $e) {
            $this->editError($bot, '⏳ '.$this->e($e->getMessage()));
        } catch (ActionNotSupportedException) {
            $this->editError($bot, "⚠️ Action <code>{$action->value}</code> is not supported on <b>{$deviceName}</b>.");
        } catch (CircuitBreakerOpenException) {
            $this->editError($bot, "🔌 Device <b>{$deviceName}</b> is currently offline (circuit breaker open).");
        } catch (TelnetSlotTimeoutException) {
            $this->editError($bot, "⏳ Device <b>{$deviceName}</b> is busy, please try again shortly.");
        } catch (TelnetTimeoutException) {
            $this->editError($bot, "⏱️ Timed out waiting for response from <b>{$deviceName}</b>.");
        } catch (TelnetAuthenticationException) {
            $this->editError($bot, "🔑 Authentication failed on <b>{$deviceName}</b>.");
        } catch (TelnetConnectionException) {
            $this->editError($bot, "🔌 Unable to reach <b>{$deviceName}</b>.");
        } catch (InvalidArgumentException $e) {
            $this->editError($bot, '⚠️ Invalid input: '.$this->e($e->getMessage()));
        } catch (Throwable) {
            $this->editError($bot, "❌ Failed to execute action on <b>{$deviceName}</b>.");
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('ExecuteBotDeviceActionJob failed', [
            'chat_id' => $this->chatId,
            'message_id' => $this->messageId,
            'device_id' => $this->deviceId,
            'action_key' => $this->actionKey,
            'error' => $exception?->getMessage(),
        ]);

        SafeTelegramEditor::editMessageText(
            bot: app(Nutgram::class),
            chatId: $this->chatId,
            messageId: $this->messageId,
            text: '❌ Failed to execute action on device.',
            parseMode: 'HTML',
        );
    }

    private function editError(Nutgram $bot, string $html): void
    {
        SafeTelegramEditor::editMessageText(
            bot: $bot,
            chatId: $this->chatId,
            messageId: $this->messageId,
            text: $html,
            parseMode: 'HTML',
        );
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

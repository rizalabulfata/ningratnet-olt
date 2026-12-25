<?php

namespace App\Services\Telegram;

use App\Domain\Olt\ActionKey;
use App\Models\Device;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use WeakMap;

class TelegramErrorNotifier
{
    public const string SETTING_ENABLED = 'alerts.enabled';

    public const string SETTING_CHAT_ID = 'alerts.telegram_chat_id';

    public const string SETTING_NOTIFY_EXCEPTIONS = 'alerts.notify_exceptions';

    public const string SETTING_NOTIFY_FAILED_ACTIONS = 'alerts.notify_failed_actions';

    public const string SETTING_COOLDOWN_SECONDS = 'alerts.cooldown_seconds';

    private const int DEFAULT_COOLDOWN_SECONDS = 300;

    private const int MAX_MESSAGE_LENGTH = 4000;

    private static bool $sending = false;

    /** @var WeakMap<Throwable, bool> */
    private WeakMap $reportedExceptions;

    public function __construct(
        private readonly BotTokenResolver $tokenResolver = new BotTokenResolver,
    ) {
        $this->reportedExceptions = new WeakMap;
    }

    public function shouldReportException(Throwable $exception): bool
    {
        if (isset($this->reportedExceptions[$exception])) {
            return false;
        }

        if (
            $exception instanceof ValidationException
            || $exception instanceof AuthenticationException
            || $exception instanceof AuthorizationException
            || $exception instanceof ModelNotFoundException
            || $exception instanceof TokenMismatchException
            || $exception instanceof TelegramAccessDeniedException
            || $exception instanceof TelegramRateLimitException
        ) {
            return false;
        }

        if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500) {
            return false;
        }

        return true;
    }

    public function notifyException(Throwable $exception, ?Request $request = null): bool
    {
        if (self::$sending) {
            return false;
        }

        try {
            if (! $this->isEnabled() || ! $this->settingBool(self::SETTING_NOTIFY_EXCEPTIONS, true)) {
                return false;
            }

            if (! $this->shouldReportException($exception)) {
                return false;
            }

            $chatId = $this->resolveChatId();

            if ($chatId === '') {
                return false;
            }

            $fingerprint = $this->exceptionFingerprint($exception);

            if (! $this->acquireCooldown($fingerprint)) {
                return false;
            }

            $this->reportedExceptions[$exception] = true;

            $html = $this->formatExceptionHtml($exception, $request ?? $this->currentRequest());

            return $this->sendHtml($chatId, $html);
        } catch (Throwable $e) {
            $this->logFailure('Failed to send exception Telegram alert', $e);

            return false;
        }
    }

    public function notifyFailedAction(
        Device $device,
        ActionKey $action,
        string $errorClass,
        string $errorMessage,
        ?Model $actor = null,
        ?int $durationMs = null,
        ?Throwable $exception = null,
    ): bool {
        if (self::$sending) {
            return false;
        }

        try {
            if ($exception !== null) {
                $this->reportedExceptions[$exception] = true;
            }

            if (! $this->isEnabled() || ! $this->settingBool(self::SETTING_NOTIFY_FAILED_ACTIONS, true)) {
                return false;
            }

            $chatId = $this->resolveChatId();

            if ($chatId === '') {
                return false;
            }

            $fingerprint = $this->actionFingerprint($device, $action, $errorClass, $errorMessage);

            if (! $this->acquireCooldown($fingerprint)) {
                return false;
            }

            $html = $this->formatFailedActionHtml(
                device: $device,
                action: $action,
                errorClass: $errorClass,
                errorMessage: $errorMessage,
                actor: $actor,
                durationMs: $durationMs,
            );

            return $this->sendHtml($chatId, $html);
        } catch (Throwable $e) {
            $this->logFailure('Failed to send OLT action failure Telegram alert', $e);

            return false;
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function sendTestAlert(?string $chatId = null, ?User $actor = null): array
    {
        $resolvedChatId = trim((string) ($chatId !== null && trim($chatId) !== '' ? $chatId : $this->resolveChatId()));

        if ($resolvedChatId === '') {
            return [
                'ok' => false,
                'message' => 'Telegram chat or channel ID is not configured.',
            ];
        }

        $token = $this->tokenResolver->resolveToken();

        if ($token === null || $token === '') {
            return [
                'ok' => false,
                'message' => 'Telegram bot token is not configured.',
            ];
        }

        $appName = (string) config('app.name', 'Ningrat OLT');
        $env = (string) config('app.env', 'production');
        $actorLabel = $actor !== null ? "{$actor->name} ({$actor->email})" : 'System';
        $timestamp = Date::now()->toDateTimeString();

        $html = implode("\n", [
            '✅ <b>Telegram Alerts Test</b>',
            "App: <code>{$this->e($appName)}</code> (<code>{$this->e($env)}</code>)",
            "Triggered by: <code>{$this->e($actorLabel)}</code>",
            "Time: <code>{$this->e($timestamp)}</code>",
            '',
            'Error and failed OLT action notifications are ready to deliver to this chat.',
        ]);

        try {
            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $resolvedChatId,
                'text' => $html,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

            $body = $response->json();

            if ($response->successful() && (bool) ($body['ok'] ?? false)) {
                return [
                    'ok' => true,
                    'message' => 'Test alert delivered to Telegram.',
                ];
            }

            $description = is_array($body) && isset($body['description'])
                ? (string) $body['description']
                : "HTTP {$response->status()}";

            return [
                'ok' => false,
                'message' => $this->redact($description),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => $this->redact($e->getMessage()),
            ];
        }
    }

    public function redact(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $redacted = $text;

        $token = $this->tokenResolver->resolveToken();
        if ($token !== null && $token !== '') {
            $redacted = str_replace($token, '[REDACTED_TOKEN]', $redacted);
        }

        $appKey = config('app.key');
        if (is_string($appKey) && $appKey !== '') {
            $redacted = str_replace($appKey, '[REDACTED_KEY]', $redacted);
        }

        // Telegram Bot API tokens (e.g. 123456789:ABCdefGHIjklMNOpqrsTUVwxyz123456789)
        $redacted = (string) preg_replace(
            '/\b\d{6,15}:[A-Za-z0-9_-]{20,}\b/',
            '[REDACTED_TOKEN]',
            $redacted,
        );

        // Authorization / Bearer / Basic headers
        $redacted = (string) preg_replace(
            '/(Authorization\s*[:=]\s*(?:Bearer|Basic|Token)\s+)[^\s\'",;]+/i',
            '$1[REDACTED]',
            $redacted,
        );

        // Credentials embedded in URLs (scheme://user:pass@host)
        $redacted = (string) preg_replace(
            '#((?:https?|telnet|ssh|mysql|pgsql|redis|amqp)://[^:/@\s]+:)[^@\s]+@#i',
            '$1[REDACTED]@',
            $redacted,
        );

        // Key-value secrets in text, JSON, query strings, or stack traces
        $redacted = (string) preg_replace(
            '/(["\']?(?:password|passwd|pwd|secret|token|api[_-]?key|access[_-]?key|private[_-]?key|webhook[_-]?secret|bot[_-]?token|telnet[_-]?password|enable[_-]?password|auth[_-]?token|cookie|session[_-]?id)["\']?\s*(?:[:=]|=>)\s*)(["\']?)([^"\'\s,&;}\]]+)\2/i',
            '$1$2[REDACTED]$2',
            $redacted,
        );

        return $redacted;
    }

    public function formatExceptionHtml(Throwable $exception, ?Request $request = null): string
    {
        $appName = (string) config('app.name', 'Ningrat OLT');
        $env = (string) config('app.env', 'production');
        $class = get_class($exception);
        $message = $this->truncatePlain($this->redact($exception->getMessage() ?: '(no message)'), 500);
        $location = $this->relativePath($exception->getFile()).':'.$exception->getLine();
        $timestamp = Date::now()->toDateTimeString();

        $lines = [
            '🚨 <b>Application Exception</b>',
            "App: <code>{$this->e($appName)}</code> (<code>{$this->e($env)}</code>)",
            "Exception: <code>{$this->e($class)}</code>",
            "Message: <code>{$this->e($message)}</code>",
            "Location: <code>{$this->e($location)}</code>",
        ];

        if ($request !== null) {
            $url = $this->truncatePlain($this->redact($request->fullUrl()), 300);
            $lines[] = "Request: <code>{$this->e($request->method())} {$this->e($url)}</code>";

            $user = $request->user();
            if ($user instanceof Model) {
                $lines[] = "Actor: <code>{$this->e($this->formatActor($user))}</code>";
            }
        } elseif (app()->runningInConsole()) {
            $argv = $_SERVER['argv'] ?? [];
            $command = is_array($argv) ? implode(' ', array_map('strval', $argv)) : 'artisan';
            $lines[] = "Console: <code>{$this->e($this->truncatePlain($this->redact($command), 250))}</code>";
        }

        $lines[] = "Time: <code>{$this->e($timestamp)}</code>";

        $header = implode("\n", $lines);
        $trace = $this->redact($this->compactTrace($exception));

        if ($trace === '') {
            return $header;
        }

        $prefix = "\n\n<b>Trace:</b>\n<pre>";
        $suffix = '</pre>';
        $remainingBudget = self::MAX_MESSAGE_LENGTH - mb_strlen($header) - mb_strlen($prefix) - mb_strlen($suffix);

        if ($remainingBudget < 80) {
            return $header;
        }

        $escapedTrace = $this->truncateEscapedHtml($this->e($trace), $remainingBudget);

        return $header.$prefix.$escapedTrace.$suffix;
    }

    public function formatFailedActionHtml(
        Device $device,
        ActionKey $action,
        string $errorClass,
        string $errorMessage,
        ?Model $actor = null,
        ?int $durationMs = null,
    ): string {
        $appName = (string) config('app.name', 'Ningrat OLT');
        $env = (string) config('app.env', 'production');
        $message = $this->truncatePlain($this->redact($errorMessage ?: '(no error message)'), 1000);
        $actorLabel = $this->formatActor($actor);
        $timestamp = Date::now()->toDateTimeString();

        $lines = [
            '⚠️ <b>OLT Action Failed</b>',
            "App: <code>{$this->e($appName)}</code> (<code>{$this->e($env)}</code>)",
            "Device: <b>{$this->e($device->name)}</b> (<code>{$this->e((string) $device->host)}</code>)",
            "Action: <code>{$this->e($action->value)}</code>",
            "Error: <code>{$this->e($errorClass)}</code>",
            "Message: <code>{$this->e($message)}</code>",
            "Actor: <code>{$this->e($actorLabel)}</code>",
        ];

        if ($durationMs !== null) {
            $lines[] = "Duration: <code>{$durationMs}ms</code>";
        }

        $lines[] = "Time: <code>{$this->e($timestamp)}</code>";

        return implode("\n", $lines);
    }

    private function sendHtml(string $chatId, string $html): bool
    {
        $token = $this->tokenResolver->resolveToken();

        if ($token === null || $token === '') {
            return false;
        }

        self::$sending = true;

        try {
            $response = Http::timeout(5)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $html,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

            if (! $response->successful()) {
                Log::warning('Telegram alert API returned non-success response', [
                    'status' => $response->status(),
                    'chat_id' => $chatId,
                ]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            $this->logFailure('Telegram alert HTTP request failed', $e);

            return false;
        } finally {
            self::$sending = false;
        }
    }

    private function isEnabled(): bool
    {
        return $this->settingBool(self::SETTING_ENABLED, false);
    }

    private function resolveChatId(): string
    {
        return trim((string) Setting::get(self::SETTING_CHAT_ID, ''));
    }

    private function settingBool(string $key, bool $default): bool
    {
        return (bool) Setting::get($key, $default);
    }

    private function cooldownSeconds(): int
    {
        return max(0, (int) Setting::get(self::SETTING_COOLDOWN_SECONDS, self::DEFAULT_COOLDOWN_SECONDS));
    }

    private function acquireCooldown(string $fingerprint): bool
    {
        $cooldown = $this->cooldownSeconds();

        if ($cooldown <= 0) {
            return true;
        }

        return Cache::add("telegram_alerts:dedup:{$fingerprint}", true, $cooldown);
    }

    private function exceptionFingerprint(Throwable $exception): string
    {
        return sha1(implode('|', [
            'exception',
            get_class($exception),
            $exception->getFile(),
            (string) $exception->getLine(),
            mb_substr($exception->getMessage(), 0, 200),
        ]));
    }

    private function actionFingerprint(
        Device $device,
        ActionKey $action,
        string $errorClass,
        string $errorMessage,
    ): string {
        return sha1(implode('|', [
            'action',
            (string) $device->id,
            $action->value,
            $errorClass,
            mb_substr($errorMessage, 0, 200),
        ]));
    }

    private function compactTrace(Throwable $exception): string
    {
        $frames = array_slice($exception->getTrace(), 0, 12);
        $lines = [];

        foreach ($frames as $index => $frame) {
            $file = isset($frame['file']) ? $this->relativePath((string) $frame['file']) : '[internal]';
            $line = isset($frame['line']) ? ':'.$frame['line'] : '';
            $class = isset($frame['class']) ? $frame['class'].($frame['type'] ?? '::') : '';
            $function = $frame['function'];

            $lines[] = "#{$index} {$file}{$line} {$class}{$function}()";
        }

        return implode("\n", $lines);
    }

    private function relativePath(string $path): string
    {
        $basePath = base_path().DIRECTORY_SEPARATOR;

        if (str_starts_with($path, $basePath)) {
            return substr($path, strlen($basePath));
        }

        return $path;
    }

    private function formatActor(?Model $actor): string
    {
        if ($actor instanceof User) {
            return "User: {$actor->name} ({$actor->email})";
        }

        if ($actor instanceof TelegramUser) {
            $handle = $actor->username ? "@{$actor->username}" : (string) $actor->telegram_id;

            return "Telegram: {$actor->name} ({$handle})";
        }

        if ($actor !== null) {
            return class_basename($actor).' #'.$actor->getKey();
        }

        return 'System';
    }

    private function currentRequest(): ?Request
    {
        if (app()->runningInConsole() || ! app()->bound('request')) {
            return null;
        }

        return app('request');
    }

    private function truncatePlain(string $value, int $maxLength): string
    {
        if (mb_strlen($value) <= $maxLength) {
            return $value;
        }

        return mb_substr($value, 0, max(1, $maxLength - 3)).'...';
    }

    private function truncateEscapedHtml(string $escaped, int $maxLength): string
    {
        if (mb_strlen($escaped) <= $maxLength) {
            return $escaped;
        }

        $truncated = mb_substr($escaped, 0, max(1, $maxLength - 14));
        // Avoid cutting in the middle of an HTML entity like &amp; or &#039;
        $truncated = (string) preg_replace('/&[a-zA-Z0-9#]*$/', '', $truncated);

        return $truncated."\n... (truncated)";
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function logFailure(string $context, Throwable $e): void
    {
        try {
            Log::warning($context, ['error' => $e->getMessage()]);
        } catch (Throwable) {
            // Never allow logging failures to propagate out of the alert notifier.
        }
    }
}

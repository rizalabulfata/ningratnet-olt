<?php

use App\Telegram\Handlers\CekOnuHandler;
use App\Telegram\Handlers\ListOnuHandler;
use App\Telegram\Handlers\OltCommandHandler;
use App\Telegram\Handlers\OnuCommandHandler;
use App\Telegram\Handlers\OnuSearchHandler;
use App\Telegram\Handlers\RestartOnuHandler;
use App\Telegram\Handlers\StartHelpOltsHandler;
use App\Telegram\Handlers\WriteCommandHandler;
use App\Telegram\Keyboards\CallbackData;
use App\Telegram\Middleware\AuthenticateTelegramUser;
use App\Telegram\Middleware\AuthorizeTelegramCommand;
use App\Telegram\Middleware\RateLimitTelegramUser;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;

/** @var Nutgram $bot */
$bot->onException(function (Nutgram $bot, Throwable $exception): void {
    Log::error('Telegram bot exception', [
        'message' => $exception->getMessage(),
        'exception' => $exception::class,
        'telegram_user_id' => $bot->user()?->id,
    ]);

    if ($bot->callbackQuery() !== null) {
        $bot->answerCallbackQuery(text: '❌ An unexpected error occurred. Please try again.', show_alert: true);

        return;
    }

    $bot->sendMessage('❌ An unexpected error occurred. Please try again later.');
});

$bot->middleware(AuthenticateTelegramUser::class);
$bot->middleware(AuthorizeTelegramCommand::class);
$bot->middleware(RateLimitTelegramUser::class);

$bot->onCommand('start', [StartHelpOltsHandler::class, 'start']);
$bot->onCommand('help', [StartHelpOltsHandler::class, 'help']);
$bot->onCommand('olts', [StartHelpOltsHandler::class, 'olts']);
$bot->onCommand('olt {name}', [OltCommandHandler::class, 'olt']);
$bot->onCommand('olt', [OltCommandHandler::class, 'olt']);
$bot->onCommand('offline {name}', [OltCommandHandler::class, 'offline']);
$bot->onCommand('offline', [OltCommandHandler::class, 'offline']);
$bot->onCommand('onustatus {args}', [OnuCommandHandler::class, 'onustatus']);
$bot->onCommand('onustatus', [OnuCommandHandler::class, 'onustatus']);
$bot->onCommand('optic {args}', [OnuCommandHandler::class, 'optic']);
$bot->onCommand('optic', [OnuCommandHandler::class, 'optic']);
$bot->onCommand('ports {name}', [OltCommandHandler::class, 'ports']);
$bot->onCommand('ports', [OltCommandHandler::class, 'ports']);
$bot->onCommand('alarms {name}', [OltCommandHandler::class, 'alarms']);
$bot->onCommand('alarms', [OltCommandHandler::class, 'alarms']);
$bot->onCommand('onu {query}', [OnuSearchHandler::class, 'search']);
$bot->onCommand('onu', [OnuSearchHandler::class, 'search']);
$bot->onCommand('reboot {args}', [WriteCommandHandler::class, 'reboot']);
$bot->onCommand('reboot', [WriteCommandHandler::class, 'reboot']);
$bot->onCommand('raw {args}', [WriteCommandHandler::class, 'raw']);
$bot->onCommand('raw', [WriteCommandHandler::class, 'raw']);
$bot->onCommand('cek {args}', [CekOnuHandler::class, 'handle']);
$bot->onCommand('cek', [CekOnuHandler::class, 'handle']);
$bot->onCommand('restart {args}', [RestartOnuHandler::class, 'handle']);
$bot->onCommand('restart', [RestartOnuHandler::class, 'handle']);
$bot->onCommand('list {args}', [ListOnuHandler::class, 'handle']);
$bot->onCommand('list', [ListOnuHandler::class, 'handle']);

$bot->onCallbackQueryData('m:main', [StartHelpOltsHandler::class, 'start']);
$bot->onCallbackQueryData('m:help', [StartHelpOltsHandler::class, 'help']);
$bot->onCallbackQueryData('m:olts:{page}', function (Nutgram $bot, string $page): void {
    app(StartHelpOltsHandler::class)->olts($bot, (int) $page);
});
$bot->onCallbackQueryData('d:{deviceId}:{code}', function (Nutgram $bot, string $deviceId, string $code): void {
    app(OltCommandHandler::class)->handleCallback($bot, (int) $deviceId, $code);
});
$bot->onCallbackQueryData('d:{deviceId}:{code}:{arg}', function (Nutgram $bot, string $deviceId, string $code, string $arg): void {
    app(OltCommandHandler::class)->handleCallback($bot, (int) $deviceId, $code, $arg);
});
$bot->onCallbackQueryData('gu:{command}:{deviceId}', function (Nutgram $bot, string $command, string $deviceId): void {
    app(OnuCommandHandler::class)->handleGuidedCallback($bot, $command, (int) $deviceId);
});
$bot->onCallbackQueryData('gup:{deviceId}:{port}', function (Nutgram $bot, string $deviceId, string $port): void {
    app(OnuCommandHandler::class)->handleOnuStatusPortCallback($bot, (int) $deviceId, $port);
});
$bot->onCallbackQueryData('rb:cancel', function (Nutgram $bot): void {
    app(WriteCommandHandler::class)->handleRebootCallback($bot, 'cancel');
});
$bot->onCallbackQueryData('rb:go:{deviceId}:{port}:{onu}', function (Nutgram $bot, string $deviceId, string $port, string $onu): void {
    app(WriteCommandHandler::class)->handleRebootCallback($bot, 'go', $deviceId, $port, $onu);
});
$bot->onCallbackQueryData('qc:{ownerId}:{inventoryId}', function (Nutgram $bot, string $ownerId, string $inventoryId): void {
    app(CekOnuHandler::class)->handleCandidateCallback($bot, (int) $ownerId, (int) $inventoryId, false);
});
$bot->onCallbackQueryData('qcr:{ownerId}:{inventoryId}', function (Nutgram $bot, string $ownerId, string $inventoryId): void {
    app(CekOnuHandler::class)->handleCandidateCallback($bot, (int) $ownerId, (int) $inventoryId, true);
});
$bot->onCallbackQueryData('qr:{ownerId}:{inventoryId}', function (Nutgram $bot, string $ownerId, string $inventoryId): void {
    app(RestartOnuHandler::class)->handleCandidateCallback($bot, (int) $ownerId, (int) $inventoryId);
});
$bot->onCallbackQueryData('qrb:{action}:{token}', function (Nutgram $bot, string $action, string $token): void {
    app(RestartOnuHandler::class)->handleConfirmCallback($bot, $action, $token);
});
$bot->onCallbackQueryData('qlo:{ownerId}:{deviceId}', function (Nutgram $bot, string $ownerId, string $deviceId): void {
    app(ListOnuHandler::class)->handleOltCallback($bot, (int) $ownerId, (int) $deviceId);
});
$bot->onCallbackQueryData('qlp:{ownerId}:{deviceId}:{port}:{page}:{fresh}', function (Nutgram $bot, string $ownerId, string $deviceId, string $port, string $page, string $fresh): void {
    app(ListOnuHandler::class)->handlePageCallback($bot, (int) $ownerId, (int) $deviceId, $port, (int) $page, $fresh === '1');
});
$bot->onCallbackQueryData('noop', function (Nutgram $bot): void {
    $bot->answerCallbackQuery();
});
$bot->onCallbackQueryData('t:{token}:{sig}', function (Nutgram $bot): void {
    $raw = (string) $bot->callbackQuery()?->data;
    $decoded = CallbackData::decode($raw);

    if ($decoded === null) {
        $bot->answerCallbackQuery(text: 'This button has expired. Please run the command again.', show_alert: true);

        return;
    }

    if ($decoded['prefix'] === 'rb' && ($decoded['parts'][0] ?? '') === 'go') {
        app(WriteCommandHandler::class)->handleRebootCallback(
            $bot,
            'go',
            $decoded['parts'][1] ?? null,
            $decoded['parts'][2] ?? null,
            $decoded['parts'][3] ?? null,
        );
    }
});

<?php

use App\Telegram\Handlers\OltCommandHandler;
use App\Telegram\Handlers\StartHelpOltsHandler;
use App\Telegram\Middleware\AuthenticateTelegramUser;
use App\Telegram\Middleware\RateLimitTelegramUser;
use SergiX44\Nutgram\Nutgram;

/** @var Nutgram $bot */
$bot->middleware(AuthenticateTelegramUser::class);
$bot->middleware(RateLimitTelegramUser::class);

$bot->onCommand('start', [StartHelpOltsHandler::class, 'start']);
$bot->onCommand('help', [StartHelpOltsHandler::class, 'help']);
$bot->onCommand('olts', [StartHelpOltsHandler::class, 'olts']);
$bot->onCommand('olt {name}', [OltCommandHandler::class, 'olt']);
$bot->onCommand('olt', [OltCommandHandler::class, 'olt']);
$bot->onCommand('offline {name}', [OltCommandHandler::class, 'offline']);
$bot->onCommand('offline', [OltCommandHandler::class, 'offline']);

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

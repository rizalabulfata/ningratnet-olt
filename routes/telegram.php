<?php

use App\Telegram\Handlers\OltCommandHandler;
use App\Telegram\Handlers\OnuCommandHandler;
use App\Telegram\Handlers\OnuSearchHandler;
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

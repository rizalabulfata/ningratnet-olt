<?php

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

$bot->onCallbackQueryData('m:main', [StartHelpOltsHandler::class, 'start']);
$bot->onCallbackQueryData('m:help', [StartHelpOltsHandler::class, 'help']);
$bot->onCallbackQueryData('m:olts:{page}', function (Nutgram $bot, string $page): void {
    app(StartHelpOltsHandler::class)->olts($bot, (int) $page);
});

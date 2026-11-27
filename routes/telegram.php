<?php

use App\Telegram\Middleware\AuthenticateTelegramUser;
use App\Telegram\Middleware\RateLimitTelegramUser;
use SergiX44\Nutgram\Nutgram;

/** @var Nutgram $bot */
$bot->middleware(AuthenticateTelegramUser::class);
$bot->middleware(RateLimitTelegramUser::class);

$bot->onCommand('start', function (Nutgram $bot): void {
    $bot->sendMessage('Welcome to Ningrat OLT Bot! Use /help to see available commands.');
});

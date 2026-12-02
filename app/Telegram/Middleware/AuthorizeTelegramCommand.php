<?php

namespace App\Telegram\Middleware;

use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use SergiX44\Nutgram\Nutgram;

class AuthorizeTelegramCommand
{
    public function __construct(
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
    ) {}

    public function __invoke(Nutgram $bot, mixed $next): void
    {
        $user = $bot->get('telegram_user');
        $text = trim((string) $bot->message()?->text);

        if ($user instanceof TelegramUser && str_starts_with($text, '/')) {
            $firstToken = explode(' ', $text, 2)[0];
            $command = strtolower(ltrim(explode('@', $firstToken, 2)[0], '/'));

            if ($command !== '' && ! $this->guard->canRunCommand($user, $command)) {
                $bot->sendMessage("⛔ Anda tidak memiliki izin untuk perintah /{$command}.");

                return;
            }
        }

        $next($bot);
    }
}

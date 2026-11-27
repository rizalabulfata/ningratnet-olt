<?php

namespace App\Telegram\Middleware;

use App\Models\Setting;
use Illuminate\Support\Facades\RateLimiter;
use SergiX44\Nutgram\Nutgram;

class RateLimitTelegramUser
{
    public function __invoke(Nutgram $bot, mixed $next): void
    {
        $from = $bot->user();

        if ($from === null) {
            $next($bot);

            return;
        }

        $limit = max(1, (int) Setting::get('bot.rate_limit_per_user', 20));
        $key = "tg:user:{$from->id}";

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $seconds = max(1, RateLimiter::availableIn($key));
            $message = "You are sending commands too quickly. Please wait {$seconds}s and try again.";

            if ($bot->callbackQuery() !== null) {
                $bot->answerCallbackQuery(text: $message, show_alert: true);

                return;
            }

            $bot->sendMessage($message);

            return;
        }

        RateLimiter::hit($key, 60);

        $next($bot);
    }
}

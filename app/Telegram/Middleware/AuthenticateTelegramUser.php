<?php

namespace App\Telegram\Middleware;

use App\Enums\TelegramUserRole;
use App\Enums\TelegramUserStatus;
use App\Models\Setting;
use App\Models\TelegramUser;
use Illuminate\Support\Facades\Date;
use SergiX44\Nutgram\Nutgram;

class AuthenticateTelegramUser
{
    public function __invoke(Nutgram $bot, mixed $next): void
    {
        $from = $bot->user();

        if ($from === null) {
            return;
        }

        $displayName = trim("{$from->first_name} {$from->last_name}");

        if ($displayName === '') {
            $displayName = $from->username ?? "User {$from->id}";
        }

        $user = TelegramUser::query()->firstOrCreate(
            ['telegram_id' => $from->id],
            [
                'username' => $from->username,
                'name' => $displayName,
                'status' => TelegramUserStatus::Pending,
                'role' => TelegramUserRole::Viewer,
                'last_seen_at' => Date::now(),
            ],
        );

        if (! $user->wasRecentlyCreated) {
            $user->forceFill([
                'username' => $from->username,
                'name' => $displayName,
                'last_seen_at' => Date::now(),
            ])->save();
        }

        $bot->set('telegram_user', $user);

        if ($user->isBlocked()) {
            $this->reply($bot, 'Access denied.');

            return;
        }

        if ($user->isPending()) {
            $customWelcome = Setting::get('bot.welcome_message');
            $prefix = is_string($customWelcome) && $customWelcome !== ''
                ? $customWelcome."\n\n"
                : '';

            $this->reply(
                $bot,
                "{$prefix}Your account is awaiting admin approval.\nTelegram ID: <code>{$user->telegram_id}</code>",
            );

            return;
        }

        if ((bool) Setting::get('bot.maintenance_mode', false) && $user->role !== TelegramUserRole::Admin) {
            $this->reply($bot, '🔧 Bot is currently in maintenance mode. Please try again later.');

            return;
        }

        $next($bot);
    }

    private function reply(Nutgram $bot, string $text): void
    {
        if ($bot->callbackQuery() !== null) {
            $bot->answerCallbackQuery(text: strip_tags($text), show_alert: true);

            return;
        }

        $bot->sendMessage(text: $text, parse_mode: 'HTML');
    }
}

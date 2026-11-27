<?php

namespace App\Services\Telegram;

use App\Models\Setting;
use Illuminate\Support\Str;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\WebhookInfo;

class TelegramWebhookManager
{
    public function __construct(
        private readonly Nutgram $bot,
        private readonly BotTokenResolver $tokenResolver,
        private readonly TelegramCommandRegistry $commandRegistry,
    ) {}

    public function setWebhook(string $url, ?string $secret = null): bool
    {
        $resolvedSecret = $secret ?? $this->tokenResolver->resolveWebhookSecret();

        if ($resolvedSecret === null || $resolvedSecret === '') {
            $resolvedSecret = Str::random(40);
            Setting::set('bot.webhook_secret', $resolvedSecret, encrypted: true);
        }

        $result = (bool) $this->bot->setWebhook(
            url: $url,
            secret_token: $resolvedSecret,
        );

        if ($result) {
            $this->commandRegistry->sync($this->bot);
        }

        return $result;
    }

    public function status(): ?WebhookInfo
    {
        return $this->bot->getWebhookInfo();
    }

    public function removeWebhook(bool $dropPendingUpdates = false): bool
    {
        return (bool) $this->bot->deleteWebhook(drop_pending_updates: $dropPendingUpdates);
    }
}

<?php

use App\Models\Device;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\DeviceRateLimiter;
use App\Services\Telegram\TelegramRateLimitException;
use App\Telegram\Middleware\AuthenticateTelegramUser;
use App\Telegram\Middleware\RateLimitTelegramUser;
use Illuminate\Support\Facades\Date;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

test('RateLimitTelegramUser blocks when limit reached and resets after window', function () {
    Setting::set('bot.rate_limit_per_user', 2);
    TelegramUser::factory()->active()->create(['telegram_id' => 777001]);

    Date::setTestNow('2026-11-27 12:00:00');

    $makeUpdate = static function (Nutgram $bot): Update {
        $payload = json_decode(json_encode([
            'update_id' => 6001,
            'message' => [
                'message_id' => 11,
                'date' => time(),
                'chat' => ['id' => 777001, 'type' => 'private'],
                'from' => ['id' => 777001, 'is_bot' => false, 'first_name' => 'Rate'],
                'text' => '/ping',
            ],
        ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

        return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
    };

    $bot = Nutgram::fake();
    $bot->middleware(AuthenticateTelegramUser::class);
    $bot->middleware(RateLimitTelegramUser::class);
    $bot->onCommand('ping', fn (Nutgram $b) => $b->sendMessage('pong'));

    $bot->hearUpdate($makeUpdate($bot))->reply();
    $bot->assertReplyText('pong', 0);

    $bot->hearUpdate($makeUpdate($bot))->reply();
    $bot->assertReplyText('pong', 0);

    // 3rd request within window is blocked
    $bot->hearUpdate($makeUpdate($bot))->reply();
    $bot->assertReplyText('You are sending commands too quickly. Please wait 60s and try again.', 0);

    // Advance past 60s window
    Date::setTestNow('2026-11-27 12:01:05');

    $bot->hearUpdate($makeUpdate($bot))->reply();
    $bot->assertReplyText('pong', 0);
});

test('DeviceRateLimiter blocks when per-device limit reached and resets after window', function () {
    Setting::set('bot.rate_limit_per_device', 2);
    $device = Device::factory()->create(['name' => 'OLT-RATE-1']);
    $limiter = new DeviceRateLimiter;

    Date::setTestNow('2026-11-27 12:00:00');

    $limiter->ensureWithinLimit($device);
    $limiter->ensureWithinLimit($device);

    expect(fn () => $limiter->ensureWithinLimit($device))
        ->toThrow(TelegramRateLimitException::class);

    Date::setTestNow('2026-11-27 12:01:05');

    $limiter->ensureWithinLimit($device);
    expect(true)->toBeTrue();
});

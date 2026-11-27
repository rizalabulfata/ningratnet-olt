<?php

use App\Enums\TelegramUserRole;
use App\Enums\TelegramUserStatus;
use App\Models\TelegramUser;
use App\Telegram\Middleware\AuthenticateTelegramUser;
use Illuminate\Support\Facades\Date;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

function fakeTelegramUpdate(Nutgram $bot, int $userId, string $text = '/start', string $username = 'tech1', string $firstName = 'Tech'): Update
{
    $payload = json_decode(json_encode([
        'update_id' => 5001,
        'message' => [
            'message_id' => 10,
            'date' => time(),
            'chat' => [
                'id' => $userId,
                'type' => 'private',
                'first_name' => $firstName,
                'username' => $username,
            ],
            'from' => [
                'id' => $userId,
                'is_bot' => false,
                'first_name' => $firstName,
                'username' => $username,
            ],
            'text' => $text,
        ],
    ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
}

test('new user /start creates pending telegram_user and sends awaiting approval', function () {
    $bot = Nutgram::fake();
    $bot->middleware(AuthenticateTelegramUser::class);
    $bot->onCommand('start', fn (Nutgram $b) => $b->sendMessage('ACTIVE_OK'));

    $bot->hearUpdate(fakeTelegramUpdate($bot, 900001))->reply();

    $user = TelegramUser::query()->where('telegram_id', 900001)->first();

    expect($user)->not->toBeNull()
        ->and($user->status)->toBe(TelegramUserStatus::Pending)
        ->and($user->role)->toBe(TelegramUserRole::Viewer)
        ->and($user->last_seen_at)->not->toBeNull();

    $bot->assertReplyText("Your account is awaiting admin approval.\nTelegram ID: <code>900001</code>");
});

test('existing pending user sees awaiting approval and updates last_seen_at', function () {
    Date::setTestNow('2026-11-27 10:00:00');
    $user = TelegramUser::factory()->pending()->create([
        'telegram_id' => 900002,
        'last_seen_at' => Date::now()->subHour(),
    ]);

    $bot = Nutgram::fake();
    $bot->middleware(AuthenticateTelegramUser::class);
    $bot->onCommand('start', fn (Nutgram $b) => $b->sendMessage('ACTIVE_OK'));

    $bot->hearUpdate(fakeTelegramUpdate($bot, 900002))->reply();

    expect($user->fresh()->last_seen_at->toDateTimeString())->toBe('2026-11-27 10:00:00');
    $bot->assertReplyText("Your account is awaiting admin approval.\nTelegram ID: <code>900002</code>");
});

test('blocked user receives generic denial and cannot reach handlers', function () {
    $user = TelegramUser::factory()->blocked()->create(['telegram_id' => 900003]);

    $bot = Nutgram::fake();
    $bot->middleware(AuthenticateTelegramUser::class);
    $bot->onCommand('start', fn (Nutgram $b) => $b->sendMessage('ACTIVE_OK'));

    $bot->hearUpdate(fakeTelegramUpdate($bot, 900003))->reply();

    $bot->assertReplyText('Access denied.');
});

test('active user passes middleware, updates last_seen_at, and reaches handler', function () {
    Date::setTestNow('2026-11-27 11:00:00');
    $user = TelegramUser::factory()->active()->create([
        'telegram_id' => 900004,
        'last_seen_at' => Date::now()->subDays(2),
    ]);

    $bot = Nutgram::fake();
    $bot->middleware(AuthenticateTelegramUser::class);
    $bot->onCommand('start', fn (Nutgram $b) => $b->sendMessage('ACTIVE_OK'));

    $bot->hearUpdate(fakeTelegramUpdate($bot, 900004))->reply();

    expect($user->fresh()->last_seen_at->toDateTimeString())->toBe('2026-11-27 11:00:00');
    $bot->assertReplyText('ACTIVE_OK');
});

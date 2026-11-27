<?php

use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\Setting;
use Illuminate\Support\Facades\Queue;

test('telegram webhook rejects missing or invalid secret token with 403', function () {
    Setting::set('bot.webhook_secret', 'super-secret-token', encrypted: true);

    $payload = ['update_id' => 1001, 'message' => ['message_id' => 1, 'text' => '/start']];

    $this->postJson(route('telegram.webhook'), $payload)
        ->assertForbidden();

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'wrong-secret'])
        ->postJson(route('telegram.webhook'), $payload)
        ->assertForbidden();
});

test('telegram webhook dispatches ProcessTelegramUpdateJob to telegram queue and returns 200 immediately', function () {
    Queue::fake();
    Setting::set('bot.webhook_secret', 'valid-secret-token', encrypted: true);

    $payload = ['update_id' => 1002, 'message' => ['message_id' => 2, 'text' => '/start']];

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'valid-secret-token'])
        ->postJson(route('telegram.webhook'), $payload)
        ->assertOk()
        ->assertJson(['ok' => true]);

    Queue::assertPushedOn('telegram', ProcessTelegramUpdateJob::class);
});

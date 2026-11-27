<?php

use App\Enums\TelegramUserStatus;
use App\Jobs\SendTelegramNotificationJob;
use App\Models\TelegramUser;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

test('telegram users index filters by status and role', function () {
    $viewer = User::factory()->viewer()->create();
    TelegramUser::factory()->pending()->viewer()->create(['name' => 'Pending User']);
    TelegramUser::factory()->active()->technician()->create(['name' => 'Active Tech']);

    $this->actingAs($viewer)
        ->get(route('telegram-users.index', ['status' => 'pending', 'role' => 'viewer']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('telegram-users/Index')
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Pending User'));
});

test('telegram user moderation transitions state, dispatches notification on approval, and enforces policy', function () {
    Queue::fake();

    $viewer = User::factory()->viewer()->create();
    $operator = User::factory()->operator()->create();
    $tgUser = TelegramUser::factory()->pending()->create(['telegram_id' => 991122]);

    $this->actingAs($viewer)
        ->post(route('telegram-users.moderate', $tgUser), ['action' => 'approve'])
        ->assertForbidden();

    $this->actingAs($operator)
        ->post(route('telegram-users.moderate', $tgUser), ['action' => 'approve'])
        ->assertRedirect();

    expect($tgUser->fresh()->status)->toBe(TelegramUserStatus::Active);

    Queue::assertPushedOn('telegram', SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job): bool {
        return $job->telegramId === 991122;
    });

    $this->actingAs($operator)
        ->post(route('telegram-users.moderate', $tgUser), ['action' => 'block'])
        ->assertRedirect();
    expect($tgUser->fresh()->status)->toBe(TelegramUserStatus::Blocked);

    $this->actingAs($operator)
        ->post(route('telegram-users.moderate', $tgUser), ['action' => 'unblock'])
        ->assertRedirect();
    expect($tgUser->fresh()->status)->toBe(TelegramUserStatus::Active);
});

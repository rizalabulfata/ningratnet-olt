<?php

use App\Enums\UserRole;
use App\Jobs\SendTelegramNotificationJob;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

test('/ redirects guests to login and authenticated users to dashboard', function () {
    $this->get('/')->assertRedirect(route('login'));

    $user = User::factory()->create();
    $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
});

test('registration routes are disabled', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'New User',
        'email' => 'new@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertNotFound();
});

test('forgot password sends reset link to linked Telegram when configured', function () {
    Queue::fake();
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'ops@example.com',
        'telegram_id' => 522042837,
    ]);

    Setting::set('auth.password_reset_channels', 'telegram');

    $this->post('/forgot-password', [
        'email' => 'ops@example.com',
    ])->assertSessionHasNoErrors();

    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job): bool {
        return $job->telegramId === 522042837
            && str_contains($job->message, 'reset-password');
    });

    Notification::assertNothingSent();

    // When configured to email only, Telegram is not dispatched
    Queue::fake();
    Setting::set('auth.password_reset_channels', 'email');

    $emailOnlyUser = User::factory()->create([
        'email' => 'emailonly@example.com',
        'telegram_id' => 522042838,
    ]);

    $this->post('/forgot-password', [
        'email' => 'emailonly@example.com',
    ])->assertSessionHasNoErrors();

    Queue::assertNothingPushed();
    Notification::assertSentTo($emailOnlyUser, ResetPassword::class);
});

test('admin can configure password_reset_channels via bot-settings', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);

    $this->actingAs($admin)
        ->put(route('bot-settings.update'), [
            'rate_limit_per_user' => 20,
            'rate_limit_per_device' => 30,
            'rate_limit_window_seconds' => 60,
            'maintenance_mode' => false,
            'password_reset_channels' => 'telegram',
        ])
        ->assertRedirect();

    expect(Setting::get('auth.password_reset_channels'))->toBe('telegram');
});

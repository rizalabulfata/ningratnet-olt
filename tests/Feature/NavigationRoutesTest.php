<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected from panel navigation routes', function (string $uri) {
    $this->get($uri)->assertRedirect(route('login'));
})->with([
    '/dashboard',
    '/devices',
    '/command-profiles',
    '/telegram-users',
    '/audit-logs',
    '/bot-settings',
]);

test('super admin can load all navigation routes and receives full permissions', function () {
    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('auth.can.devices.viewAny', true)
            ->where('auth.can.profiles.viewAny', true)
            ->where('auth.can.telegramUsers.viewAny', true)
            ->where('auth.can.logs.viewAny', true)
            ->where('auth.can.settings.viewAny', true));

    $this->actingAs($user)->get('/devices')->assertOk()->assertInertia(fn (Assert $page) => $page->component('devices/Index'));
    $this->actingAs($user)->get('/command-profiles')->assertOk()->assertInertia(fn (Assert $page) => $page->component('profiles/Index'));
    $this->actingAs($user)->get('/telegram-users')->assertOk()->assertInertia(fn (Assert $page) => $page->component('telegram-users/Index'));
    $this->actingAs($user)->get('/audit-logs')->assertOk()->assertInertia(fn (Assert $page) => $page->component('audit-logs/Index'));
    $this->actingAs($user)->get('/bot-settings')->assertOk()->assertInertia(fn (Assert $page) => $page->component('bot-settings/Index'));
    $this->actingAs($user)->get('/settings/profile')->assertOk();
});

test('operator and viewer can load permitted routes and are denied bot settings', function (string $factoryMethod) {
    $user = User::factory()->{$factoryMethod}()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.devices.viewAny', true)
            ->where('auth.can.settings.viewAny', false));

    $this->actingAs($user)->get('/devices')->assertOk();
    $this->actingAs($user)->get('/command-profiles')->assertOk();
    $this->actingAs($user)->get('/telegram-users')->assertOk();
    $this->actingAs($user)->get('/audit-logs')->assertOk();
    $this->actingAs($user)->get('/settings/profile')->assertOk();
    $this->actingAs($user)->get('/bot-settings')->assertForbidden();
})->with(['operator', 'viewer']);

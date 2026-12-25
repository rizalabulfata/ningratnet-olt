<?php

use App\Models\User;

test('appearance page defaults to the default theme', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('appearance.edit'));

    $response->assertOk();
    $response->assertSee('data-theme="default"', false);
});

test('valid theme cookie sets matching data-theme attribute', function (string $theme) {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->withCookie('theme', $theme)
        ->get(route('appearance.edit'));

    $response->assertOk();
    $response->assertSee('data-theme="'.$theme.'"', false);
})->with([
    'default',
    'noc-emerald',
    'midnight-telemetry',
]);

test('unencrypted client theme cookie header sets matching data-theme attribute', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->withHeader('Cookie', 'theme=noc-emerald; appearance=dark')
        ->get(route('appearance.edit'));

    $response->assertOk();
    $response->assertSee('data-theme="noc-emerald"', false);
});

test('invalid theme cookie safely falls back to default theme', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->withCookie('theme', 'invalid-theme"><script>alert(1)</script>')
        ->get(route('appearance.edit'));

    $response->assertOk();
    $response->assertSee('data-theme="default"', false);
    $response->assertDontSee('invalid-theme', false);
});

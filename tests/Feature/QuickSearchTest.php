<?php

use App\Models\Device;
use App\Models\User;

test('quick-search requires auth and returns matching devices without secrets', function () {
    $this->getJson(route('quick-search', ['q' => 'OLT']))
        ->assertUnauthorized();

    $user = User::factory()->viewer()->create();
    Device::factory()->create([
        'name' => 'OLT-JKT-01',
        'host' => '10.10.1.1',
        'password' => 'secret-telnet-password',
    ]);
    Device::factory()->create(['name' => 'SW-BDG-01']);

    $response = $this->actingAs($user)
        ->getJson(route('quick-search', ['q' => 'JKT']));

    $response->assertOk()
        ->assertJsonCount(1, 'devices')
        ->assertJsonPath('devices.0.name', 'OLT-JKT-01');

    expect($response->getContent())->not->toContain('secret-telnet-password');
});

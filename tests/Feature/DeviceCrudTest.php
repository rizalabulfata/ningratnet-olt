<?php

use App\Enums\DeviceType;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('device create and update validate inputs and never expose passwords in props', function () {
    $operator = User::factory()->operator()->create();
    $group = DeviceGroup::factory()->create();
    $profile = CommandProfile::factory()->create();

    $this->actingAs($operator)
        ->post(route('devices.store'), [
            'name' => '',
            'host' => '',
            'port' => 70000,
            'type' => 'invalid',
        ])
        ->assertSessionHasErrors(['name', 'host', 'port', 'type', 'username', 'password']);

    $this->actingAs($operator)
        ->post(route('devices.store'), [
            'name' => 'OLT-NEW-01',
            'host' => '10.10.1.50',
            'port' => 23,
            'type' => DeviceType::Olt->value,
            'vendor' => 'ZTE',
            'command_profile_id' => $profile->id,
            'group_id' => $group->id,
            'username' => 'admin',
            'password' => 'my-secret-pass',
            'enable_password' => 'my-enable-pass',
            'max_sessions' => 2,
            'is_active' => true,
            'tags' => ['core', 'jkt'],
        ])
        ->assertRedirect();

    $device = Device::query()->where('name', 'OLT-NEW-01')->firstOrFail();
    expect($device->password)->toBe('my-secret-pass')
        ->and($device->enable_password)->toBe('my-enable-pass');

    $editResponse = $this->actingAs($operator)->get(route('devices.edit', $device));
    $editResponse->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('devices/Edit')
            ->missing('device.password')
            ->missing('device.enable_password')
            ->where('device.has_enable_password', true));

    expect($editResponse->getContent())
        ->not->toContain('my-secret-pass')
        ->not->toContain('my-enable-pass');

    // Update with blank password preserves existing password
    $this->actingAs($operator)
        ->put(route('devices.update', $device), [
            'name' => 'OLT-NEW-01',
            'host' => '10.10.1.51',
            'port' => 23,
            'type' => DeviceType::Olt->value,
            'username' => 'admin',
            'password' => '',
            'enable_password' => '',
            'max_sessions' => 2,
            'is_active' => true,
        ])
        ->assertRedirect();

    $fresh = $device->fresh();
    expect($fresh->host)->toBe('10.10.1.51')
        ->and($fresh->password)->toBe('my-secret-pass')
        ->and($fresh->enable_password)->toBe('my-enable-pass');
});

test('device crud policies are enforced per role', function () {
    $viewer = User::factory()->viewer()->create();
    $operator = User::factory()->operator()->create();
    $admin = User::factory()->superAdmin()->create();
    $device = Device::factory()->create();

    $this->actingAs($viewer)->get(route('devices.create'))->assertForbidden();
    $this->actingAs($viewer)->get(route('devices.edit', $device))->assertForbidden();
    $this->actingAs($operator)->delete(route('devices.destroy', $device))->assertForbidden();
    $this->actingAs($admin)->delete(route('devices.destroy', $device))->assertRedirect(route('devices.index'));
});

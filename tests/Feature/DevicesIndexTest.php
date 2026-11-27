<?php

use App\Enums\DeviceStatus;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('devices index filters by status, vendor, group, type, and search without leaking secrets', function () {
    $viewer = User::factory()->viewer()->create();
    $group = DeviceGroup::factory()->create(['name' => 'Jakarta-Core']);

    Device::factory()->inGroup($group)->online()->create([
        'name' => 'OLT-ZTE-01',
        'vendor' => 'ZTE',
        'type' => DeviceType::Olt,
        'password' => 'top-secret-password',
    ]);
    Device::factory()->offline()->create([
        'name' => 'SW-HUAWEI-01',
        'vendor' => 'Huawei',
        'type' => DeviceType::Switch,
    ]);

    $response = $this->actingAs($viewer)
        ->get(route('devices.index', [
            'status' => DeviceStatus::Online->value,
            'vendor' => 'ZTE',
            'group_id' => $group->id,
            'type' => DeviceType::Olt->value,
            'search' => 'OLT-ZTE',
        ]));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('devices/Index')
            ->has('devices.data', 1)
            ->where('devices.data.0.name', 'OLT-ZTE-01'));

    expect($response->getContent())->not->toContain('top-secret-password');
});

test('bulk status update is allowed for operator and forbidden for viewer', function () {
    $device = Device::factory()->create(['is_active' => true]);
    $viewer = User::factory()->viewer()->create();
    $operator = User::factory()->operator()->create();

    $this->actingAs($viewer)
        ->post(route('devices.bulk-status'), ['ids' => [$device->id], 'is_active' => false])
        ->assertForbidden();

    $this->actingAs($operator)
        ->post(route('devices.bulk-status'), ['ids' => [$device->id], 'is_active' => false])
        ->assertRedirect();

    expect($device->fresh()->is_active)->toBeFalse();
});

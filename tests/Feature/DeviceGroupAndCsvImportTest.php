<?php

use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\User;

test('device group CRUD works per policy', function () {
    $operator = User::factory()->operator()->create();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($operator)
        ->post(route('device-groups.store'), ['name' => 'POP-Bandung'])
        ->assertRedirect();

    $group = DeviceGroup::query()->where('name', 'POP-Bandung')->firstOrFail();

    $this->actingAs($operator)
        ->put(route('device-groups.update', $group), ['name' => 'POP-Bandung-Core'])
        ->assertRedirect();

    expect($group->fresh()->name)->toBe('POP-Bandung-Core');

    $this->actingAs($operator)->delete(route('device-groups.destroy', $group))->assertForbidden();
    $this->actingAs($admin)->delete(route('device-groups.destroy', $group))->assertRedirect();

    expect(DeviceGroup::query()->find($group->id))->toBeNull();
});

test('CSV import preview detects row errors and duplicate hosts and commit is transactional', function () {
    $operator = User::factory()->operator()->create();
    Device::factory()->create(['name' => 'EXISTING-OLT', 'host' => '10.0.0.1', 'port' => 23]);

    $invalidCsv = <<<'CSV'
name,host,port,type,vendor,username,password,group,max_sessions
OLT-GOOD,10.0.0.2,23,olt,ZTE,admin,pass123,POP-A,1
OLT-DUP,10.0.0.1,23,olt,ZTE,admin,pass123,POP-A,1
CSV;

    $preview = $this->actingAs($operator)
        ->postJson(route('devices.import.preview'), ['csv' => $invalidCsv])
        ->assertOk();

    expect($preview->json('valid_count'))->toBe(1)
        ->and($preview->json('errors'))->toHaveCount(1)
        ->and($preview->getContent())->not->toContain('pass123');

    // Transactional: invalid CSV commits 0 devices (not even OLT-GOOD)
    $this->actingAs($operator)
        ->post(route('devices.import.commit'), ['csv' => $invalidCsv])
        ->assertSessionHasErrors('csv');

    expect(Device::query()->where('name', 'OLT-GOOD')->exists())->toBeFalse();

    $validCsv = <<<'CSV'
name,host,port,type,vendor,username,password,group,max_sessions
OLT-GOOD-1,10.0.0.10,23,olt,ZTE,admin,pass123,POP-East,2
OLT-GOOD-2,10.0.0.11,23,switch,Huawei,admin,pass456,POP-East,1
CSV;

    $this->actingAs($operator)
        ->post(route('devices.import.commit'), ['csv' => $validCsv])
        ->assertRedirect();

    expect(Device::query()->where('name', 'OLT-GOOD-1')->exists())->toBeTrue()
        ->and(Device::query()->where('name', 'OLT-GOOD-2')->exists())->toBeTrue()
        ->and(DeviceGroup::query()->where('name', 'POP-East')->exists())->toBeTrue();
});

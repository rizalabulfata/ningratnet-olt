<?php

use App\Enums\UserRole;
use App\Jobs\SyncOnuInventoryJob;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

test('onu inventory page renders stats and supports filtering', function () {
    $user = User::factory()->create(['role' => UserRole::Operator]);
    $olt = Device::factory()->create(['name' => 'OLT-Kantor']);

    OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2/1:1',
        'pon_port' => '0/2/1',
        'mac' => 'c0:bf:c0:a9:52:89',
        'name' => 'jamila',
        'status' => 'Normal',
        'rx_power' => -21.61,
        'tx_power' => 2.10,
        'synced_at' => Date::now(),
    ]);

    OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2/1:2',
        'pon_port' => '0/2/1',
        'mac' => 'c0:bf:c0:a9:52:90',
        'name' => 'weak_onu',
        'status' => 'Down',
        'rx_power' => -29.50,
        'synced_at' => Date::now(),
    ]);

    $this->actingAs($user)
        ->get('/onu-inventory?search=jamila&status=online')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('onu-inventory/Index')
            ->where('stats.total', 2)
            ->where('stats.online', 1)
            ->where('stats.offline', 1)
            ->where('stats.weak', 1)
            ->has('onus.data', 1)
            ->where('onus.data.0.name', 'jamila')
        );
});

test('manual onu sync dispatches SyncOnuInventoryJob and respects permissions', function () {
    Queue::fake();

    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $operator = User::factory()->create(['role' => UserRole::Operator]);
    $olt = Device::factory()->create(['name' => 'OLT-Kantor']);

    $this->actingAs($viewer)
        ->post('/onu-inventory/sync', ['device_id' => $olt->id])
        ->assertForbidden();

    $this->actingAs($operator)
        ->post('/onu-inventory/sync', ['device_id' => $olt->id])
        ->assertRedirect();

    Queue::assertPushedOn('telnet', SyncOnuInventoryJob::class, fn (SyncOnuInventoryJob $job): bool => $job->deviceId === $olt->id);

    $this->actingAs($operator)
        ->post('/onu-inventory/sync')
        ->assertRedirect();

    Queue::assertPushedOn('telnet', SyncOnuInventoryJob::class, fn (SyncOnuInventoryJob $job): bool => $job->deviceId === null);
});

test('onu inventory csv export downloads filtered rows', function () {
    $user = User::factory()->create(['role' => UserRole::Viewer]);
    $olt = Device::factory()->create(['name' => 'OLT-Kantor']);

    OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2/1:1',
        'pon_port' => '0/2/1',
        'mac' => 'c0:bf:c0:a9:52:89',
        'name' => 'jamila',
        'status' => 'Normal',
        'rx_power' => -21.61,
        'synced_at' => Date::now(),
    ]);

    $response = $this->actingAs($user)
        ->get('/onu-inventory/export')
        ->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->getContent())->toContain('jamila');
});

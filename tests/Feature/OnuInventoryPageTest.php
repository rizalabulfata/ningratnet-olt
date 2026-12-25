<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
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

test('single onu check returns live optical data and updates inventory', function () {
    $user = User::factory()->create(['role' => UserRole::Viewer]);
    $olt = Device::factory()->create(['name' => 'OLT-Kantor']);

    $inventory = OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2/4:20',
        'pon_port' => '0/2/4',
        'mac' => 'c0:bf:c0:a9:52:89',
        'name' => 'mila_tonggel',
        'status' => 'Offline',
        'rx_power' => -25.00,
        'tx_power' => 1.50,
    ]);

    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('runMany')
        ->once()
        ->andReturn([
            ActionKey::OnuOptical->value => new ActionResult(
                action: ActionKey::OnuOptical,
                success: true,
                data: new OpticalInfo(
                    rxPower: -17.96,
                    txPower: 2.16,
                    temperature: 48.0,
                    voltage: 3.36,
                    biasCurrent: 9.0,
                ),
            ),
            ActionKey::OnuFind->value => new ActionResult(
                action: ActionKey::OnuFind,
                success: true,
                data: [
                    new Onu(id: '0/2/4:20', ponPort: '0/2/4', status: 'Normal'),
                ],
            ),
        ]);
    $this->app->instance(ActionService::class, $actionService);

    $this->actingAs($user)
        ->postJson("/onu-inventory/{$inventory->id}/check")
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('is_last_known', false)
        ->assertJsonPath('onu.status', 'Normal')
        ->assertJsonPath('onu.rx_power', -17.96)
        ->assertJsonPath('onu.tx_power', 2.16)
        ->assertJsonPath('onu.temperature', 48)
        ->assertJsonPath('onu.voltage', 3.36)
        ->assertJsonPath('onu.bias_current', 9);

    $inventory->refresh();

    expect($inventory->status)->toBe('Normal')
        ->and($inventory->rx_power)->toBe(-17.96)
        ->and($inventory->tx_power)->toBe(2.16)
        ->and($inventory->synced_at)->not->toBeNull();
});

test('single onu check falls back to last known values when olt throws', function () {
    $user = User::factory()->create(['role' => UserRole::Viewer]);
    $olt = Device::factory()->create(['name' => 'OLT-Kantor']);

    $inventory = OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2/4:20',
        'pon_port' => '0/2/4',
        'name' => 'mila_tonggel',
        'status' => 'Normal',
        'rx_power' => -18.50,
        'tx_power' => 2.00,
        'synced_at' => Date::now(),
    ]);

    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('runMany')
        ->once()
        ->andThrow(new RuntimeException('Timed out'));
    $this->app->instance(ActionService::class, $actionService);

    $this->actingAs($user)
        ->postJson("/onu-inventory/{$inventory->id}/check")
        ->assertOk()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('is_last_known', true)
        ->assertJsonPath('error', 'Timed out')
        ->assertJsonPath('onu.rx_power', -18.5);
});

test('single onu check persists offline reason and clears reason when online', function () {
    $user = User::factory()->create(['role' => UserRole::Viewer]);
    $olt = Device::factory()->create(['name' => 'OLT-Kantor']);

    $inventory = OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2/4:20',
        'pon_port' => '0/2/4',
        'name' => 'mila_tonggel',
        'status' => 'Normal',
        'reason' => null,
    ]);

    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('runMany')
        ->once()
        ->andReturn([
            ActionKey::OnuOptical->value => new ActionResult(
                action: ActionKey::OnuOptical,
                success: true,
                data: new OpticalInfo(status: 'Down', reason: 'Dying_gasp'),
            ),
            ActionKey::OnuFind->value => new ActionResult(
                action: ActionKey::OnuFind,
                success: true,
                data: [],
            ),
        ]);
    $this->app->instance(ActionService::class, $actionService);

    $this->actingAs($user)
        ->postJson("/onu-inventory/{$inventory->id}/check")
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('onu.status', 'Down')
        ->assertJsonPath('onu.reason', 'Dying_gasp');

    expect($inventory->fresh()->reason)->toBe('Dying_gasp');

    $actionServiceOnline = Mockery::mock(ActionService::class);
    $actionServiceOnline->shouldReceive('runMany')
        ->once()
        ->andReturn([
            ActionKey::OnuOptical->value => new ActionResult(
                action: ActionKey::OnuOptical,
                success: true,
                data: new OpticalInfo(rxPower: -18.0, txPower: 2.1, status: 'Up', reason: null),
            ),
            ActionKey::OnuFind->value => new ActionResult(
                action: ActionKey::OnuFind,
                success: true,
                data: [],
            ),
        ]);
    $this->app->instance(ActionService::class, $actionServiceOnline);

    $this->actingAs($user)
        ->postJson("/onu-inventory/{$inventory->id}/check")
        ->assertOk()
        ->assertJsonPath('onu.status', 'Up')
        ->assertJsonPath('onu.reason', null);

    expect($inventory->fresh()->reason)->toBeNull();
});

test('single onu check infers Online when valid optical readings return without explicit status (tofa_cangkreng)', function () {
    $user = User::factory()->create(['role' => UserRole::Viewer]);
    $olt = Device::factory()->create(['name' => 'OLT Cangkreng']);

    $inventory = OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/4:17',
        'pon_port' => '0/4',
        'name' => 'tofa_cangkreng',
        'status' => 'Down',
        'reason' => 'Timeout',
        'rx_power' => -21.31,
        'tx_power' => 2.36,
    ]);

    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('runMany')
        ->once()
        ->andReturn([
            ActionKey::OnuOptical->value => new ActionResult(
                action: ActionKey::OnuOptical,
                success: true,
                data: new OpticalInfo(rxPower: -21.31, txPower: 2.30, temperature: 42.0, voltage: 3.0, biasCurrent: 16.0, status: null),
            ),
            ActionKey::OnuFind->value => new ActionResult(
                action: ActionKey::OnuFind,
                success: true,
                data: [],
            ),
        ]);
    $this->app->instance(ActionService::class, $actionService);

    $this->actingAs($user)
        ->postJson("/onu-inventory/{$inventory->id}/check")
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('onu.status', 'Online')
        ->assertJsonPath('onu.reason', null)
        ->assertJsonPath('onu.rx_power', -21.31);

    $fresh = $inventory->fresh();
    expect($fresh->status)->toBe('Online')
        ->and($fresh->reason)->toBeNull();
});

test('single onu restart enforces devices.update permission and executes OnuReboot', function () {
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $operator = User::factory()->create(['role' => UserRole::Operator]);
    $olt = Device::factory()->create(['name' => 'OLT-Kantor']);

    $inventory = OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/2/1:52',
        'pon_port' => '0/2/1',
        'name' => 'tk_arrasyidin',
        'status' => 'Normal',
    ]);

    $this->actingAs($viewer)
        ->postJson("/onu-inventory/{$inventory->id}/restart")
        ->assertForbidden();

    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('run')
        ->once()
        ->withArgs(fn (Device $device, ActionKey $action, array $params, mixed $actor, bool $forceFresh): bool => $device->is($olt)
            && $action === ActionKey::OnuReboot
            && $params['onu_id'] === '0/2/1:52'
            && $params['port'] === '0/2/1'
            && $params['onu_index'] === '52'
            && $actor?->is($operator)
            && $forceFresh === true)
        ->andReturn(new ActionResult(
            action: ActionKey::OnuReboot,
            success: true,
        ));
    $this->app->instance(ActionService::class, $actionService);

    $this->actingAs($operator)
        ->postJson("/onu-inventory/{$inventory->id}/restart")
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('message', 'Restart command sent to tk_arrasyidin (0/2/1:52).');
});

test('single onu restart returns structured errors when unsupported, failed, or timed out', function () {
    $operator = User::factory()->create(['role' => UserRole::Operator]);
    $olt = Device::factory()->create(['name' => 'OLT-Cangkreng']);

    $inventory = OnuInventory::create([
        'device_id' => $olt->id,
        'onu_id' => '0/3:37',
        'pon_port' => '0/3',
        'name' => 'smath_cngkreng',
        'status' => 'Up',
    ]);

    $unsupportedService = Mockery::mock(ActionService::class);
    $unsupportedService->shouldReceive('run')
        ->once()
        ->andThrow(new ActionNotSupportedException('Not supported'));
    $this->app->instance(ActionService::class, $unsupportedService);

    $this->actingAs($operator)
        ->postJson("/onu-inventory/{$inventory->id}/restart")
        ->assertUnprocessable()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('error', 'Restart ONU is not supported on OLT-Cangkreng.');

    $failedWriteService = Mockery::mock(ActionService::class);
    $failedWriteService->shouldReceive('run')
        ->once()
        ->andReturn(new ActionResult(
            action: ActionKey::OnuReboot,
            success: false,
            error: 'Device reported write command failure.',
        ));
    $this->app->instance(ActionService::class, $failedWriteService);

    $this->actingAs($operator)
        ->postJson("/onu-inventory/{$inventory->id}/restart")
        ->assertUnprocessable()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('error', 'Device reported write command failure.');

    $timeoutService = Mockery::mock(ActionService::class);
    $timeoutService->shouldReceive('run')
        ->once()
        ->andThrow(new TelnetTimeoutException('Timed out'));
    $this->app->instance(ActionService::class, $timeoutService);

    $this->actingAs($operator)
        ->postJson("/onu-inventory/{$inventory->id}/restart")
        ->assertStatus(504)
        ->assertJsonPath('ok', false)
        ->assertJsonPath('error', 'Timed out waiting for OLT response.');
});

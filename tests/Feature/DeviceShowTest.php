<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Drivers\OltDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Models\CommandLog;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\TelegramUser;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('device detail page renders with logs, scoped users, and deferred liveInfo', function () {
    $viewer = User::factory()->viewer()->create();
    $group = DeviceGroup::factory()->create();
    $device = Device::factory()->inGroup($group)->create([
        'name' => 'OLT-DETAIL-1',
        'password' => 'hidden-password',
    ]);

    $tgUser = TelegramUser::factory()->active()->create(['name' => 'Scoped Tech']);
    $tgUser->deviceGroups()->attach($group->id);

    CommandLog::factory()->create([
        'device_id' => $device->id,
        'action_key' => ActionKey::DeviceInfo->value,
    ]);

    $fakeDriver = new class implements OltDriver
    {
        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            return new ActionResult(
                action: $action,
                success: true,
                data: new DeviceInfo(hostname: 'OLT-DETAIL-1', model: 'C320'),
            );
        }
    };

    app()->instance($fakeDriver::class, $fakeDriver);
    $device->update(['driver' => $fakeDriver::class]);

    $response = $this->actingAs($viewer)->get(route('devices.show', $device));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('devices/Show')
            ->where('device.name', 'OLT-DETAIL-1')
            ->has('recentLogs', 1)
            ->has('scopedUsers', 1)
            ->missing('liveInfo')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('liveInfo.success', true)
                ->where('liveInfo.data.hostname', 'OLT-DETAIL-1')));

    expect($response->getContent())->not->toContain('hidden-password');
});

test('device detail page returns inline error in deferred liveInfo when device is unreachable', function () {
    $viewer = User::factory()->viewer()->create();

    $failingDriver = new class implements OltDriver
    {
        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            throw new TelnetConnectionException('Connection refused');
        }
    };

    app()->instance($failingDriver::class, $failingDriver);
    $device = Device::factory()->create(['driver' => $failingDriver::class]);

    $this->actingAs($viewer)
        ->get(route('devices.show', $device))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('liveInfo.success', false)
                ->where('liveInfo.error', 'Connection refused')));
});

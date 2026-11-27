<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\Drivers\OltDriver;
use App\Domain\Olt\Drivers\ProfileDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\ProfileAction;
use Tests\Support\FakeTelnetServer;

test('ProfileDriver executes onu.optical against FakeTelnetServer and returns OpticalInfo', function () {
    $server = (new FakeTelnetServer)
        ->withCredentials('admin', 'secret')
        ->onCommand('show pon power attenuation gpon-onu_1/1/1:5', "Rx optical power(dBm): -18.75\r\nTx optical power(dBm): 2.10");

    $port = $server->start();

    $profile = CommandProfile::factory()->create([
        'login' => [],
        'timeouts' => ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0],
    ]);

    ProfileAction::factory()->create([
        'command_profile_id' => $profile->id,
        'action_key' => ActionKey::OnuOptical->value,
        'commands' => ['show pon power attenuation gpon-onu_{onu}'],
        'parser' => [
            'type' => 'regex',
            'fields' => [
                'rx_power' => ['pattern' => '/Rx optical power\(dBm\):\s*(?<rx_power>-?\d+\.\d+)/', 'type' => 'float'],
                'tx_power' => ['pattern' => '/Tx optical power\(dBm\):\s*(?<tx_power>-?\d+\.\d+)/', 'type' => 'float'],
            ],
        ],
    ]);

    $device = Device::factory()->create([
        'command_profile_id' => $profile->id,
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'secret',
        'enable_password' => null,
    ]);

    $driver = new ProfileDriver;

    try {
        expect($driver->supports($device, ActionKey::OnuOptical))->toBeTrue()
            ->and($driver->supports($device, ActionKey::PortList))->toBeFalse();

        $result = $driver->execute($device, ActionKey::OnuOptical, ['onu' => '1/1/1:5']);

        expect($result->success)->toBeTrue()
            ->and($result->partial)->toBeFalse()
            ->and($result->data)->toBeInstanceOf(OpticalInfo::class)
            ->and($result->data->rxPower)->toBe(-18.75)
            ->and($result->data->txPower)->toBe(2.1);

        expect(fn () => $driver->execute($device, ActionKey::PortList))
            ->toThrow(ActionNotSupportedException::class);
    } finally {
        $server->stop();
    }
});

test('ProfileDriver runs multi-command action in order', function () {
    $server = (new FakeTelnetServer)
        ->withCredentials('admin', 'secret')
        ->onCommand('configure terminal', 'Enter configuration commands.')
        ->onCommand('interface gpon-onu_1/1/1:1', 'Config interface')
        ->onCommand('reboot', 'ONU rebooting');

    $port = $server->start();

    $profile = CommandProfile::factory()->create([
        'login' => [],
        'timeouts' => ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0],
    ]);

    ProfileAction::factory()->create([
        'command_profile_id' => $profile->id,
        'action_key' => ActionKey::OnuReboot->value,
        'commands' => ['configure terminal', 'interface gpon-onu_{onu}', 'reboot'],
        'parser' => [],
        'is_write' => true,
    ]);

    $device = Device::factory()->create([
        'command_profile_id' => $profile->id,
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'secret',
        'enable_password' => null,
    ]);

    $driver = new ProfileDriver;

    try {
        $result = $driver->execute($device, ActionKey::OnuReboot, ['onu' => '1/1/1:1']);

        expect($result->success)->toBeTrue()
            ->and($result->rawOutput)->toContain('Enter configuration commands.')
            ->and($result->rawOutput)->toContain('Config interface')
            ->and($result->rawOutput)->toContain('ONU rebooting');
    } finally {
        $server->stop();
    }
});

test('DriverResolver resolves custom driver class when configured on device', function () {
    $customDriver = new class implements OltDriver
    {
        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            return new ActionResult(action: $action, success: true, data: ['custom' => true]);
        }
    };

    $device = Device::factory()->create(['driver' => $customDriver::class]);

    $resolved = (new DriverResolver)->resolve($device);

    expect($resolved)->toBeInstanceOf($customDriver::class)
        ->and($resolved->execute($device, ActionKey::DeviceInfo)->data)->toBe(['custom' => true]);
});

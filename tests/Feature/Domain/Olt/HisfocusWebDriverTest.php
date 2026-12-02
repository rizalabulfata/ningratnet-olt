<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Actions\TestDeviceConnection;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\Drivers\HisfocusWebDriver;
use App\Domain\Olt\Drivers\ProfileDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\Parsers\DtoMapper;
use App\Enums\DeviceTransport;
use App\Enums\UserRole;
use App\Jobs\SyncOnuInventoryJob;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\User;
use App\Telegram\Formatters\OnuDetailFormatter;
use App\Telegram\Formatters\TelegramMessageFormatter;
use Database\Seeders\StarterVendorProfilesSeeder;
use Illuminate\Support\Facades\Http;

test('HisfocusWebDriver parses system.asp and onuAllPonOnuList.asp', function () {
    $device = Device::factory()->create([
        'name' => 'OLT Muangan',
        'host' => '10.20.30.4',
        'transport' => DeviceTransport::Web,
        'web_port' => 80,
        'web_username' => 'admin',
        'web_password' => 'secret123',
        'vendor' => 'Hisfocus',
    ]);

    $systemHtml = <<<'HTML'
<script>
var sysInfo = new Array("unknown","unknown","Earth","2P1G","v7.86","Release20250714","78:5c:72:a9:d2:fa","SN2025-09-24001","10.20.30.4","3 days 14 hours 13 minites 34 seconds","0","49.74",2026,8,17,12,20,30,3,14,13,34);
</script>
HTML;

    $onuHtml = <<<'HTML'
<script>
var onutable=new Array(
'0/1/2:1','rukmawati_muangan','f8:6c:e1:82:32:70','Up','0101','9128','5','56.00','3.00','11.00','2.06','-24.81',414850,1,1,363,'2026-08-14 10:40:36','2026-08-14 10:39:21',
'0/1/2:22','nanda_muangan','a4:f3:3b:90:16:21','Down','0101','9127','5','--','--','--','--','--',0,0,0,340,'0000-00-00 00:00:00','0000-00-00 00:00:00'
);
</script>
HTML;

    Http::fake([
        'http://10.20.30.4/system.asp' => Http::response($systemHtml, 200),
        'http://10.20.30.4/onuAllPonOnuList.asp' => Http::response($onuHtml, 200),
    ]);

    $driver = app(HisfocusWebDriver::class);

    $infoResult = $driver->execute($device, ActionKey::DeviceInfo);
    expect($infoResult->data)->toBeInstanceOf(DeviceInfo::class)
        ->and($infoResult->data->model)->toBe('2P1G')
        ->and($infoResult->data->version)->toBe('v7.86')
        ->and($infoResult->data->serialNumber)->toBe('SN2025-09-24001')
        ->and($infoResult->data->uptime)->toBe('3 days 14 hours 13 minites 34 seconds');

    $listResult = $driver->execute($device, ActionKey::OnuList);
    expect($listResult->data)->toHaveCount(2)
        ->and($listResult->data[0])->toBeInstanceOf(Onu::class)
        ->and($listResult->data[0]->id)->toBe('0/1/2:1')
        ->and($listResult->data[0]->ponPort)->toBe('0/1/2')
        ->and($listResult->data[0]->name)->toBe('rukmawati_muangan')
        ->and($listResult->data[0]->rxPower)->toBe(-24.81)
        ->and($listResult->data[0]->txPower)->toBe(2.06)
        ->and($listResult->data[0]->distance)->toBe(363)
        ->and($listResult->data[1]->status)->toBe('Down')
        ->and($listResult->data[1]->reason)->toBe('Timeout');

    $offlineResult = $driver->execute($device, ActionKey::OnuOffline);
    expect($offlineResult->data)->toHaveCount(1)
        ->and($offlineResult->data[0]->name)->toBe('nanda_muangan');

    $findResult = $driver->execute($device, ActionKey::OnuFind, ['query' => 'rukmawati']);
    expect($findResult->data)->toHaveCount(1)
        ->and($findResult->data[0]->id)->toBe('0/1/2:1');

    $opticalResult = $driver->execute($device, ActionKey::OnuOptical, ['onu_id' => '0/1/2:1']);
    expect($opticalResult->data)->toBeInstanceOf(OpticalInfo::class)
        ->and($opticalResult->data->rxPower)->toBe(-24.81)
        ->and($opticalResult->data->txPower)->toBe(2.06)
        ->and($opticalResult->data->temperature)->toBe(56.0)
        ->and($opticalResult->data->voltage)->toBe(3.0)
        ->and($opticalResult->data->biasCurrent)->toBe(11.0)
        ->and($opticalResult->data->reason)->toBeNull();

    $offlineOptical = $driver->execute($device, ActionKey::OnuOptical, ['onu_id' => '0/1/2:22']);
    expect($offlineOptical->data)->toBeInstanceOf(OpticalInfo::class)
        ->and($offlineOptical->data->status)->toBe('Down')
        ->and($offlineOptical->data->reason)->toBe('Timeout');
});

test('DriverResolver and TestDeviceConnection honor DeviceTransport::Web', function () {
    $webDevice = Device::factory()->create([
        'host' => '10.20.30.4',
        'transport' => DeviceTransport::Web,
        'web_port' => 80,
        'web_username' => 'admin',
        'web_password' => 'secret123',
    ]);
    $telnetDevice = Device::factory()->create([
        'transport' => DeviceTransport::Telnet,
    ]);

    $resolver = app(DriverResolver::class);
    expect($resolver->resolve($webDevice))->toBeInstanceOf(HisfocusWebDriver::class)
        ->and($resolver->resolve($telnetDevice))->toBeInstanceOf(ProfileDriver::class);

    Http::fake([
        'http://10.20.30.4/system.asp' => Http::response('var sysInfo = new Array("","","","2P1G","v7.86","","","SN1","","1 day");', 200),
    ]);

    $result = app(TestDeviceConnection::class)->execute($webDevice);
    expect($result['success'])->toBeTrue()
        ->and($result['message'])->toContain('Web (HTTP)');
});

test('DeviceController stores and updates web transport settings', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);

    $this->actingAs($admin)
        ->post('/devices', [
            'name' => 'OLT-WEB-TEST',
            'host' => '10.20.30.4',
            'port' => 23,
            'transport' => 'web',
            'web_port' => 8080,
            'type' => 'olt',
            'username' => 'root',
            'password' => 'telnet-pw',
            'web_username' => 'admin',
            'web_password' => 'web-pw',
            'max_sessions' => 1,
            'is_active' => true,
        ])
        ->assertRedirect();

    $device = Device::query()->where('name', 'OLT-WEB-TEST')->firstOrFail();

    expect($device->transport)->toBe(DeviceTransport::Web)
        ->and($device->web_port)->toBe(8080)
        ->and($device->web_username)->toBe('admin')
        ->and($device->web_password)->toBe('web-pw');
});

test('DtoMapper defaults offline status and SyncOnuInventoryJob enriches offline reasons', function () {
    $this->seed(StarterVendorProfilesSeeder::class);

    $mapped = app(DtoMapper::class)->map(
        ActionKey::OnuOffline,
        [
            ['id' => '0/2/1:6', 'pon_port' => '0/2/1', 'mac' => 'c0:bf:c0:a4:71:50', 'reason' => 'power off'],
        ],
    );

    expect($mapped->data)->toHaveCount(1)
        ->and($mapped->data[0]->status)->toBe('Offline')
        ->and($mapped->data[0]->reason)->toBe('power off');

    $tarmoc = CommandProfile::query()->where('name', 'Tarmoc EPON')->firstOrFail();
    $device = Device::factory()->for($tarmoc, 'commandProfile')->create([
        'name' => 'OLT-TARMOC-OFFLINE',
        'transport' => DeviceTransport::Telnet,
    ]);

    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('run')
        ->once()
        ->with($device, ActionKey::OnuList, [], null, true)
        ->andReturn(new ActionResult(
            action: ActionKey::OnuList,
            success: true,
            data: [
                new Onu(id: '0/2/1:1', ponPort: '0/2/1', name: 'online_user', status: 'Normal', reason: 'old reason'),
                new Onu(id: '0/2/1:6', ponPort: '0/2/1', name: 'off_user', status: 'Offline', reason: null),
            ],
        ));
    $actionService->shouldReceive('run')
        ->once()
        ->with($device, ActionKey::OnuOffline, [], null, true)
        ->andReturn(new ActionResult(
            action: ActionKey::OnuOffline,
            success: true,
            data: [
                new Onu(id: '0/2/1:6', ponPort: '0/2/1', status: 'Offline', reason: 'power off'),
            ],
        ));

    $count = (new SyncOnuInventoryJob($device->id))->syncDevice($device, $actionService);

    expect($count)->toBe(2);

    $online = OnuInventory::query()->where('device_id', $device->id)->where('onu_id', '0/2/1:1')->firstOrFail();
    $offline = OnuInventory::query()->where('device_id', $device->id)->where('onu_id', '0/2/1:6')->firstOrFail();

    expect($online->reason)->toBeNull()
        ->and($offline->reason)->toBe('power off');

    $formatted = app(OnuDetailFormatter::class)->format($offline, locale: 'en');
    expect($formatted)->toContain('Reason: power off');

    $msgFormatter = app(TelegramMessageFormatter::class);
    $optMsg = $msgFormatter->format($device, new ActionResult(
        action: ActionKey::OnuOptical,
        success: true,
        data: new OpticalInfo(onu: '0/1/2:22', status: 'Down', reason: 'Dying_gasp'),
    ));
    $offMsg = $msgFormatter->format($device, new ActionResult(
        action: ActionKey::OnuOffline,
        success: true,
        data: [new Onu(id: '0/2/1:6', status: 'Offline', reason: 'power off')],
    ));

    expect($optMsg->html)->toContain('Reason: Dying_gasp')
        ->and($offMsg->html)->toContain('power off');
});

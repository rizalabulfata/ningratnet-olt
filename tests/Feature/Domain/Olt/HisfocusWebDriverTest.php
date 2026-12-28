<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Actions\TestDeviceConnection;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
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
use App\Jobs\RefreshDeviceLiveInfoJob;
use App\Jobs\SyncOnuInventoryJob;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\User;
use App\Telegram\Formatters\OnuDetailFormatter;
use App\Telegram\Formatters\TelegramMessageFormatter;
use Database\Seeders\StarterVendorProfilesSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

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

test('HisfocusWebDriver parses 4P1GM system.asp rowName mapping and 22-column onuAllPonOnuList.asp', function () {
    $device = Device::factory()->create([
        'name' => 'OLT Cangkreng',
        'host' => '10.20.30.3',
        'transport' => DeviceTransport::Web,
        'web_port' => 80,
        'web_username' => 'admin',
        'web_password' => 'secret123',
        'vendor' => 'Hisfocus',
    ]);

    $systemHtml = <<<'HTML'
<script>
var sysInfo = new Array("EPON","OLT Daleman","Daleman, Poreh","4P1GM Turbo Cooler Full DC","V2.2.74","20241021","78:5C:72:A7:8E:B4","10.20.30.3","0 hours 6 minutes 29 seconds","V1.0","SN2024-11-28895","2","43.92","1 years 181 days 9 hours 28 minutes 29 seconds");
var rowName=new Array("Device Model","Software Version","Revision","MAC Address","IP Address","Run Time","Hardware Version","SN","CPU Usage","DRAM Memory","Total Run Time");
</script>
HTML;

    $onuHtml = <<<'HTML'
<script>
var onutable=new Array(
'0/1:1','NA','18:3D:5E:FB:29:C7','Up','3230','6301','5','5','30','0','1282','47.00','3.00','12.00','2.13','-24.09','2026-01-06 07:06:12','2026-01-06 07:05:47','1','333','1','0',
'0/1:30','mistari_meddelan','64:F8:8A:A6:26:77','Down','0101','9127','5','0','30','0','0','--','--','--','--','--','2025-12-26 05:10:02','2025-12-26 05:15:48','1','0','0','0',
'0/1:31','vidi_meddelan','C0:BF:C0:A7:36:04','Down','3230','6301','5','0','30','0','0','--','--','--','--','--','2026-01-06 06:00:00','2026-01-06 06:01:00','0','0','0','1'
);
function createTable() {
    var lineNum=(onutable.length)/22;
}
</script>
HTML;

    Http::fake([
        'http://10.20.30.3/system.asp' => Http::response($systemHtml, 200),
        'http://10.20.30.3/onuAllPonOnuList.asp' => Http::response($onuHtml, 200),
    ]);

    $driver = app(HisfocusWebDriver::class);

    $infoResult = $driver->execute($device, ActionKey::DeviceInfo);
    expect($infoResult->data)->toBeInstanceOf(DeviceInfo::class)
        ->and($infoResult->data->hostname)->toBe('EPON')
        ->and($infoResult->data->model)->toBe('4P1GM Turbo Cooler Full DC')
        ->and($infoResult->data->version)->toBe('V2.2.74')
        ->and($infoResult->data->serialNumber)->toBe('SN2024-11-28895')
        ->and($infoResult->data->uptime)->toBe('0 hours 6 minutes 29 seconds');

    $listResult = $driver->execute($device, ActionKey::OnuList);
    expect($listResult->data)->toHaveCount(3)
        ->and($listResult->data[0]->id)->toBe('0/1:1')
        ->and($listResult->data[0]->ponPort)->toBe('0/1')
        ->and($listResult->data[0]->name)->toBeNull()
        ->and($listResult->data[0]->status)->toBe('Up')
        ->and($listResult->data[0]->rxPower)->toBe(-24.09)
        ->and($listResult->data[0]->txPower)->toBe(2.13)
        ->and($listResult->data[0]->distance)->toBe(1788)
        ->and($listResult->data[0]->reason)->toBeNull()
        ->and($listResult->data[1]->name)->toBe('mistari_meddelan')
        ->and($listResult->data[1]->status)->toBe('Down')
        ->and($listResult->data[1]->distance)->toBeNull()
        ->and($listResult->data[1]->reason)->toBe('TIMEOUT')
        ->and($listResult->data[2]->reason)->toBe('Dying_gasp');

    $offlineResult = $driver->execute($device, ActionKey::OnuOffline);
    expect($offlineResult->data)->toHaveCount(2);

    $findResult = $driver->execute($device, ActionKey::OnuFind, ['query' => 'mistari']);
    expect($findResult->data)->toHaveCount(1)
        ->and($findResult->data[0]->id)->toBe('0/1:30');

    $opticalResult = $driver->execute($device, ActionKey::OnuOptical, ['onu_id' => '0/1:1']);
    expect($opticalResult->data)->toBeInstanceOf(OpticalInfo::class)
        ->and($opticalResult->data->temperature)->toBe(47.0)
        ->and($opticalResult->data->voltage)->toBe(3.0)
        ->and($opticalResult->data->biasCurrent)->toBe(12.0)
        ->and($opticalResult->data->txPower)->toBe(2.13)
        ->and($opticalResult->data->rxPower)->toBe(-24.09)
        ->and($opticalResult->data->status)->toBe('Up')
        ->and($opticalResult->data->reason)->toBeNull();
});

test('DeviceController show handles liveInfo snapshot, telnet deduplication, and synchronous web refresh', function () {
    Queue::fake();

    $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
    $telnetDevice = Device::factory()->create(['transport' => DeviceTransport::Telnet]);
    $webDevice = Device::factory()->create([
        'host' => '10.20.30.3',
        'transport' => DeviceTransport::Web,
        'web_port' => 80,
        'web_username' => 'admin',
        'web_password' => 'secret123',
    ]);

    // 1. Telnet snapshot cache returns immediately without dispatching job
    Cache::put(RefreshDeviceLiveInfoJob::snapshotKey($telnetDevice->id), [
        'success' => true,
        'data' => ['hostname' => 'OLT-SNAP', 'model' => 'C320'],
        'partial' => false,
        'error' => null,
        'stored_at' => Date::now()->getTimestamp() - 12,
    ], 300);

    $this->actingAs($admin)
        ->get(route('devices.show', $telnetDevice))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('liveInfo.success', true)
                ->where('liveInfo.cached', true)
                ->where('liveInfo.refreshing', false)
                ->where('liveInfo.data.hostname', 'OLT-SNAP')));

    Queue::assertNothingPushed();

    // 2. Telnet miss deduplicates background job via pendingKey
    Cache::forget(RefreshDeviceLiveInfoJob::snapshotKey($telnetDevice->id));
    Cache::forget(RefreshDeviceLiveInfoJob::pendingKey($telnetDevice->id));

    $this->actingAs($admin)
        ->get(route('devices.show', $telnetDevice))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('liveInfo.refreshing', true)));

    $this->actingAs($admin)
        ->get(route('devices.show', $telnetDevice))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('liveInfo.refreshing', true)));

    Queue::assertPushed(RefreshDeviceLiveInfoJob::class, 1);

    // 3. Web transport fetches liveInfo synchronously without queueing a job
    Http::fake([
        'http://10.20.30.3/system.asp' => Http::response(
            'var sysInfo = new Array("EPON","desc","loc","4P1GM","V2.2.74","20241021","AA:BB:CC:DD:EE:FF","10.20.30.3","1 hour","V1.0","SN123");'.
            'var rowName = new Array("Device Model","Software Version","Revision","MAC Address","IP Address","Run Time","Hardware Version","SN");',
            200,
        ),
    ]);

    $this->actingAs($admin)
        ->get(route('devices.show', $webDevice).'?fresh=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('liveInfo.success', true)
                ->where('liveInfo.refreshing', false)
                ->where('liveInfo.data.model', '4P1GM')
                ->where('liveInfo.data.version', 'V2.2.74')));

    Queue::assertPushed(RefreshDeviceLiveInfoJob::class, 1);
});

test('HisfocusWebDriver throws ActionNotSupportedException for unsupported actions', function () {
    $device = Device::factory()->create([
        'host' => '10.20.30.4',
        'transport' => DeviceTransport::Web,
        'web_port' => 80,
        'web_username' => 'admin',
        'web_password' => 'secret123',
    ]);

    $driver = app(HisfocusWebDriver::class);

    expect($driver->supports($device, ActionKey::OnuReboot))->toBeFalse();
    expect(fn () => $driver->execute($device, ActionKey::OnuReboot, ['onu_id' => '0/1/2:1']))
        ->toThrow(ActionNotSupportedException::class);
});

test('HisfocusWebDriver retries once on HTTP 401 when GoAhead-Webs session has expired', function () {
    $device = Device::factory()->create([
        'name' => 'OLT Cangkreng',
        'host' => '10.20.30.3',
        'transport' => DeviceTransport::Web,
        'web_port' => 80,
        'web_username' => 'admin',
        'web_password' => 'secret123',
    ]);

    $onuHtml = <<<'HTML'
<script>
var onutable=new Array(
'0/1:1','cust_retry','18:3D:5E:FB:29:C7','Up','3230','6301','5','5','30','0','1282','47.00','3.00','12.00','2.13','-24.09','2026-01-06 07:06:12','2026-01-06 07:05:47','1','333','1','0'
);
function createTable() {
    var lineNum=(onutable.length)/22;
}
</script>
HTML;

    Http::fake([
        'http://10.20.30.3/onuAllPonOnuList.asp' => Http::sequence()
            ->push('<html>Error 401</html>', 401, ['WWW-Authenticate' => 'Basic realm="Epon-System"'])
            ->push($onuHtml, 200),
    ]);

    $result = app(HisfocusWebDriver::class)->execute($device, ActionKey::OnuList);

    expect($result->success)->toBeTrue()
        ->and($result->data)->toHaveCount(1)
        ->and($result->data[0]->name)->toBe('cust_retry');

    Http::assertSentCount(2);
});

test('HisfocusWebDriver throws after retrying once when credentials are genuinely invalid', function () {
    $device = Device::factory()->create([
        'name' => 'OLT Cangkreng',
        'host' => '10.20.30.3',
        'transport' => DeviceTransport::Web,
        'web_port' => 80,
        'web_username' => 'admin',
        'web_password' => 'wrong-pw',
    ]);

    Http::fake([
        'http://10.20.30.3/onuAllPonOnuList.asp' => Http::sequence()
            ->push('<html>Error 401</html>', 401)
            ->push('<html>Error 401</html>', 401),
    ]);

    expect(fn () => app(HisfocusWebDriver::class)->execute($device, ActionKey::OnuList))
        ->toThrow(RuntimeException::class, 'Web authentication failed (HTTP 401) on OLT Cangkreng.');

    Http::assertSentCount(2);
});

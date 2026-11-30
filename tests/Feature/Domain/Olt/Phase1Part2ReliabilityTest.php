<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\Drivers\ProfileDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OnuIdentifier;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Domain\Olt\Telnet\SessionPool;
use App\Domain\Olt\Telnet\TelnetClient;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Enums\ProfileActionStatus;
use App\Jobs\SyncOnuInventoryJob;
use App\Models\CommandLog;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\ProfileAction;
use Illuminate\Support\Facades\Date;

test('F1: OnuIdentifier parses standard, port-override, and custom id_format strings', function () {
    $std = OnuIdentifier::parse('0/2:3');
    expect($std->onuId)->toBe('0/2:3')
        ->and($std->port)->toBe('0/2')
        ->and($std->index)->toBe('3')
        ->and($std->toParams())->toBe([
            'onu_id' => '0/2:3',
            'port' => '0/2',
            'onu_index' => '3',
            'onu' => '3',
        ]);

    $override = OnuIdentifier::parse('7', '1/1/2');
    expect($override->onuId)->toBe('1/1/2:7')
        ->and($override->port)->toBe('1/1/2')
        ->and($override->index)->toBe('7');

    $custom = OnuIdentifier::parse('gpon-onu_1/2/3:14', null, '/gpon-onu_(?P<pon_port>\d+\/\d+\/\d+):(?P<index>\d+)/');
    expect($custom->port)->toBe('1/2/3')
        ->and($custom->index)->toBe('14');
});

test('E6: ProfileDriver post-filters OnuList by port when template does not consume {port}', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::OnuList->value,
        'commands' => ['display onu info'],
        'status' => ProfileActionStatus::Verified->value,
        'parser' => [
            'type' => 'regex_table',
            'pattern' => '/^(?P<id>\S+)\s+(?P<status>\S+)$/m',
            'columns' => ['id', 'status'],
        ],
    ]);

    $device = Device::factory()->for($profile, 'commandProfile')->create();

    $fakeSession = Mockery::mock(TelnetSession::class);
    $fakeSession->shouldReceive('run')
        ->once()
        ->with('display onu info', Mockery::any())
        ->andReturn("0/1:1 online\n0/2:1 online\n0/2:2 offline");

    $pool = Mockery::mock(SessionPool::class);
    $pool->shouldReceive('withSession')->once()->andReturnUsing(
        static fn ($dev, $login, $timeouts, callable $cb) => $cb($fakeSession),
    );

    $driver = new ProfileDriver(sessionPool: $pool);
    $result = $driver->execute($device, ActionKey::OnuList, ['port' => '0/2']);

    expect($result->data)->toHaveCount(2)
        ->and($result->data[0])->toBeInstanceOf(Onu::class)
        ->and($result->data[0]->id)->toBe('0/2:1')
        ->and($result->data[1]->id)->toBe('0/2:2');
});

test('E3: ProfileDriver validates write results against failure_pattern and success_pattern', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::OnuReboot->value,
        'commands' => ['onu reboot {onu_id}'],
        'is_write' => true,
        'status' => ProfileActionStatus::Verified->value,
        'success_pattern' => '/reboot(?:ed)?\s+ok/i',
        'failure_pattern' => '/failed|not\s+found/i',
    ]);

    $device = Device::factory()->for($profile, 'commandProfile')->create();

    $failSession = Mockery::mock(TelnetSession::class);
    $failSession->shouldReceive('run')->once()->andReturn('ONU not found');

    $uncertainSession = Mockery::mock(TelnetSession::class);
    $uncertainSession->shouldReceive('run')->once()->andReturn('Processing...');

    $okSession = Mockery::mock(TelnetSession::class);
    $okSession->shouldReceive('run')->once()->andReturn('ONU rebooted OK');

    $pool = Mockery::mock(SessionPool::class);
    $pool->shouldReceive('withSession')
        ->times(3)
        ->andReturnUsing(static function ($dev, $login, $timeouts, callable $cb) use ($failSession, $uncertainSession, $okSession) {
            static $call = 0;
            $call++;

            return match ($call) {
                1 => $cb($failSession),
                2 => $cb($uncertainSession),
                default => $cb($okSession),
            };
        });

    $driver = new ProfileDriver(sessionPool: $pool);

    $failResult = $driver->execute($device, ActionKey::OnuReboot, ['onu_id' => '0/1:1']);
    expect($failResult->success)->toBeFalse()
        ->and($failResult->partial)->toBeFalse()
        ->and($failResult->error)->toContain('failure');

    $uncertainResult = $driver->execute($device, ActionKey::OnuReboot, ['onu_id' => '0/1:1']);
    expect($uncertainResult->success)->toBeFalse()
        ->and($uncertainResult->partial)->toBeTrue()
        ->and($uncertainResult->error)->toContain('verified');

    $okResult = $driver->execute($device, ActionKey::OnuReboot, ['onu_id' => '0/1:1']);
    expect($okResult->success)->toBeTrue();
});

test('G2 & G3: SyncOnuInventoryJob upserts ONUs, marks missing_since, prunes stale rows, and iterates pon_ports', function () {
    $profile = CommandProfile::factory()->create([
        'login' => [
            'pon_ports' => ['1/1/1', '1/1/2'],
        ],
    ]);
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::OnuList->value,
        'commands' => ['show gpon onu state gpon-olt_{port}'],
        'status' => ProfileActionStatus::Verified->value,
    ]);

    $device = Device::factory()->for($profile, 'commandProfile')->create();

    // Existing ONU that will be absent in sync -> should get missing_since
    OnuInventory::query()->create([
        'device_id' => $device->id,
        'onu_id' => '1/1/1:99',
        'pon_port' => '1/1/1',
        'name' => 'Old Gone ONU',
        'status' => 'offline',
    ]);

    // Existing ONU missing > 7 days -> should be pruned
    OnuInventory::query()->create([
        'device_id' => $device->id,
        'onu_id' => '1/1/1:98',
        'pon_port' => '1/1/1',
        'name' => 'Ancient ONU',
        'status' => 'offline',
        'missing_since' => Date::now()->subDays(10),
    ]);

    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('run')
        ->with($device, ActionKey::PonList, [], null, false)
        ->once()
        ->andThrow(new RuntimeException('no pon.list'));

    $actionService->shouldReceive('run')
        ->with($device, ActionKey::OnuList, ['port' => '1/1/1'], null, true)
        ->once()
        ->andReturn(new ActionResult(
            action: ActionKey::OnuList,
            success: true,
            data: [new Onu(id: '1/1/1:1', ponPort: '1/1/1', name: '  Pelanggan   Satu ', status: 'online')],
        ));

    $actionService->shouldReceive('run')
        ->with($device, ActionKey::OnuList, ['port' => '1/1/2'], null, true)
        ->once()
        ->andReturn(new ActionResult(
            action: ActionKey::OnuList,
            success: true,
            data: [new Onu(id: '1/1/2:1', ponPort: '1/1/2', name: 'Pelanggan Dua', status: 'online')],
        ));

    $job = new SyncOnuInventoryJob($device->id);
    $syncedCount = $job->syncDevice($device, $actionService);

    expect($syncedCount)->toBe(2);

    $device->refresh();
    expect($device->inventory_status)->toBe('ok')
        ->and($device->last_synced_at)->not->toBeNull()
        ->and($device->last_sync_error)->toBeNull();

    $active = OnuInventory::query()->where('device_id', $device->id)->where('onu_id', '1/1/1:1')->firstOrFail();
    expect($active->name_normalized)->toBe('pelanggan satu')
        ->and($active->missing_since)->toBeNull();

    $missing = OnuInventory::query()->where('device_id', $device->id)->where('onu_id', '1/1/1:99')->firstOrFail();
    expect($missing->missing_since)->not->toBeNull();

    expect(OnuInventory::query()->where('device_id', $device->id)->where('onu_id', '1/1/1:98')->exists())->toBeFalse();
});

test('H1, H3, H4: TelnetClient transcript redacts secrets, CommandLog captures error_class, and olt:diagnose runs', function () {
    $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    [$clientSocket, $serverSocket] = $sockets;

    $client = new TelnetClient;
    $ref = new ReflectionProperty($client, 'socket');
    $ref->setValue($client, $clientSocket);

    $client->writeLine('supersecret123');
    fwrite($serverSocket, "Password: supersecret123\r\nOLT# ");
    $client->read(0.1);

    $transcript = $client->transcript(['supersecret123']);
    expect($transcript)->toContain('[REDACTED]')
        ->and($transcript)->not->toContain('supersecret123');

    @fclose($clientSocket);
    @fclose($serverSocket);

    // H1: CommandLog records error_class
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::DeviceInfo->value,
        'status' => ProfileActionStatus::Verified->value,
        'cache_ttl' => 0,
    ]);
    $device = Device::factory()->for($profile, 'commandProfile')->create();

    $driver = Mockery::mock(ProfileDriver::class);
    $driver->shouldReceive('execute')->once()->andThrow(new TelnetTimeoutException('cmd timed out', phase: 'command'));

    $resolver = Mockery::mock(DriverResolver::class);
    $resolver->shouldReceive('resolve')->andReturn($driver);

    $service = new ActionService($resolver, new ProfileResolver, new CircuitBreaker);

    try {
        $service->run($device, ActionKey::DeviceInfo, [], null, true);
    } catch (TelnetTimeoutException) {
        // expected
    }

    $log = CommandLog::query()->where('device_id', $device->id)->latest('id')->firstOrFail();
    expect($log->error_class)->toBe('TelnetTimeoutException');

    // H3: olt:diagnose gracefully handles missing device
    $this->artisan('olt:diagnose', ['device' => 'non-existent-olt'])
        ->assertExitCode(1);
});

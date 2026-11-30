<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\Drivers\ProfileDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Domain\Olt\Telnet\Exceptions\TelnetAuthenticationException;
use App\Domain\Olt\Telnet\Exceptions\TelnetBufferOverflowException;
use App\Domain\Olt\Telnet\Exceptions\TelnetCommandErrorException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetSlotTimeoutException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Domain\Olt\Telnet\TelnetClient;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Enums\ProfileActionStatus;
use App\Jobs\ExecuteBotDeviceActionJob;
use App\Jobs\RunQuickCekOnuJob;
use App\Jobs\RunQuickListOnuJob;
use App\Jobs\RunQuickRestartOnuJob;
use App\Jobs\SearchOnuOnDeviceJob;
use App\Jobs\SyncOnuInventoryJob;
use App\Models\CommandLog;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\ProfileAction;
use App\Models\TelegramUser;
use App\Telegram\Keyboards\TelegramKeyboardBuilder;
use App\Telegram\Support\SafeTelegramEditor;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;

test('D1: circuit breaker failure taxonomy only trips on connectivity, auth, or connect/login timeouts', function () {
    $breaker = new CircuitBreaker;

    expect($breaker->shouldTrip(new TelnetConnectionException('refused')))->toBeTrue()
        ->and($breaker->shouldTrip(new TelnetAuthenticationException('bad password')))->toBeTrue()
        ->and($breaker->shouldTrip(new TelnetTimeoutException('connect timeout', phase: 'connect')))->toBeTrue()
        ->and($breaker->shouldTrip(new TelnetTimeoutException('login timeout', phase: 'login')))->toBeTrue()
        ->and($breaker->shouldTrip(new TelnetTimeoutException('command timeout', phase: 'command')))->toBeFalse()
        ->and($breaker->shouldTrip(new TelnetSlotTimeoutException('slot busy')))->toBeFalse()
        ->and($breaker->shouldTrip(new TelnetCommandErrorException('syntax error')))->toBeFalse()
        ->and($breaker->shouldTrip(new TelnetBufferOverflowException('overflow')))->toBeFalse()
        ->and($breaker->shouldTrip(new ActionNotSupportedException('unsupported')))->toBeFalse();
});

test('D1: ActionService does not trip circuit breaker on command timeout or command error', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::DeviceInfo->value,
        'status' => ProfileActionStatus::Verified->value,
        'cache_ttl' => 0,
    ]);
    $device = Device::factory()->for($profile, 'commandProfile')->create();

    $driver = Mockery::mock(ProfileDriver::class);
    $driver->shouldReceive('execute')->times(5)->andThrow(new TelnetTimeoutException('cmd timeout', phase: 'command'));

    $resolver = Mockery::mock(DriverResolver::class);
    $resolver->shouldReceive('resolve')->andReturn($driver);

    $breaker = new CircuitBreaker;
    $service = new ActionService($resolver, new ProfileResolver, $breaker);

    for ($i = 0; $i < 5; $i++) {
        try {
            $service->run($device, ActionKey::DeviceInfo, [], null, true);
        } catch (TelnetTimeoutException) {
            // expected
        }
    }

    expect($breaker->canAttempt($device))->toBeTrue();
});

test('E1: ProfileDriver blocks unverified and unsupported actions unless allow_unverified is true', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::DeviceInfo->value,
        'status' => ProfileActionStatus::Verified->value,
    ]);
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::PonList->value,
        'status' => ProfileActionStatus::Unverified->value,
    ]);
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::DeviceAlarms->value,
        'status' => ProfileActionStatus::Unsupported->value,
    ]);

    $strictDevice = Device::factory()->for($profile, 'commandProfile')->create([
        'allow_unverified' => false,
    ]);
    $permissiveDevice = Device::factory()->for($profile, 'commandProfile')->create([
        'allow_unverified' => true,
    ]);

    $driver = new ProfileDriver;

    expect($driver->supports($strictDevice, ActionKey::DeviceInfo))->toBeTrue()
        ->and($driver->supports($strictDevice, ActionKey::PonList))->toBeFalse()
        ->and($driver->supports($strictDevice, ActionKey::DeviceAlarms))->toBeFalse()
        ->and($driver->supports($permissiveDevice, ActionKey::PonList))->toBeTrue()
        ->and($driver->supports($permissiveDevice, ActionKey::DeviceAlarms))->toBeFalse();

    expect(fn () => $driver->execute($strictDevice, ActionKey::PonList))
        ->toThrow(ActionNotSupportedException::class);
});

test('E1: TelegramKeyboardBuilder deviceActions hides unsupported action buttons', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::DeviceInfo->value,
        'status' => ProfileActionStatus::Verified->value,
    ]);
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::OnuList->value,
        'status' => ProfileActionStatus::Verified->value,
    ]);
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::PonList->value,
        'status' => ProfileActionStatus::Unsupported->value,
    ]);

    $device = Device::factory()->for($profile, 'commandProfile')->create();
    $user = TelegramUser::factory()->admin()->create();

    $markup = (new TelegramKeyboardBuilder)->deviceActions($device, $user);
    $labels = collect($markup->inline_keyboard)
        ->flatten(1)
        ->map(fn ($btn) => $btn->text)
        ->all();

    expect($labels)->toContain('🔄 Refresh')
        ->and($labels)->not->toContain('🔌 PON Ports', '🔴 Offline ONUs', '🔌 Switch Ports', '🚨 Alarms');
});

test('B1: ActionService::runMany executes ProfileDriver batch and writes logs and cache', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::OnuOptical->value,
        'status' => ProfileActionStatus::Verified->value,
        'cache_ttl' => 60,
    ]);
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::OnuFind->value,
        'status' => ProfileActionStatus::Verified->value,
        'cache_ttl' => 60,
    ]);

    $device = Device::factory()->for($profile, 'commandProfile')->create();

    $driver = Mockery::mock(ProfileDriver::class);
    $driver->shouldReceive('executeMany')->once()->andReturn([
        ActionKey::OnuOptical->value => new ActionResult(
            action: ActionKey::OnuOptical,
            rawOutput: 'rx: -19.5',
            data: ['rxPower' => -19.5],
            durationMs: 120,
            success: true,
        ),
        ActionKey::OnuFind->value => new ActionResult(
            action: ActionKey::OnuFind,
            rawOutput: '1/1:1 online',
            data: [['id' => '1/1:1', 'status' => 'online']],
            durationMs: 80,
            success: true,
        ),
    ]);

    $resolver = Mockery::mock(DriverResolver::class);
    $resolver->shouldReceive('resolve')->andReturn($driver);

    $service = new ActionService($resolver, new ProfileResolver, new CircuitBreaker);

    $results = $service->runMany($device, [
        ['action' => ActionKey::OnuOptical, 'params' => ['port' => '1/1', 'onu' => '1']],
        ['action' => ActionKey::OnuFind, 'params' => ['query' => '1/1:1']],
    ]);

    expect($results)->toHaveKeys([ActionKey::OnuOptical->value, ActionKey::OnuFind->value])
        ->and(CommandLog::query()->where('device_id', $device->id)->count())->toBe(2);

    // Second call should hit cache without calling executeMany again
    $cached = $service->runMany($device, [
        ['action' => ActionKey::OnuOptical, 'params' => ['port' => '1/1', 'onu' => '1']],
        ['action' => ActionKey::OnuFind, 'params' => ['query' => '1/1:1']],
    ]);

    expect($cached[ActionKey::OnuOptical->value]->cached)->toBeTrue()
        ->and($cached[ActionKey::OnuFind->value]->cached)->toBeTrue();
});

test('C1, C2, C5: timeout alignment, SafeTelegramEditor, and failed() hooks', function () {
    expect(config('horizon.defaults.supervisor-telnet-interactive.timeout'))->toBe(120)
        ->and(config('horizon.defaults.supervisor-telnet-bulk.timeout'))->toBe(180)
        ->and(config('queue.connections.redis.retry_after'))->toBe(210);

    $device = Device::factory()->create();
    $inventory = OnuInventory::query()->create([
        'device_id' => $device->id,
        'onu_id' => '1/1:1',
    ]);
    $user = TelegramUser::factory()->create();

    $jobs = [
        new ExecuteBotDeviceActionJob(1, 2, $user->id, $device->id, ActionKey::DeviceInfo->value),
        new RunQuickCekOnuJob(1, 2, $user->id, $inventory->id),
        new RunQuickListOnuJob(1, 2, $user->id, $device->id),
        new RunQuickRestartOnuJob(1, 2, $user->id, $inventory->id),
        new SearchOnuOnDeviceJob('s1', 1, 2, $user->id, $device->id, 'test', 1),
        new SyncOnuInventoryJob($device->id),
    ];

    foreach ($jobs as $job) {
        expect($job->timeout)->toBeLessThanOrEqual(180)
            ->and($job->timeout)->toBeGreaterThanOrEqual(60);

        if (! $job instanceof SyncOnuInventoryJob) {
            expect(method_exists($job, 'failed'))->toBeTrue();
        }
    }

    Log::spy();

    $botNotModified = Mockery::mock(Nutgram::class);
    $botNotModified->shouldReceive('editMessageText')
        ->once()
        ->andThrow(new RuntimeException('Bad Request: message is not modified'));

    expect(SafeTelegramEditor::editMessageText($botNotModified, 1, 2, 'same'))->toBeNull();
    Log::shouldNotHaveReceived('warning');

    $botRateLimit = Mockery::mock(Nutgram::class);
    $botRateLimit->shouldReceive('editMessageText')
        ->once()
        ->andThrow(new RuntimeException('Too Many Requests: retry after 5'));

    expect(SafeTelegramEditor::editMessageText($botRateLimit, 1, 2, 'text'))->toBeNull();
    Log::shouldHaveReceived('warning')->once();
});

test('A2 & A5: TelnetSession drains stale bytes before write and sends logout_command on close', function () {
    $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    expect($sockets)->toBeArray()->toHaveCount(2);

    [$clientSocket, $serverSocket] = $sockets;

    // Pre-seed stale data from server before run()
    fwrite($serverSocket, "\r\n--stale--\r\n");

    $client = new TelnetClient;
    $ref = new ReflectionProperty($client, 'socket');
    $ref->setValue($client, $clientSocket);

    Log::spy();

    // Verify drain reads stale bytes
    $drained = $client->drain(0.01);
    expect($drained)->toContain('--stale--');

    // Verify TelnetSession::close() sends logout_command
    $device = Device::factory()->make(['host' => '127.0.0.1', 'port' => 23]);

    $session = new TelnetSession(
        device: $device,
        loginConfig: ['logout_command' => 'quit'],
        client: $client,
    );

    $authenticatedProp = new ReflectionProperty($session, 'authenticated');
    $authenticatedProp->setValue($session, true);

    $session->close();

    $received = fread($serverSocket, 1024);
    expect($received)->toContain('quit');

    @fclose($serverSocket);
});

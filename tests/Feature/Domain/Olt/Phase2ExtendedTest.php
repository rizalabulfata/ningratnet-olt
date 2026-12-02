<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Enums\DeviceStatus;
use App\Enums\DeviceType;
use App\Enums\ProfileActionStatus;
use App\Enums\UserRole;
use App\Jobs\RefreshDeviceLiveInfoJob;
use App\Jobs\RefreshInventoryAndRecheckOnuJob;
use App\Jobs\RunQuickCekOnuJob;
use App\Jobs\RunQuickListOnuJob;
use App\Listeners\SendHorizonTelegramAlert;
use App\Models\CommandLog;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\ProfileAction;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Models\User;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Horizon\Events\LongWaitDetected;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

test('H2 & G6: /device-health renders summary counts, 24h success rate, p50/p95 latency, and breaker state', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);

    $onlineDevice = Device::factory()->create([
        'name' => 'OLT-HEALTH-1',
        'status' => DeviceStatus::Online,
        'last_synced_at' => Date::now()->subMinutes(5),
    ]);
    $offlineDevice = Device::factory()->create([
        'name' => 'OLT-HEALTH-2',
        'status' => DeviceStatus::Offline,
        'last_synced_at' => null,
    ]);

    $breaker = new CircuitBreaker(failureThreshold: 1, baseCooldownSeconds: 60, maxCooldownSeconds: 120);
    $breaker->recordFailure($offlineDevice, 'timeout');

    CommandLog::factory()->create([
        'device_id' => $onlineDevice->id,
        'action_key' => ActionKey::DeviceInfo->value,
        'status' => 'success',
        'duration_ms' => 100,
        'created_at' => Date::now()->subMinutes(10),
    ]);
    CommandLog::factory()->create([
        'device_id' => $onlineDevice->id,
        'action_key' => ActionKey::OnuList->value,
        'status' => 'failed',
        'duration_ms' => 300,
        'created_at' => Date::now()->subMinutes(5),
    ]);

    $this->actingAs($admin)
        ->get(route('device-health.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('device-health/Index')
            ->where('summary.total', 2)
            ->where('summary.online', 1)
            ->where('summary.breaker_open', 1)
            ->where('summary.stale_inventory', 1)
            ->has('devices', 2)
            ->where('devices.0.name', 'OLT-HEALTH-1')
            ->where('devices.0.success_rate_24h', 50)
            ->where('devices.0.p50_ms', 100)
            ->where('devices.0.p95_ms', 300)
            ->where('devices.1.breaker_open', true)
        );
});

test('I1: DeviceController::show dispatches RefreshDeviceLiveInfoJob on cache miss without blocking', function () {
    Queue::fake();

    $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::DeviceInfo->value,
        'status' => ProfileActionStatus::Verified->value,
        'cache_ttl' => 60,
    ]);
    $device = Device::factory()->for($profile, 'commandProfile')->create();

    $this->actingAs($admin)
        ->get(route('devices.show', $device))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('devices/Show')
            ->has('device.circuit_breaker')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('liveInfo.refreshing', true)
                ->where('liveInfo.success', false)
            )
        );

    Queue::assertPushedOn('telnet-interactive', RefreshDeviceLiveInfoJob::class, fn (RefreshDeviceLiveInfoJob $job): bool => $job->deviceId === $device->id);

    // Second poll while pendingKey is active must NOT dispatch a duplicate job
    $this->actingAs($admin)
        ->get(route('devices.show', $device))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('liveInfo.refreshing', true)
            )
        );

    Queue::assertPushed(RefreshDeviceLiveInfoJob::class, 1);

    // Simulate background job completing with live data
    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('run')
        ->once()
        ->with(Mockery::on(fn (Device $d): bool => $d->id === $device->id), ActionKey::DeviceInfo, [], null, true)
        ->andReturn(new ActionResult(
            action: ActionKey::DeviceInfo,
            success: true,
            data: ['hostname' => 'OLT-LIVE-01', 'version' => 'V1.03'],
        ));

    (new RefreshDeviceLiveInfoJob($device->id))->handle($actionService);

    $this->actingAs($admin)
        ->get(route('devices.show', $device))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('liveInfo.refreshing', false)
                ->where('liveInfo.success', true)
                ->where('liveInfo.data.hostname', 'OLT-LIVE-01')
            )
        );
});

test('G5: RunQuickListOnuJob serves inventory pages without Telnet unless forceFresh is true', function () {
    $device = Device::factory()->create(['name' => 'OLT-LIST-INV']);
    $user = TelegramUser::factory()->viewer()->active()->create();
    $user->devices()->attach($device->id);

    OnuInventory::query()->create([
        'device_id' => $device->id,
        'onu_id' => '0/1:1',
        'pon_port' => '0/1',
        'name' => 'Inv ONU 1',
        'status' => 'online',
        'rx_power' => -19.5,
    ]);

    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldNotReceive('run');
    app()->instance(ActionService::class, $actionService);

    $bot = Nutgram::fake();
    $job = new RunQuickListOnuJob(123, 456, $user->id, $device->id, '0/1', 1, false);
    app()->call([$job, 'handle'], ['bot' => $bot]);

    $bot->assertCalled('editMessageText');
});

test('G4: CekOnuHandler dispatches RefreshInventoryAndRecheckOnuJob on stale/missing inventory and rechecks', function () {
    Queue::fake();

    $device = Device::factory()->create([
        'name' => 'OLT-STALE',
        'type' => DeviceType::Olt,
        'is_active' => true,
        'last_synced_at' => Date::now()->subHours(2),
    ]);
    $user = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 992001]);
    $user->devices()->attach($device->id);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');

    $payload = json_decode(json_encode([
        'update_id' => 9001,
        'message' => [
            'message_id' => 22,
            'from' => ['id' => $user->telegram_id, 'is_bot' => false, 'first_name' => 'Viewer'],
            'chat' => ['id' => $user->telegram_id, 'type' => 'private'],
            'date' => time(),
            'text' => '/cek onu PelangganBaru',
        ],
    ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

    $update = $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
    $bot->hearUpdate($update)->reply();

    Queue::assertPushedOn('telnet-bulk', RefreshInventoryAndRecheckOnuJob::class);

    // Now test RefreshInventoryAndRecheckOnuJob execution finding the new ONU and dispatching RunQuickCekOnuJob
    $actionService = Mockery::mock(ActionService::class);
    $actionService->shouldReceive('run')
        ->once()
        ->with(Mockery::on(fn (Device $d): bool => $d->id === $device->id), ActionKey::OnuList, [], null, true)
        ->andReturn(new ActionResult(
            action: ActionKey::OnuList,
            success: true,
            data: [new Onu(id: '0/1:7', ponPort: '0/1', name: 'PelangganBaru', status: 'online')],
        ));
    app()->instance(ActionService::class, $actionService);

    $refreshJob = new RefreshInventoryAndRecheckOnuJob($user->telegram_id, 22, $user->id, 'PelangganBaru');
    app()->call([$refreshJob, 'handle'], ['bot' => $bot]);

    Queue::assertPushedOn('telnet-interactive', RunQuickCekOnuJob::class);
});

test('H5: SendHorizonTelegramAlert sends rate-limited alerts for LongWaitDetected and JobFailed', function () {
    Cache::flush();
    Setting::set('bot.admin_alert_group_id', '-1001234567890');

    $bot = Mockery::mock(Nutgram::class);
    $bot->shouldReceive('sendMessage')->twice()->andReturnNull();
    app()->instance(Nutgram::class, $bot);

    $listener = new SendHorizonTelegramAlert;

    // LongWaitDetected: second identical call within 5m is throttled
    $listener->handleLongWait(new LongWaitDetected('redis', 'telnet-interactive', 75));
    $listener->handleLongWait(new LongWaitDetected('redis', 'telnet-interactive', 80));

    // JobFailed on telnet queue
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('getQueue')->andReturn('telnet-interactive');
    $job->shouldReceive('resolveName')->andReturn(RunQuickCekOnuJob::class);

    $listener->handleJobFailed(new JobFailed('redis', $job, new RuntimeException('boom')));
    $listener->handleJobFailed(new JobFailed('redis', $job, new RuntimeException('boom again')));
});

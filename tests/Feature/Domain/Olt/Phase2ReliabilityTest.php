<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Drivers\ProfileDriver;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Domain\Olt\Telnet\SessionPool;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Enums\DeviceStatus;
use App\Enums\ProfileActionStatus;
use App\Enums\UserRole;
use App\Jobs\ExecuteBotDeviceActionJob;
use App\Models\CommandLog;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\ProfileAction;
use App\Models\TelegramUser;
use App\Models\User;
use App\Telegram\Support\PendingMessageWatchdog;
use App\Telegram\Support\SafeTelegramEditor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use SergiX44\Nutgram\Hydrator\Hydrator;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Common\Update;

test('D5: olt:breaker:reset CLI command and HTTP endpoint reset breaker and audit log', function () {
    $device = Device::factory()->create([
        'name' => 'OLT-BREAKER-1',
        'status' => DeviceStatus::Offline,
        'last_error' => 'connection refused',
        'last_seen_at' => Date::now()->subMinutes(10),
    ]);

    $breaker = new CircuitBreaker(failureThreshold: 1, baseCooldownSeconds: 60, maxCooldownSeconds: 120);
    $breaker->recordFailure($device, 'connection refused');
    expect($breaker->canAttempt($device))->toBeFalse();

    $this->artisan('olt:breaker:reset', ['device' => $device->name])
        ->assertExitCode(0);

    $device->refresh();
    expect($breaker->canAttempt($device))->toBeTrue()
        ->and($device->status)->toBe(DeviceStatus::Online)
        ->and($device->last_error)->toBeNull()
        ->and(CommandLog::query()->where('device_id', $device->id)->where('action_key', 'breaker.reset')->count())->toBe(1);

    // Re-trip and reset via HTTP endpoint
    $breaker->recordFailure($device, 'connection refused');
    expect($breaker->canAttempt($device))->toBeFalse();

    $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
    $this->actingAs($admin)
        ->post(route('devices.reset-breaker', $device))
        ->assertRedirect();

    $device->refresh();
    expect($breaker->canAttempt($device))->toBeTrue()
        ->and($device->status)->toBe(DeviceStatus::Online)
        ->and(CommandLog::query()->where('device_id', $device->id)->where('action_key', 'breaker.reset')->count())->toBe(2);
});

test('E4: ProfileDriver shares rendered-command raw output cache across distinct ONUs', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::OnuOptical->value,
        'commands' => ['display onu opm all'],
        'cache_ttl' => 60,
        'status' => ProfileActionStatus::Verified->value,
        'parser' => [
            'type' => 'regex_table',
            'pattern' => '/^(?P<onu>\S+)\s+(?P<rx_power>-?\d+\.\d+)$/m',
            'columns' => ['onu', 'rx_power'],
        ],
    ]);

    $device = Device::factory()->for($profile, 'commandProfile')->create();

    $fakeSession = Mockery::mock(TelnetSession::class);
    $fakeSession->shouldReceive('run')
        ->once()
        ->with('display onu opm all', Mockery::any())
        ->andReturn("0/1:1 -19.20\n0/1:2 -21.50");

    $pool = Mockery::mock(SessionPool::class);
    $pool->shouldReceive('withSession')
        ->once()
        ->andReturnUsing(static fn ($dev, $login, $timeouts, callable $cb) => $cb($fakeSession));

    $driver = new ProfileDriver(sessionPool: $pool);

    $first = $driver->execute($device, ActionKey::OnuOptical, ['onu' => '0/1:1']);
    $second = $driver->execute($device, ActionKey::OnuOptical, ['onu' => '0/1:2']);

    expect($first->data)->toBeInstanceOf(OpticalInfo::class)
        ->and($first->data->rxPower)->toBe(-19.2)
        ->and($second->data)->toBeInstanceOf(OpticalInfo::class)
        ->and($second->data->rxPower)->toBe(-21.5);
});

test('F-13: /raw blocks destructive commands and allows safe commands', function () {
    Queue::fake();

    $device = Device::factory()->create(['name' => 'OLT-RAW-1']);
    $admin = TelegramUser::factory()->admin()->active()->create(['telegram_id' => 991001]);
    $admin->devices()->attach($device->id);

    $bot = Nutgram::fake();
    require base_path('routes/telegram.php');

    $hydrate = static function (string $text) use ($bot, $admin): Update {
        $payload = json_decode(json_encode([
            'update_id' => random_int(1000, 99999),
            'message' => [
                'message_id' => 10,
                'from' => ['id' => $admin->telegram_id, 'is_bot' => false, 'first_name' => 'Admin'],
                'chat' => ['id' => $admin->telegram_id, 'type' => 'private'],
                'date' => time(),
                'text' => $text,
            ],
        ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

        return $bot->getContainer()->get(Hydrator::class)->hydrate($payload, Update::class);
    };

    $bot->hearUpdate($hydrate('/raw OLT-RAW-1 reload'))->reply()
        ->assertReplyText('⛔ Command blocked by safety policy.');

    Queue::assertNothingPushed();

    $bot->hearUpdate($hydrate('/raw OLT-RAW-1 show version'))->reply();

    Queue::assertPushedOn('telnet-interactive', ExecuteBotDeviceActionJob::class);
});

test('C6: PendingMessageWatchdog sweeps expired pending messages and ignores resolved ones', function () {
    Cache::forget(PendingMessageWatchdog::CACHE_KEY);

    // Register two messages: one already expired, one resolved before sweep
    PendingMessageWatchdog::register(1001, 501, 10);
    PendingMessageWatchdog::register(1002, 502, 10);

    // Force entry 501 & 502 to look expired in cache
    $pending = Cache::get(PendingMessageWatchdog::CACHE_KEY);
    $pending['1001:501']['expires_at'] = Date::now()->getTimestamp() - 5;
    $pending['1002:502']['expires_at'] = Date::now()->getTimestamp() - 5;
    Cache::put(PendingMessageWatchdog::CACHE_KEY, $pending, 3600);

    // Resolve 502 via SafeTelegramEditor
    $bot = Mockery::mock(Nutgram::class);
    $bot->shouldReceive('editMessageText')->twice()->andReturnNull();

    SafeTelegramEditor::editMessageText($bot, 1002, 502, 'Done!');

    // Sweep should only edit 1001:501
    $swept = PendingMessageWatchdog::sweep($bot);

    expect($swept)->toBe(1);
});

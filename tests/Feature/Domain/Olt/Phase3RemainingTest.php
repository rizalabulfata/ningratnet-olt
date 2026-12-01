<?php

use App\Console\Commands\OltBrokerCommand;
use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Drivers\ProfileDriver;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\Parsers\DtoMapper;
use App\Domain\Olt\Parsers\ParserFactory;
use App\Domain\Olt\Telnet\BrokerClient;
use App\Domain\Olt\Telnet\SessionPool;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Enums\ProfileActionStatus;
use App\Enums\UserRole;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\ProfileAction;
use App\Models\User;
use Database\Seeders\StarterVendorProfilesSeeder;

test('E5 & E2: Tarmoc interactive actions drop display current-config and unmapped vendor actions are unsupported', function () {
    $this->seed(StarterVendorProfilesSeeder::class);

    $tarmoc = CommandProfile::query()->where('name', 'Tarmoc EPON')->firstOrFail();

    $offline = ProfileAction::query()
        ->where('command_profile_id', $tarmoc->id)
        ->where('action_key', ActionKey::OnuOffline->value)
        ->firstOrFail();
    $find = ProfileAction::query()
        ->where('command_profile_id', $tarmoc->id)
        ->where('action_key', ActionKey::OnuFind->value)
        ->firstOrFail();
    $list = ProfileAction::query()
        ->where('command_profile_id', $tarmoc->id)
        ->where('action_key', ActionKey::OnuList->value)
        ->firstOrFail();
    $reboot = ProfileAction::query()
        ->where('command_profile_id', $tarmoc->id)
        ->where('action_key', ActionKey::OnuReboot->value)
        ->firstOrFail();

    expect($offline->commands)->toBe(['display onu offline'])
        ->and($find->commands)->toBe(['display onu info {query}'])
        ->and($list->commands)->toContain('display current-config')
        ->and($reboot->status)->toBe(ProfileActionStatus::Unsupported);
});

test('Tarmoc EPON onu.optical uses per-ONU interface command and parses single-ONU OPM output', function () {
    $this->seed(StarterVendorProfilesSeeder::class);

    $tarmoc = CommandProfile::query()->where('name', 'Tarmoc EPON')->firstOrFail();

    expect($tarmoc->login['prompt_pattern'] ?? null)->not->toBeNull();

    $optical = ProfileAction::query()
        ->where('command_profile_id', $tarmoc->id)
        ->where('action_key', ActionKey::OnuOptical->value)
        ->firstOrFail();

    expect($optical->commands)->toBe([
        'system-view',
        'interface onu {onu_id}',
        'display onu opm',
        'quit',
        'quit',
    ])
        ->and($optical->sample_output)->not->toBeEmpty();

    $parsed = app(ParserFactory::class)->parse((string) $optical->sample_output, $optical->parser);
    $mapped = app(DtoMapper::class)->map(
        ActionKey::OnuOptical,
        $parsed,
        (string) $optical->sample_output,
        15,
        ['onu_id' => '0/2/4:20'],
    );

    expect($mapped->data)->toBeInstanceOf(OpticalInfo::class)
        ->and($mapped->data->temperature)->toBe(49.0)
        ->and($mapped->data->voltage)->toBe(3.36)
        ->and($mapped->data->biasCurrent)->toBe(9.0)
        ->and($mapped->data->txPower)->toBe(2.0238)
        ->and($mapped->data->rxPower)->toBe(-17.986);
});

test('E7: command-profiles.test-fixtures parses sample_output and reports pass/fail counts', function () {
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);

    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::DeviceInfo->value,
        'status' => ProfileActionStatus::Verified->value,
        'parser' => [
            'type' => 'regex',
            'fields' => [
                'hostname' => ['pattern' => '/System Name:\s*(?<hostname>\S+)/i', 'type' => 'string'],
                'version' => ['pattern' => '/Version:\s*(?<version>\S+)/i', 'type' => 'string'],
            ],
        ],
        'sample_output' => "System Name: OLT-TEST-01\nVersion: V1.2.3",
    ]);
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::PonList->value,
        'status' => ProfileActionStatus::Verified->value,
        'parser' => [
            'type' => 'regex_table',
            'pattern' => '/^(?<port>\d+\/\d+)\s+(?<status>\S+)$/m',
        ],
        'sample_output' => 'unparseable output without ports',
    ]);

    $this->actingAs($admin)
        ->postJson(route('command-profiles.test-fixtures', $profile))
        ->assertOk()
        ->assertJson([
            'passed' => 1,
            'failed' => 1,
        ])
        ->assertJsonCount(2, 'results');
});

test('B2: OltBrokerCommand::handleRequest executes commands on pool and ProfileDriver routes to BrokerClient when transport=broker', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::DeviceInfo->value,
        'commands' => ['show system'],
        'status' => ProfileActionStatus::Verified->value,
        'cache_ttl' => 0,
        'parser' => [
            'type' => 'regex',
            'fields' => [
                'hostname' => ['pattern' => '/Name:\s*(?<hostname>\S+)/i', 'type' => 'string'],
            ],
        ],
    ]);

    $device = Device::factory()->for($profile, 'commandProfile')->create();

    // 1. Test OltBrokerCommand::handleRequest directly
    $session = Mockery::mock(TelnetSession::class);
    $session->shouldReceive('run')->once()->with('show system', Mockery::any())->andReturn('Name: OLT-BROKER');

    $pool = Mockery::mock(SessionPool::class);
    $pool->shouldReceive('hasCachedSession')->once()->with($device->id)->andReturn(true);
    $pool->shouldReceive('withSession')->once()->andReturnUsing(
        static fn ($dev, $login, $timeouts, callable $cb) => $cb($session),
    );

    $cmd = new OltBrokerCommand;
    $reply = $cmd->handleRequest([
        'id' => 'req-1',
        'device_id' => $device->id,
        'commands' => ['show system'],
        'login' => [],
        'timeouts' => ['action' => 30],
    ], $pool);

    expect($reply['ok'])->toBeTrue()
        ->and($reply['session_reused'])->toBeTrue()
        ->and($reply['outputs'])->toBe(['Name: OLT-BROKER']);

    // 2. Test ProfileDriver routing to BrokerClient when config('olt.transport') === 'broker'
    config(['olt.transport' => 'broker']);

    $brokerClient = Mockery::mock(BrokerClient::class);
    $brokerClient->shouldReceive('execute')
        ->once()
        ->andReturn([
            'outputs' => ['Name: OLT-BROKER'],
            'session_reused' => true,
        ]);

    $driver = new ProfileDriver(brokerClient: $brokerClient);
    $result = $driver->execute($device, ActionKey::DeviceInfo);

    expect($result->success)->toBeTrue()
        ->and($result->data)->toBeInstanceOf(DeviceInfo::class)
        ->and($result->data->hostname)->toBe('OLT-BROKER');
});

test('H3: olt:sessions command displays device session slots', function () {
    Device::factory()->create(['name' => 'OLT-SESS-1', 'max_sessions' => 2]);

    $this->artisan('olt:sessions')
        ->assertExitCode(0);
});

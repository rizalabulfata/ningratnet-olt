<?php

use App\Domain\Olt\ActionKey;
use App\Enums\ProfileActionStatus;
use App\Models\CommandLog;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\ProfileAction;
use App\Models\TelegramUser;
use App\Services\Ops\OpsInspectorService;

test('ops CLI commands return structured JSON and respect readonly guards', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::OnuOptical->value,
        'commands' => ['show onu optical {port} {onu_index}'],
        'status' => ProfileActionStatus::Verified->value,
    ]);

    $device = Device::factory()->for($profile, 'commandProfile')->create(['name' => 'OLT-OPS-1']);

    CommandLog::factory()->create([
        'device_id' => $device->id,
        'action_key' => ActionKey::DeviceInfo->value,
        'command' => 'device.info',
        'status' => 'success',
        'duration_ms' => 125,
    ]);

    OnuInventory::query()->create([
        'device_id' => $device->id,
        'onu_id' => '0/2:3',
        'pon_port' => '0/2',
        'name' => 'PelangganOps',
        'status' => 'online',
    ]);

    $tgUser = TelegramUser::factory()->viewer()->active()->create(['telegram_id' => 777001]);
    $tgUser->devices()->attach($device->id);

    $this->artisan('ops:health --json')->assertExitCode(0);
    $this->artisan('ops:devices --json')->assertExitCode(0);
    $this->artisan('ops:command-logs --json')->assertExitCode(0);
    $this->artisan('ops:queue-inspect --json')->assertExitCode(0);
    $this->artisan('ops:app-logs --json')->assertExitCode(0);
    $this->artisan('ops:smoke-test --json')->assertExitCode(0);

    $sim = app(OpsInspectorService::class)->simulateTelegramCommand(777001, '/cek onu PelangganOps');
    expect($sim['rendered_commands'] ?? null)->toBe(['show onu optical 0/2 3']);

    $this->artisan('ops:simulate-command', [
        'telegram_id' => 777001,
        'text' => '/cek onu PelangganOps',
        '--json' => true,
    ])->assertExitCode(0);

    $this->artisan('olt:diagnose', [
        'device' => $device->name,
        '--action' => ActionKey::OnuReboot->value,
        '--readonly' => true,
        '--json' => true,
    ])->assertExitCode(1);
});

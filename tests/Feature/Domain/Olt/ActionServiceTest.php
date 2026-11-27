<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\OltDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Models\CommandLog;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\ProfileAction;
use App\Models\TelegramUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Redis;

test('ActionService caches read results, supports forceFresh, and logs every call', function () {
    $calls = 0;

    $fakeDriver = new class($calls) implements OltDriver
    {
        public function __construct(private int &$calls) {}

        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            $this->calls++;

            return new ActionResult(
                action: $action,
                success: true,
                data: new OpticalInfo(onu: '1/1/1:1', rxPower: -19.5),
                rawOutput: 'Rx: -19.5',
                durationMs: 42,
            );
        }
    };

    app()->instance($fakeDriver::class, $fakeDriver);

    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->create([
        'command_profile_id' => $profile->id,
        'action_key' => ActionKey::OnuOptical->value,
        'cache_ttl' => 60,
    ]);

    $device = Device::factory()->create([
        'command_profile_id' => $profile->id,
        'driver' => $fakeDriver::class,
    ]);

    $actor = TelegramUser::factory()->create();
    $service = app(ActionService::class);

    Date::setTestNow('2026-11-27 10:00:00');
    $first = $service->run($device, ActionKey::OnuOptical, ['onu' => '1/1/1:1'], $actor);

    expect($first->cached)->toBeFalse()
        ->and($first->ageSeconds)->toBe(0)
        ->and($calls)->toBe(1);

    Date::setTestNow('2026-11-27 10:00:12');
    $second = $service->run($device, ActionKey::OnuOptical, ['onu' => '1/1/1:1'], $actor);

    expect($second->cached)->toBeTrue()
        ->and($second->ageSeconds)->toBe(12)
        ->and($calls)->toBe(1);

    $third = $service->run($device, ActionKey::OnuOptical, ['onu' => '1/1/1:1'], $actor, forceFresh: true);

    expect($third->cached)->toBeFalse()
        ->and($calls)->toBe(2)
        ->and(CommandLog::query()->count())->toBe(3)
        ->and(CommandLog::query()->where('status', 'cached')->count())->toBe(1)
        ->and(CommandLog::query()->where('status', 'success')->count())->toBe(2);
});

test('ActionService coalesces concurrent identical calls to a single driver execution', function () {
    config()->set('cache.default', 'redis');
    Cache::forgetDriver();
    Redis::purge();
    Cache::flush();

    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->create([
        'command_profile_id' => $profile->id,
        'action_key' => ActionKey::DeviceInfo->value,
        'cache_ttl' => 60,
    ]);

    $counterFile = tempnam(sys_get_temp_dir(), 'action_coalesce_');
    file_put_contents((string) $counterFile, '0');

    $slowDriver = new class($counterFile) implements OltDriver
    {
        public function __construct(private readonly string $counterFile) {}

        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            $current = (int) file_get_contents($this->counterFile);
            file_put_contents($this->counterFile, (string) ($current + 1), LOCK_EX);
            usleep(200_000);

            return new ActionResult(
                action: $action,
                success: true,
                data: ['hostname' => 'OLT-COALESCE'],
                durationMs: 200,
            );
        }
    };

    app()->instance($slowDriver::class, $slowDriver);

    $device = Device::factory()->create([
        'command_profile_id' => $profile->id,
        'driver' => $slowDriver::class,
    ]);

    $pid = pcntl_fork();
    if ($pid === 0) {
        Redis::purge();
        Cache::forgetDriver();
        app(ActionService::class)->run($device, ActionKey::DeviceInfo);
        exit(0);
    }

    usleep(30_000);
    $result = app(ActionService::class)->run($device, ActionKey::DeviceInfo);
    pcntl_waitpid($pid, $status);

    $driverCalls = (int) file_get_contents((string) $counterFile);
    @unlink((string) $counterFile);

    expect($driverCalls)->toBe(1)
        ->and($result->success)->toBeTrue();
});

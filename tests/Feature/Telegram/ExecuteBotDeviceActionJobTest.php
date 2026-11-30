<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Drivers\ActionNotSupportedException;
use App\Domain\Olt\Drivers\OltDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Domain\Olt\Telnet\Exceptions\TelnetAuthenticationException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Jobs\ExecuteBotDeviceActionJob;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\TelegramUser;
use GuzzleHttp\Psr7\Request;
use SergiX44\Nutgram\Nutgram;

test('ExecuteBotDeviceActionJob has tries=1, uses telnet queue, and edits message on success', function () {
    $driver = new class implements OltDriver
    {
        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            return new ActionResult(
                action: $action,
                success: true,
                data: new DeviceInfo(hostname: 'OLT-ASYNC', model: 'C320'),
            );
        }
    };

    app()->instance($driver::class, $driver);

    $profile = CommandProfile::factory()->create();
    $device = Device::factory()->create([
        'name' => 'OLT-ASYNC',
        'command_profile_id' => $profile->id,
        'driver' => $driver::class,
    ]);
    $user = TelegramUser::factory()->viewer()->active()->create();
    $user->devices()->attach($device->id);

    $job = new ExecuteBotDeviceActionJob(
        chatId: 12345,
        messageId: 99,
        telegramUserId: $user->id,
        deviceId: $device->id,
        actionKey: ActionKey::DeviceInfo->value,
    );

    expect($job->tries)->toBe(1)
        ->and($job->queue)->toBe('telnet-interactive');

    $bot = Nutgram::fake();
    app()->call([$job, 'handle'], ['bot' => $bot]);

    $bot->assertCalled('editMessageText');
    $bot->assertRaw(function (Request $request): bool {
        $body = (string) $request->getBody();

        return str_contains($body, 'OLT-ASYNC') && str_contains($body, 'Hostname: OLT-ASYNC');
    });
});

test('ExecuteBotDeviceActionJob maps each exception type to a friendly message', function (Throwable $exception, string $expectedFragment) {
    $driver = new class($exception) implements OltDriver
    {
        public function __construct(private readonly Throwable $exception) {}

        public function supports(Device $device, ActionKey $action): bool
        {
            return true;
        }

        public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
        {
            throw $this->exception;
        }
    };

    app()->instance($driver::class, $driver);

    $device = Device::factory()->create([
        'name' => 'OLT-ERR',
        'driver' => $driver::class,
    ]);
    $user = TelegramUser::factory()->viewer()->active()->create();
    $user->devices()->attach($device->id);

    $job = new ExecuteBotDeviceActionJob(
        chatId: 12345,
        messageId: 99,
        telegramUserId: $user->id,
        deviceId: $device->id,
        actionKey: ActionKey::DeviceInfo->value,
    );

    $bot = Nutgram::fake();
    app()->call([$job, 'handle'], ['bot' => $bot]);

    $bot->assertCalled('editMessageText');
    $bot->assertRaw(fn (Request $request): bool => str_contains((string) $request->getBody(), $expectedFragment));
})->with([
    'unreachable' => [new TelnetConnectionException('refused'), 'Unable to reach'],
    'timeout' => [new TelnetTimeoutException('timeout'), 'Timed out'],
    'not supported' => [new ActionNotSupportedException('nope'), 'is not supported'],
    'circuit open' => [new CircuitBreakerOpenException('open'), 'circuit breaker open'],
    'auth failed' => [new TelnetAuthenticationException('bad pass'), 'Authentication failed'],
]);

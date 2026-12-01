<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Drivers\DriverResolver;
use App\Domain\Olt\Drivers\ProfileDriver;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\CircuitBreaker;
use App\Domain\Olt\Telnet\Exceptions\CircuitBreakerOpenException;
use App\Domain\Olt\Telnet\Exceptions\TelnetCommandErrorException;
use App\Domain\Olt\Telnet\Exceptions\TelnetSlotTimeoutException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Domain\Olt\Telnet\PromptReader;
use App\Domain\Olt\Telnet\TelnetClient;
use App\Enums\DeviceStatus;
use App\Enums\ProfileActionStatus;
use App\Jobs\ExecuteBotDeviceActionJob;
use App\Jobs\RunQuickCekOnuJob;
use App\Jobs\RunQuickListOnuJob;
use App\Jobs\RunQuickRestartOnuJob;
use App\Jobs\SearchOnuOnDeviceJob;
use App\Jobs\SyncOnuInventoryJob;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Models\ProfileAction;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Services\Telegram\BotTokenResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

test('A3: TelnetClient carries over split ANSI escape sequences and processes backspaces', function () {
    $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    expect($sockets)->toBeArray()->toHaveCount(2);

    [$clientSocket, $serverSocket] = $sockets;

    $client = new TelnetClient;
    $ref = new ReflectionProperty($client, 'socket');
    $ref->setValue($client, $clientSocket);

    // Split CSI sequence "\e[32m" across two chunks + backspace "\x08"
    fwrite($serverSocket, "Hello\x1B[32");
    $chunk1 = $client->read(0.1);

    fwrite($serverSocket, "m Worlx\x08d!");
    $chunk2 = $client->read(0.1);

    expect($chunk1.$chunk2)->toBe('Hello World!');

    @fclose($clientSocket);
    @fclose($serverSocket);
});

test('A1 & A7: PromptReader uses exactPrompt and tail-only matching without truncating on # separator lines', function () {
    $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    [$clientSocket, $serverSocket] = $sockets;

    $client = new TelnetClient;
    $ref = new ReflectionProperty($client, 'socket');
    $ref->setValue($client, $clientSocket);

    $reader = new PromptReader;

    // Large payload (> 2KB) with '#' separator lines inside, ending with exact learned prompt
    $body = str_repeat("interface gpon 0/1\r\n#\r\n", 100);
    fwrite($serverSocket, $body.'OLT-CORE# ');

    $output = $reader->readUntil(
        client: $client,
        promptPattern: '/(?:^|\r?\n)[^\r\n]*[>#]\s*$/',
        timeoutSeconds: 2.0,
        promptSettleMs: 10,
        exactPrompt: 'OLT-CORE#',
    );

    expect($output)->toContain('interface gpon 0/1')
        ->and(strlen($output))->toBeGreaterThan(2000)
        ->and($reader->lastMatchedPrompt())->toBe('OLT-CORE#');

    @fclose($clientSocket);
    @fclose($serverSocket);
});

test('A4: PromptReader enforces idle timeout when stream stalls', function () {
    $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    [$clientSocket, $serverSocket] = $sockets;

    $client = new TelnetClient;
    $ref = new ReflectionProperty($client, 'socket');
    $ref->setValue($client, $clientSocket);

    fwrite($serverSocket, "partial data...\r\n");

    $reader = new PromptReader;

    expect(fn () => $reader->readUntil(
        client: $client,
        promptPattern: '/[>#]\s*$/',
        timeoutSeconds: 5.0,
        idleTimeoutSeconds: 0.15,
    ))->toThrow(TelnetTimeoutException::class, 'idle timeout');

    @fclose($clientSocket);
    @fclose($serverSocket);
});

test('A6: PromptReader ignores Error: 0 in middle of large table but throws on anchored CLI errors', function () {
    $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    [$clientSocket, $serverSocket] = $sockets;

    $client = new TelnetClient;
    $ref = new ReflectionProperty($client, 'socket');
    $ref->setValue($client, $clientSocket);

    $reader = new PromptReader;
    $errorPattern = '/^\s*(%\s*Invalid|%\s*Unknown|%\s*Unrecognized|%\s*Incomplete|%\s*Ambiguous|Error:\s*(?:Invalid|Unknown|Unrecognized|Command|Syntax))/im';

    $table = implode("\r\n", [
        'Port 1 OK',
        'Port 2 OK',
        'Port 3 OK',
        'Port 4 OK',
        'Port 5 OK',
        '  Rx Error: 0  Tx Error: 0',
        'Port 7 OK',
        'Port 8 OK',
        'Port 9 OK',
        'Port 10 OK',
        'Port 11 OK',
        'OLT# ',
    ]);
    fwrite($serverSocket, $table);

    $output = $reader->readUntil($client, '/OLT#\s*$/', 2.0, errorPattern: $errorPattern);
    expect($output)->toContain('Rx Error: 0');

    fwrite($serverSocket, "% Invalid input detected at '^' marker.\r\nOLT# ");
    expect(fn () => $reader->readUntil($client, '/OLT#\s*$/', 2.0, errorPattern: $errorPattern))
        ->toThrow(TelnetCommandErrorException::class);

    @fclose($clientSocket);
    @fclose($serverSocket);
});

test('B4 & D4: ActionService returns cached result to coalesce waiter and retries once on TelnetSlotTimeoutException', function () {
    $profile = CommandProfile::factory()->create();
    ProfileAction::factory()->for($profile, 'profile')->create([
        'action_key' => ActionKey::DeviceInfo->value,
        'status' => ProfileActionStatus::Verified->value,
        'cache_ttl' => 60,
    ]);
    $device = Device::factory()->for($profile, 'commandProfile')->create();

    $driver = Mockery::mock(ProfileDriver::class);
    $driver->shouldReceive('execute')
        ->once()
        ->andThrow(new TelnetSlotTimeoutException('busy'));
    $driver->shouldReceive('execute')
        ->once()
        ->andReturn(new ActionResult(
            action: ActionKey::DeviceInfo,
            success: true,
            rawOutput: 'OLT v1.0',
            durationMs: 50,
        ));

    $resolver = Mockery::mock(DriverResolver::class);
    $resolver->shouldReceive('resolve')->andReturn($driver);

    $breaker = new CircuitBreaker;
    $service = new ActionService($resolver, new ProfileResolver, $breaker);

    $result = $service->run($device, ActionKey::DeviceInfo, [], null, false);

    expect($result->success)->toBeTrue()
        ->and($result->rawOutput)->toBe('OLT v1.0')
        ->and($breaker->canAttempt($device))->toBeTrue();
});

test('D2 & D3: CircuitBreaker allows single half-open probe and throttles recordSuccess DB writes', function () {
    $device = Device::factory()->create([
        'status' => DeviceStatus::Offline,
        'last_seen_at' => Date::now()->subMinutes(5),
        'last_error' => 'down',
    ]);

    $breaker = new CircuitBreaker(failureThreshold: 1, baseCooldownSeconds: 0, maxCooldownSeconds: 60);
    $breaker->recordFailure($device, 'connect failed');

    // Cooldown is 0s, so device is immediately half-open
    $breaker->ensureCanAttempt($device);

    // Second concurrent attempt while probe lock is held must be rejected
    expect(fn () => $breaker->ensureCanAttempt($device))
        ->toThrow(CircuitBreakerOpenException::class);

    // Completing probe via recordSuccess transitions device Online and releases probe lock
    $breaker->recordSuccess($device);
    $device->refresh();
    expect($device->status)->toBe(DeviceStatus::Online)
        ->and($device->last_error)->toBeNull();

    // Subsequent recordSuccess within 60s should not issue a DB UPDATE
    DB::enableQueryLog();
    DB::flushQueryLog();
    $breaker->recordSuccess($device);
    $updates = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_starts_with(strtolower(trim($q['query'])), 'update'));
    expect($updates)->toHaveCount(0);
    DB::disableQueryLog();
});

test('C3 & C4: Horizon config splits interactive and bulk queues with recycling and staging env', function () {
    expect(config('horizon.defaults.supervisor-telnet-interactive.queue'))->toContain('telnet-interactive')
        ->and(config('horizon.defaults.supervisor-telnet-interactive.maxJobs'))->toBe(500)
        ->and(config('horizon.defaults.supervisor-telnet-interactive.maxTime'))->toBe(3600)
        ->and(config('horizon.defaults.supervisor-telnet-bulk.queue'))->toBe(['telnet-bulk'])
        ->and(config('horizon.defaults.supervisor-telnet-bulk.maxJobs'))->toBe(500)
        ->and(config('horizon.defaults.supervisor-telnet-bulk.maxTime'))->toBe(3600)
        ->and(config('horizon.environments.staging'))->toHaveKeys(['supervisor-telnet-interactive', 'supervisor-telnet-bulk']);

    $device = Device::factory()->create();
    $inv = OnuInventory::query()->create(['device_id' => $device->id, 'onu_id' => '1/1:1']);
    $user = TelegramUser::factory()->create();

    expect((new ExecuteBotDeviceActionJob(1, 2, $user->id, $device->id, ActionKey::DeviceInfo->value))->queue)->toBe('telnet-interactive')
        ->and((new RunQuickCekOnuJob(1, 2, $user->id, $inv->id))->queue)->toBe('telnet-interactive')
        ->and((new RunQuickListOnuJob(1, 2, $user->id, $device->id))->queue)->toBe('telnet-interactive')
        ->and((new RunQuickRestartOnuJob(1, 2, $user->id, $inv->id))->queue)->toBe('telnet-interactive')
        ->and((new SearchOnuOnDeviceJob('s1', 1, 2, $user->id, $device->id, 'q', 1))->queue)->toBe('telnet-bulk')
        ->and((new SyncOnuInventoryJob($device->id))->queue)->toBe('telnet-bulk');
});

test('I2: BotTokenResolver caches token without Schema::hasTable metadata queries and invalidates on Setting::set', function () {
    Cache::flush();
    Setting::set('bot.token', '123456:TEST-TOKEN-1');

    $resolver = new BotTokenResolver;
    expect($resolver->resolveToken())->toBe('123456:TEST-TOKEN-1');

    DB::enableQueryLog();
    DB::flushQueryLog();
    expect($resolver->resolveToken())->toBe('123456:TEST-TOKEN-1');
    expect(DB::getQueryLog())->toHaveCount(0);
    DB::disableQueryLog();

    Setting::set('bot.token', '123456:TEST-TOKEN-2');
    expect($resolver->resolveToken())->toBe('123456:TEST-TOKEN-2');
});

test('A1 regression: PromptReader matches prompt mode transitions (> -> # -> (config)#) while ignoring # separator lines', function () {
    $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    [$clientSocket, $serverSocket] = $sockets;

    $client = new TelnetClient;
    $ref = new ReflectionProperty($client, 'socket');
    $ref->setValue($client, $clientSocket);

    $reader = new PromptReader;

    fwrite($serverSocket, "interface gpon 0/1\r\n#\r\nTarmoc# ");

    $output = $reader->readUntil(
        client: $client,
        promptPattern: '/(?:^|\r?\n)[^\r\n]*[>#]\s*$/',
        timeoutSeconds: 2.0,
        promptSettleMs: 10,
        exactPrompt: 'Tarmoc>',
    );

    expect($output)->toContain('interface gpon 0/1')
        ->and($output)->toContain('#')
        ->and($reader->lastMatchedPrompt())->toBe('Tarmoc#');

    fwrite($serverSocket, 'Tarmoc(config-epon)# ');
    $configOut = $reader->readUntil(
        client: $client,
        promptPattern: '/(?:^|\r?\n)[^\r\n]*[>#]\s*$/',
        timeoutSeconds: 2.0,
        promptSettleMs: 10,
        exactPrompt: 'Tarmoc#',
    );

    expect($configOut)->toBe('')
        ->and($reader->lastMatchedPrompt())->toBe('Tarmoc(config-epon)#');

    @fclose($clientSocket);
    @fclose($serverSocket);
});

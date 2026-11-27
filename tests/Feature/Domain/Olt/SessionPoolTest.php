<?php

use App\Domain\Olt\Telnet\SessionPool;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Models\Device;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Tests\Support\FakeTelnetServer;

test('SessionPool reuses healthy session and closes idle session after TTL', function () {
    $server = (new FakeTelnetServer)
        ->acceptMultiple()
        ->withCredentials('admin', 'secret')
        ->onCommand('show version', 'V2.1.0');

    $port = $server->start();

    $device = Device::factory()->create([
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'secret',
        'enable_password' => null,
        'max_sessions' => 1,
    ]);

    $pool = new SessionPool(idleTtlSeconds: 0.15);

    try {
        $firstSession = null;
        $output1 = $pool->withSession($device, [], ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0], function (TelnetSession $session) use (&$firstSession): string {
            $firstSession = $session;

            return $session->run('show version');
        });

        expect($output1)->toBe('V2.1.0')
            ->and($pool->hasCachedSession($device->id))->toBeTrue();

        // Immediate second call reuses the exact same TelnetSession instance
        $secondSession = null;
        $pool->withSession($device, [], ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0], function (TelnetSession $session) use (&$secondSession): void {
            $secondSession = $session;
        });

        expect($secondSession)->toBe($firstSession);

        // Wait past idle TTL; third call should replace with a new session
        usleep(200_000);

        $thirdSession = null;
        $output3 = $pool->withSession($device, [], ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0], function (TelnetSession $session) use (&$thirdSession): string {
            $thirdSession = $session;

            return $session->run('show version');
        });

        expect($output3)->toBe('V2.1.0')
            ->and($thirdSession)->not->toBe($firstSession);
    } finally {
        $pool->closeAll();
        $server->stop();
    }
});

test('SessionPool replaces dead session transparently', function () {
    $server = (new FakeTelnetServer)
        ->acceptMultiple()
        ->withCredentials('admin', 'secret')
        ->onCommand('show version', 'V2.1.0');

    $port = $server->start();

    $device = Device::factory()->create([
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'secret',
        'enable_password' => null,
    ]);

    $pool = new SessionPool(idleTtlSeconds: 60.0);

    try {
        $firstSession = null;
        $pool->withSession($device, [], ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0], function (TelnetSession $session) use (&$firstSession): void {
            $firstSession = $session;
            $session->close(); // Simulate dead session
        });

        $secondSession = null;
        $output = $pool->withSession($device, [], ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0], function (TelnetSession $session) use (&$secondSession): string {
            $secondSession = $session;

            return $session->run('show version');
        });

        expect($output)->toBe('V2.1.0')
            ->and($secondSession)->not->toBe($firstSession);
    } finally {
        $pool->closeAll();
        $server->stop();
    }
});

test('SessionPool enforces max_sessions=1 sequentially across concurrent processes', function () {
    config()->set('cache.default', 'redis');
    Cache::forgetDriver();
    Redis::purge();
    Cache::flush();

    $server = (new FakeTelnetServer)
        ->acceptMultiple()
        ->withCredentials('admin', 'secret')
        ->onCommand('show version', 'V2.1.0');

    $port = $server->start();

    $device = Device::factory()->create([
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'secret',
        'enable_password' => null,
        'max_sessions' => 1,
    ]);

    $timelineFile = tempnam(sys_get_temp_dir(), 'pool_test_');
    expect($timelineFile)->not->toBeFalse();

    $runChild = static function (int $id) use ($device, $timelineFile): never {
        try {
            Redis::purge();
            Cache::forgetDriver();
            $pool = new SessionPool;
            $pool->withSession($device, [], ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0], function (TelnetSession $session) use ($timelineFile, $id): void {
                file_put_contents($timelineFile, "start:{$id}\n", FILE_APPEND | LOCK_EX);
                usleep(150_000);
                $session->run('show version');
                file_put_contents($timelineFile, "end:{$id}\n", FILE_APPEND | LOCK_EX);
            }, maxWaitSeconds: 5);
            $pool->closeAll();
            exit(0);
        } catch (Throwable $e) {
            file_put_contents($timelineFile, "err:{$id}:".$e->getMessage()."\n", FILE_APPEND | LOCK_EX);
            exit(1);
        }
    };

    $pid1 = pcntl_fork();
    if ($pid1 === 0) {
        $runChild(1);
    }

    $pid2 = pcntl_fork();
    if ($pid2 === 0) {
        $runChild(2);
    }

    pcntl_waitpid($pid1, $status1);
    pcntl_waitpid($pid2, $status2);
    $server->stop();

    $events = array_values(array_filter(explode("\n", (string) file_get_contents((string) $timelineFile))));
    @unlink((string) $timelineFile);

    // One must finish completely before the other starts
    expect(implode(' | ', $events))->not->toContain('err:')
        ->and(pcntl_wexitstatus($status1))->toBe(0)
        ->and(pcntl_wexitstatus($status2))->toBe(0)
        ->and($events)->toHaveCount(4)
        ->and($events[0])->toStartWith('start:')
        ->and($events[1])->toStartWith('end:')
        ->and($events[2])->toStartWith('start:')
        ->and($events[3])->toStartWith('end:')
        ->and(substr($events[0], 6))->toBe(substr($events[1], 4))
        ->and(substr($events[2], 6))->toBe(substr($events[3], 4));
});

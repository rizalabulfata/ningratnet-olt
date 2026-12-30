<?php

use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\TelnetClient;

test('TelnetClient connects, negotiates IAC, strips control bytes, and reads clean text', function () {
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    expect($server)->not->toBeFalse();

    $name = stream_socket_get_name($server, false);
    [, $port] = explode(':', $name);

    $pid = pcntl_fork();
    expect($pid)->not->toBe(-1);

    if ($pid === 0) {
        $conn = stream_socket_accept($server, 5);
        if (is_resource($conn)) {
            // Send IAC WILL ECHO (1), IAC DO NAWS (31), ANSI color, NUL, and clean text
            fwrite($conn, "\xFF\xFB\x01\xFF\xFD\x1F\x1B[32mWelcome\x1B[0m\x00!\r\nLogin: ");
            $reply = '';
            $deadline = microtime(true) + 1.0;
            while (strlen($reply) < 6 && microtime(true) < $deadline) {
                $chunk = fread($conn, 64);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $reply .= $chunk;
            }
            // Expect client to respond IAC DONT ECHO (1) and IAC WONT NAWS (31)
            if (str_contains($reply, "\xFF\xFE\x01") && str_contains($reply, "\xFF\xFC\x1F")) {
                fwrite($conn, 'OK');
            }
            usleep(100_000);
            fclose($conn);
        }
        fclose($server);
        exit(0);
    }

    fclose($server);

    $client = new TelnetClient;
    $client->connect('127.0.0.1', (int) $port, 2.0);
    expect($client->isConnected())->toBeTrue();

    $output = '';
    $deadline = microtime(true) + 2.0;
    while (microtime(true) < $deadline && ! str_contains($output, 'OK')) {
        $output .= $client->read(0.2);
    }

    $client->close();
    pcntl_waitpid($pid, $status);

    expect($client->isConnected())->toBeFalse()
        ->and($output)->toContain("Welcome!\r\nLogin: OK");
});

test('TelnetClient throws TelnetConnectionException when connection fails or times out', function () {
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $name = stream_socket_get_name($server, false);
    [, $port] = explode(':', $name);
    fclose($server);

    $client = new TelnetClient;

    expect(fn () => $client->connect('127.0.0.1', (int) $port, 0.2))
        ->toThrow(TelnetConnectionException::class);
});

test('TelnetClient retries stream_select when interrupted by a POSIX signal (EINTR)', function () {
    if (! function_exists('pcntl_fork') || ! function_exists('pcntl_signal') || ! function_exists('posix_kill')) {
        $this->markTestSkipped('pcntl/posix extensions are required for EINTR test.');
    }

    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    expect($server)->not->toBeFalse();

    $name = stream_socket_get_name($server, false);
    [, $port] = explode(':', $name);

    $parentPid = getmypid();
    pcntl_async_signals(true);
    pcntl_signal(SIGUSR1, static function (): void {}, false);

    try {
        $pid = pcntl_fork();
        expect($pid)->not->toBe(-1);

        if ($pid === 0) {
            $conn = stream_socket_accept($server, 5);
            if (is_resource($conn)) {
                usleep(80_000);
                posix_kill($parentPid, SIGUSR1);
                usleep(50_000);
                fwrite($conn, "AFTER_EINTR\r\n");
                usleep(50_000);
                fclose($conn);
            }
            fclose($server);
            exit(0);
        }

        fclose($server);

        $client = new TelnetClient;
        $client->connect('127.0.0.1', (int) $port, 2.0);
        $output = $client->read(1.5);
        $client->close();

        pcntl_waitpid($pid, $status);

        expect($output)->toBe("AFTER_EINTR\r\n");
    } finally {
        pcntl_signal(SIGUSR1, SIG_DFL);
    }
});

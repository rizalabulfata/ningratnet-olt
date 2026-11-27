<?php

use App\Domain\Olt\Telnet\Exceptions\TelnetAuthenticationException;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Models\Device;
use Tests\Support\FakeTelnetServer;

test('TelnetSession logs in, runs post_login commands, and executes commands', function () {
    $server = (new FakeTelnetServer)
        ->withCredentials('admin', 'secret')
        ->onCommand('terminal length 0', '')
        ->onCommand('show version', 'ZTE C320 V2.1.0');

    $port = $server->start();

    $device = new Device([
        'name' => 'OLT-1',
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'secret',
        'enable_password' => null,
    ]);

    $session = new TelnetSession(
        device: $device,
        loginConfig: [
            'post_login' => ['terminal length 0'],
        ],
        timeouts: ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0],
    );

    $session->connect();
    expect($session->isAlive())->toBeTrue();

    $output = $session->run('show version');
    expect($output)->toBe('ZTE C320 V2.1.0');

    $session->close();
    $server->stop();

    expect($session->isAlive())->toBeFalse();
});

test('TelnetSession throws TelnetAuthenticationException on bad password', function () {
    $server = (new FakeTelnetServer)
        ->withCredentials('admin', 'correct-pass');

    $port = $server->start();

    $device = new Device([
        'name' => 'OLT-1',
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'wrong-pass',
    ]);

    $session = new TelnetSession(
        device: $device,
        loginConfig: [
            'prompt_pattern' => '/Username:\s*$/',
        ],
        timeouts: ['connect' => 2.0, 'login' => 2.0],
    );

    try {
        expect(fn () => $session->connect())->toThrow(TelnetAuthenticationException::class);
    } finally {
        $session->close();
        $server->stop();
    }
});

test('TelnetSession performs enable flow when enable_password is set', function () {
    $server = (new FakeTelnetServer)
        ->withCredentials('admin', 'secret', 'enable-secret')
        ->onCommand('show running-config', 'hostname OLT-ENABLE');

    $port = $server->start();

    $device = new Device([
        'name' => 'OLT-1',
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'secret',
        'enable_password' => 'enable-secret',
    ]);

    $session = new TelnetSession(
        device: $device,
        timeouts: ['connect' => 2.0, 'login' => 2.0, 'command' => 2.0],
    );

    $session->connect();
    $output = $session->run('show running-config');

    $session->close();
    $server->stop();

    expect($output)->toBe('hostname OLT-ENABLE');
});

<?php

use App\Domain\Olt\Telnet\TelnetClient;
use Tests\Support\FakeTelnetServer;

test('FakeTelnetServer serves banner, login, and command responses', function () {
    $server = (new FakeTelnetServer)
        ->withBanner("ZTE C320\r\n")
        ->withCredentials('admin', 'secret')
        ->onCommand('show version', 'V2.1.0');

    $port = $server->start();

    $client = new TelnetClient;
    $client->connect('127.0.0.1', $port, 2.0);

    $readUntil = static function (TelnetClient $client, string $needle): string {
        $buffer = '';
        $deadline = microtime(true) + 2.0;

        while (microtime(true) < $deadline && ! str_contains($buffer, $needle)) {
            $buffer .= $client->read(0.1);
        }

        return $buffer;
    };

    $banner = $readUntil($client, 'Username: ');
    expect($banner)->toContain('ZTE C320');

    $client->writeLine('admin');
    expect($readUntil($client, 'Password: '))->toContain('Password: ');

    $client->writeLine('secret');
    expect($readUntil($client, 'OLT# '))->toContain('OLT# ');

    $client->writeLine('show version');
    $response = $readUntil($client, 'OLT# ');
    expect($response)->toContain('V2.1.0');

    $client->close();
    $server->stop();
});

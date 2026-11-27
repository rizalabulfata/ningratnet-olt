<?php

use App\Domain\Olt\Telnet\Exceptions\TelnetBufferOverflowException;
use App\Domain\Olt\Telnet\Exceptions\TelnetCommandErrorException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Domain\Olt\Telnet\PromptReader;
use App\Domain\Olt\Telnet\TelnetClient;
use Tests\Support\FakeTelnetServer;

test('PromptReader reads until prompt, strips echoed command, and handles multi-page pager', function () {
    $server = (new FakeTelnetServer)
        ->withoutLogin('OLT# ')
        ->onCommand('show onu', [
            "ONU 1/1/1:1 online\r\n",
            "ONU 1/1/1:2 offline\r\n",
            "ONU 1/1/1:3 online\r\n",
        ]);

    $port = $server->start();

    $client = new TelnetClient;
    $client->connect('127.0.0.1', $port, 2.0);

    $reader = new PromptReader;
    $reader->readUntil($client, '/OLT#\s*$/', 2.0);

    $client->writeLine('show onu');
    $output = $reader->readUntil(
        client: $client,
        promptPattern: '/OLT#\s*$/',
        timeoutSeconds: 2.0,
        pagerPattern: '/--More--\s*$/',
        pagerContinue: ' ',
        sentCommand: 'show onu',
    );

    $client->close();
    $server->stop();

    expect($output)->toContain('ONU 1/1/1:1 online')
        ->and($output)->toContain('ONU 1/1/1:2 offline')
        ->and($output)->toContain('ONU 1/1/1:3 online')
        ->and($output)->not->toContain('--More--')
        ->and($output)->not->toStartWith('show onu');
});

test('PromptReader throws TelnetTimeoutException when prompt never arrives', function () {
    $server = (new FakeTelnetServer)
        ->withoutLogin('OTHER> ')
        ->withDelayMs(200);

    $port = $server->start();

    $client = new TelnetClient;
    $client->connect('127.0.0.1', $port, 2.0);

    $reader = new PromptReader;

    try {
        expect(fn () => $reader->readUntil($client, '/NEVER_MATCH#/', 0.15))
            ->toThrow(TelnetTimeoutException::class);
    } finally {
        $client->close();
        $server->stop();
    }
});

test('PromptReader throws TelnetBufferOverflowException when response exceeds max buffer', function () {
    $server = (new FakeTelnetServer)
        ->withoutLogin('OLT# ')
        ->onCommand('show big', str_repeat('A', 2048));

    $port = $server->start();

    $client = new TelnetClient;
    $client->connect('127.0.0.1', $port, 2.0);

    $reader = new PromptReader;
    $reader->readUntil($client, '/OLT#\s*$/', 2.0);

    $client->writeLine('show big');

    try {
        expect(fn () => $reader->readUntil($client, '/OLT#\s*$/', 2.0, maxBufferBytes: 512))
            ->toThrow(TelnetBufferOverflowException::class);
    } finally {
        $client->close();
        $server->stop();
    }
});

test('PromptReader throws TelnetCommandErrorException when error pattern matches', function () {
    $server = (new FakeTelnetServer)
        ->withoutLogin('OLT# ')
        ->onCommand('bad cmd', '% Invalid input detected');

    $port = $server->start();

    $client = new TelnetClient;
    $client->connect('127.0.0.1', $port, 2.0);

    $reader = new PromptReader;
    $reader->readUntil($client, '/OLT#\s*$/', 2.0);

    $client->writeLine('bad cmd');

    try {
        expect(fn () => $reader->readUntil(
            client: $client,
            promptPattern: '/OLT#\s*$/',
            timeoutSeconds: 2.0,
            errorPattern: '/%\s*Invalid input/i',
            sentCommand: 'bad cmd',
        ))->toThrow(TelnetCommandErrorException::class);
    } finally {
        $client->close();
        $server->stop();
    }
});

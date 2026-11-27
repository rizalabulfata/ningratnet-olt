<?php

use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\User;
use Tests\Support\FakeTelnetServer;

test('viewer cannot test device connection', function () {
    $viewer = User::factory()->viewer()->create();
    $device = Device::factory()->create();

    $this->actingAs($viewer)
        ->postJson(route('devices.test-connection', $device))
        ->assertForbidden();
});

test('operator can test device connection successfully', function () {
    $operator = User::factory()->operator()->create();
    $server = (new FakeTelnetServer)
        ->withCredentials('admin', 'secret-pass');

    $port = $server->start();

    $device = Device::factory()->create([
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'secret-pass',
        'enable_password' => null,
        'status' => DeviceStatus::Unknown,
    ]);

    try {
        $response = $this->actingAs($operator)
            ->postJson(route('devices.test-connection', $device));

        $response->assertOk()
            ->assertJsonStructure(['success', 'message', 'latency_ms'])
            ->assertJson(['success' => true]);

        expect($response->json('latency_ms'))->toBeInt()->toBeGreaterThanOrEqual(0)
            ->and($response->getContent())->not->toContain('secret-pass')
            ->and($device->fresh()->status)->toBe(DeviceStatus::Online);
    } finally {
        $server->stop();
    }
});

test('test connection returns structured failure without leaking secrets', function () {
    $admin = User::factory()->superAdmin()->create();
    $server = (new FakeTelnetServer)
        ->withCredentials('admin', 'correct-pass');

    $port = $server->start();

    $device = Device::factory()->create([
        'host' => '127.0.0.1',
        'port' => $port,
        'username' => 'admin',
        'password' => 'wrong-secret-pass',
        'enable_password' => 'enable-secret-pass',
    ]);

    try {
        $response = $this->actingAs($admin)
            ->postJson(route('devices.test-connection', $device));

        $response->assertOk()
            ->assertJsonStructure(['success', 'message', 'latency_ms'])
            ->assertJson(['success' => false]);

        expect($response->getContent())
            ->not->toContain('wrong-secret-pass')
            ->not->toContain('enable-secret-pass');
    } finally {
        $server->stop();
    }
});

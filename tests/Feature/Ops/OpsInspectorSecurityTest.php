<?php

use App\Domain\Olt\ActionKey;
use App\Models\CommandLog;
use App\Models\Device;
use App\Models\OpsAuditLog;
use App\Services\Ops\SecretRedactor;

test('ops API returns 404 when disabled', function () {
    config(['ops.enabled' => false, 'ops.token' => 'secret-token-123456']);

    $this->withToken('secret-token-123456')
        ->getJson('/api/ops/health')
        ->assertNotFound();
});

test('ops API enforces bearer token and IP allowlist', function () {
    config([
        'ops.enabled' => true,
        'ops.token' => 'valid-ops-token-123456',
        'ops.allowed_ips' => ['127.0.0.1'],
    ]);

    $this->getJson('/api/ops/health')->assertUnauthorized();

    $this->withToken('wrong-token')
        ->getJson('/api/ops/health')
        ->assertUnauthorized();

    $this->withToken('valid-ops-token-123456')
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->getJson('/api/ops/health')
        ->assertForbidden();

    $this->withToken('valid-ops-token-123456')
        ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->getJson('/api/ops/health')
        ->assertOk()
        ->assertJsonStructure(['app', 'database', 'redis', 'horizon', 'devices', 'inventory_sync']);

    expect(OpsAuditLog::query()->count())->toBe(1);
});

test('SecretRedactor masks device passwords, bot tokens, and bearer tokens', function () {
    config([
        'nutgram.token' => '123456789:ABCdefGHIjklMNOpqrsTUVwxyz',
        'ops.token' => 'ops-secret-token-xyz',
    ]);

    $device = Device::factory()->create([
        'password' => 'UltraSecretOltPass!',
        'enable_password' => 'EnableSecretPass!',
    ]);

    $redactor = new SecretRedactor;
    $raw = "Login with {$device->password} / {$device->enable_password} and Bearer ops-secret-token-xyz or bot123456789:ABCdefGHIjklMNOpqrsTUVwxyz";
    $cleaned = $redactor->redact($raw);

    expect($cleaned)->not->toContain('UltraSecretOltPass!')
        ->and($cleaned)->not->toContain('EnableSecretPass!')
        ->and($cleaned)->not->toContain('ops-secret-token-xyz')
        ->and($cleaned)->not->toContain('ABCdefGHIjklMNOpqrsTUVwxyz')
        ->and($cleaned)->toContain('[REDACTED]');

    CommandLog::factory()->create([
        'device_id' => $device->id,
        'action_key' => ActionKey::DeviceInfo->value,
        'command' => 'device.info',
        'status' => 'failed',
        'error' => 'Auth failed with password UltraSecretOltPass!',
    ]);

    config([
        'ops.enabled' => true,
        'ops.token' => 'valid-ops-token-123456',
        'ops.allowed_ips' => [],
    ]);

    $response = $this->withToken('valid-ops-token-123456')
        ->getJson('/api/ops/command-logs')
        ->assertOk();

    expect(json_encode($response->json()))->not->toContain('UltraSecretOltPass!');
});

test('ops API blocks write and raw actions on diagnose endpoint', function () {
    config([
        'ops.enabled' => true,
        'ops.token' => 'valid-ops-token-123456',
        'ops.allowed_ips' => [],
    ]);

    $device = Device::factory()->create();

    $this->withToken('valid-ops-token-123456')
        ->postJson("/api/ops/devices/{$device->id}/diagnose", ['action' => ActionKey::OnuReboot->value])
        ->assertForbidden();

    $this->withToken('valid-ops-token-123456')
        ->postJson("/api/ops/devices/{$device->id}/diagnose", ['action' => ActionKey::Raw->value])
        ->assertForbidden();
});

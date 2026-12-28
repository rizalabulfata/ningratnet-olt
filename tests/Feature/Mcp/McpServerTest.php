<?php

use App\Enums\DeviceTransport;
use App\Models\Device;
use App\Models\OnuInventory;
use App\Services\Mcp\McpServer;

test('McpServer handles initialize, notification, ping, tools/list, and tools/call', function () {
    $device = Device::factory()->create([
        'name' => 'OLT-MCP-1',
        'transport' => DeviceTransport::Web,
    ]);

    OnuInventory::create([
        'device_id' => $device->id,
        'onu_id' => '0/1:1',
        'pon_port' => '0/1',
        'name' => 'cust_alpha',
        'status' => 'Down',
        'reason' => 'Dying_gasp',
        'rx_power' => -29.5,
    ]);

    $server = app(McpServer::class);

    $init = $server->handleMessage(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize']);
    expect($init['result']['protocolVersion'])->toBe(McpServer::PROTOCOL_VERSION)
        ->and($init['result']['serverInfo']['name'])->toBe(McpServer::SERVER_NAME);

    // Notification returns null (no response)
    expect($server->handleMessage(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']))->toBeNull();

    $ping = $server->handleMessage(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'ping']);
    expect($ping['id'])->toBe(2)->and($ping)->toHaveKey('result');

    $list = $server->handleMessage(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list']);
    $names = array_column($list['result']['tools'], 'name');
    expect($names)->toContain('get_system_health', 'list_devices', 'list_onus', 'list_offline_onus', 'list_weak_signal_onus', 'list_command_logs', 'get_app_error_logs');

    foreach ($list['result']['tools'] as $tool) {
        expect($tool['inputSchema']['additionalProperties'])->toBeFalse();
    }

    $call = $server->handleMessage([
        'jsonrpc' => '2.0',
        'id' => 4,
        'method' => 'tools/call',
        'params' => ['name' => 'list_offline_onus', 'arguments' => ['limit' => 10]],
    ]);
    expect($call['result']['isError'])->toBeFalse();
    $payload = json_decode($call['result']['content'][0]['text'], true);
    expect($payload['total'])->toBe(1)
        ->and($payload['onus'][0]['name'])->toBe('cust_alpha')
        ->and($payload['onus'][0]['reason'])->toBe('Dying_gasp');

    $logCall = $server->handleMessage([
        'jsonrpc' => '2.0',
        'id' => 5,
        'method' => 'tools/call',
        'params' => ['name' => 'get_app_error_logs', 'arguments' => ['level' => 'error', 'limit' => 5]],
    ]);
    expect($logCall['result']['isError'])->toBeFalse();
    $logPayload = json_decode($logCall['result']['content'][0]['text'], true);
    expect($logPayload)->toHaveKeys(['total_matched', 'showing', 'entries', 'failed_jobs']);
});

test('php artisan mcp:serve completes stdio JSON-RPC round-trip and exits cleanly on EOF', function () {
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open([PHP_BINARY, base_path('artisan'), 'mcp:serve'], $descriptors, $pipes, base_path());
    expect(is_resource($process))->toBeTrue();

    $messages = [
        ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'],
        ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
        ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'ping'],
        ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list'],
    ];

    foreach ($messages as $msg) {
        fwrite($pipes[0], json_encode($msg)."\n");
    }

    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    expect($exitCode)->toBe(0)
        ->and(trim($stderr))->toBe('');

    $lines = array_values(array_filter(explode("\n", trim($stdout))));
    expect($lines)->toHaveCount(3);

    $r1 = json_decode($lines[0], true);
    $r2 = json_decode($lines[1], true);
    $r3 = json_decode($lines[2], true);

    expect($r1['id'])->toBe(1)
        ->and($r1['result']['serverInfo']['name'])->toBe('ningrat-olt-mcp')
        ->and($r2['id'])->toBe(2)
        ->and($r3['id'])->toBe(3)
        ->and($r3['result']['tools'])->toBeArray()->not->toBeEmpty();
});

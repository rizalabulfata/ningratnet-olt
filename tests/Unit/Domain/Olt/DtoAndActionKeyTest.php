<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\Alarm;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\DTO\PonPort;
use App\Domain\Olt\DTO\Port;

test('ActionKey isWrite identifies write actions', function () {
    expect(ActionKey::OnuReboot->isWrite())->toBeTrue()
        ->and(ActionKey::DeviceInfo->isWrite())->toBeFalse()
        ->and(ActionKey::DeviceAlarms->isWrite())->toBeFalse()
        ->and(ActionKey::PonList->isWrite())->toBeFalse()
        ->and(ActionKey::OnuList->isWrite())->toBeFalse()
        ->and(ActionKey::OnuOffline->isWrite())->toBeFalse()
        ->and(ActionKey::OnuOptical->isWrite())->toBeFalse()
        ->and(ActionKey::OnuFind->isWrite())->toBeFalse()
        ->and(ActionKey::PortList->isWrite())->toBeFalse();
});

test('DTOs roundtrip via toArray and fromArray', function () {
    $deviceInfo = DeviceInfo::fromArray([
        'hostname' => 'OLT-CORE-01',
        'vendor' => 'ZTE',
        'model' => 'C320',
        'version' => 'V2.1.0',
        'uptime' => '15 days',
        'serial_number' => 'ZTE12345',
        'temperature' => '42C',
    ]);
    expect(DeviceInfo::fromArray($deviceInfo->toArray())->toArray())->toBe($deviceInfo->toArray());

    $ponPort = PonPort::fromArray([
        'port' => '1/1/1',
        'status' => 'up',
        'online_onus' => 24,
        'total_onus' => 30,
        'description' => 'Area A',
    ]);
    expect(PonPort::fromArray($ponPort->toArray())->toArray())->toBe($ponPort->toArray());

    $onu = Onu::fromArray([
        'id' => '1/1/1:1',
        'pon_port' => '1/1/1',
        'sn' => 'ZTEGC1234567',
        'mac' => '00:11:22:33:44:55',
        'name' => 'Customer-01',
        'status' => 'online',
        'rx_power' => -19.5,
        'tx_power' => 2.1,
        'distance' => 1200,
        'reason' => null,
    ]);
    expect(Onu::fromArray($onu->toArray())->toArray())->toBe($onu->toArray());

    $optical = OpticalInfo::fromArray([
        'onu' => '1/1/1:1',
        'rx_power' => -20.1,
        'tx_power' => 2.3,
        'olt_rx_power' => -21.0,
        'temperature' => 45.2,
        'voltage' => 3.3,
        'bias_current' => 12.5,
        'status' => 'normal',
    ]);
    expect(OpticalInfo::fromArray($optical->toArray())->toArray())->toBe($optical->toArray());

    $port = Port::fromArray([
        'name' => 'gei_1/3/1',
        'status' => 'up',
        'admin_status' => 'up',
        'speed' => '1000M',
        'duplex' => 'full',
        'vlan' => '100',
        'description' => 'Uplink',
    ]);
    expect(Port::fromArray($port->toArray())->toArray())->toBe($port->toArray());

    $alarm = Alarm::fromArray([
        'id' => 'ALM-1',
        'severity' => 'major',
        'source' => '1/1/2:4',
        'message' => 'LOSi',
        'occurred_at' => '2026-11-27 08:00:00',
        'status' => 'active',
    ]);
    expect(Alarm::fromArray($alarm->toArray())->toArray())->toBe($alarm->toArray());

    $result = new ActionResult(
        action: ActionKey::OnuOptical,
        success: true,
        data: $optical,
        partial: false,
        rawOutput: 'raw',
        durationMs: 120,
    );
    $cached = $result->withCacheMeta(true, 15);
    $roundtrip = ActionResult::fromArray($cached->toArray());

    expect($roundtrip->action)->toBe(ActionKey::OnuOptical)
        ->and($roundtrip->cached)->toBeTrue()
        ->and($roundtrip->ageSeconds)->toBe(15)
        ->and($roundtrip->data)->toBe($optical->toArray());
});

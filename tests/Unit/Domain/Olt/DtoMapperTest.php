<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\Alarm;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\DTO\PonPort;
use App\Domain\Olt\DTO\Port;
use App\Domain\Olt\Parsers\DtoMapper;

test('DtoMapper maps each ActionKey to its typed DTO', function () {
    $mapper = new DtoMapper;

    $deviceResult = $mapper->map(ActionKey::DeviceInfo, ['hostname' => 'OLT-1', 'model' => 'C320']);
    expect($deviceResult->partial)->toBeFalse()
        ->and($deviceResult->data)->toBeInstanceOf(DeviceInfo::class)
        ->and($deviceResult->data->hostname)->toBe('OLT-1');

    $opticalResult = $mapper->map(ActionKey::OnuOptical, ['onu' => '1/1/1:1', 'rx_power' => -19.2]);
    expect($opticalResult->partial)->toBeFalse()
        ->and($opticalResult->data)->toBeInstanceOf(OpticalInfo::class)
        ->and($opticalResult->data->rxPower)->toBe(-19.2);

    $ponResult = $mapper->map(ActionKey::PonList, [['port' => '1/1/1', 'status' => 'up']]);
    expect($ponResult->partial)->toBeFalse()
        ->and($ponResult->data[0])->toBeInstanceOf(PonPort::class);

    $onuResult = $mapper->map(ActionKey::OnuList, [['id' => '1/1/1:1', 'status' => 'working']]);
    expect($onuResult->partial)->toBeFalse()
        ->and($onuResult->data[0])->toBeInstanceOf(Onu::class);

    $portResult = $mapper->map(ActionKey::PortList, [['name' => 'gei_1/3/1', 'status' => 'up']]);
    expect($portResult->partial)->toBeFalse()
        ->and($portResult->data[0])->toBeInstanceOf(Port::class);

    $alarmResult = $mapper->map(ActionKey::DeviceAlarms, [['message' => 'LOSi', 'severity' => 'major']]);
    expect($alarmResult->partial)->toBeFalse()
        ->and($alarmResult->data[0])->toBeInstanceOf(Alarm::class);
});

test('DtoMapper marks result as partial with rawOutput when required fields are missing', function () {
    $mapper = new DtoMapper;

    $opticalPartial = $mapper->map(ActionKey::OnuOptical, ['temperature' => 42.0], rawOutput: 'Temp: 42C');
    expect($opticalPartial->partial)->toBeTrue()
        ->and($opticalPartial->rawOutput)->toBe('Temp: 42C');

    $listPartial = $mapper->map(ActionKey::OnuOffline, [], rawOutput: 'Unparseable table output');
    expect($listPartial->partial)->toBeTrue()
        ->and($listPartial->data)->toBe([])
        ->and($listPartial->rawOutput)->toBe('Unparseable table output');
});

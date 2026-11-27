<?php

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\Alarm;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\DTO\PonPort;
use App\Domain\Olt\DTO\Port;
use App\Models\Device;
use App\Telegram\Formatters\TelegramMessageFormatter;

test('TelegramMessageFormatter formats each DTO, escapes HTML, and appends cache footer', function () {
    $device = new Device(['name' => 'OLT-<CORE>']);
    $formatter = new TelegramMessageFormatter;

    $deviceInfo = $formatter->format($device, new ActionResult(
        action: ActionKey::DeviceInfo,
        success: true,
        data: new DeviceInfo(hostname: 'OLT-1', model: 'C320', version: 'V2.1'),
        cached: true,
        ageSeconds: 18,
    ));
    expect($deviceInfo->html)->toContain('OLT-&lt;CORE&gt;')
        ->toContain('Hostname: OLT-1')
        ->toContain('Cached 18s ago')
        ->and($deviceInfo->hasDocument())->toBeFalse();

    $optical = $formatter->format($device, new ActionResult(
        action: ActionKey::OnuOptical,
        success: true,
        data: new OpticalInfo(onu: '1/1/1:1', rxPower: -19.5, txPower: 2.1),
    ));
    expect($optical->html)->toContain('🟢 Rx Power: -19.5 dBm');

    $ponList = $formatter->format($device, new ActionResult(
        action: ActionKey::PonList,
        success: true,
        data: [new PonPort(port: '1/1/1', status: 'up', onlineOnus: 10, totalOnus: 12)],
    ));
    expect($ponList->html)->toContain('1/1/1')
        ->toContain('10/12');

    $onuList = $formatter->format($device, new ActionResult(
        action: ActionKey::OnuList,
        success: true,
        data: [new Onu(id: '1/1/1:1', status: 'working', name: 'Cust <A>')],
    ));
    expect($onuList->html)->toContain('Cust &lt;A&gt;')
        ->toContain('🟢');

    $portList = $formatter->format($device, new ActionResult(
        action: ActionKey::PortList,
        success: true,
        data: [new Port(name: 'gei_1/3/1', status: 'down', speed: '1000M', vlan: '100')],
    ));
    expect($portList->html)->toContain('🔴')
        ->toContain('gei_1/3/1');

    $alarms = $formatter->format($device, new ActionResult(
        action: ActionKey::DeviceAlarms,
        success: true,
        data: [new Alarm(severity: 'critical', source: '1/1/1:2', message: 'LOSi')],
    ));
    expect($alarms->html)->toContain('🔴 [1/1/1:2] LOSi');
});

test('TelegramMessageFormatter never exceeds 4096 chars and attaches document on overflow', function () {
    $device = new Device(['name' => 'OLT-LARGE']);
    $formatter = new TelegramMessageFormatter;

    $onus = [];
    for ($i = 1; $i <= 200; $i++) {
        $onus[] = new Onu(id: "1/1/1:{$i}", status: 'working', name: "Customer-Name-Number-{$i}");
    }

    $formatted = $formatter->format($device, new ActionResult(
        action: ActionKey::OnuList,
        success: true,
        data: $onus,
        rawOutput: str_repeat("ONU line\n", 600),
    ));

    expect(mb_strlen($formatted->html))->toBeLessThanOrEqual(4096)
        ->and($formatted->hasDocument())->toBeTrue()
        ->and($formatted->documentFilename)->toBe('olt-large-onu-list.txt');
});

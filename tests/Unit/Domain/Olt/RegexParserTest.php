<?php

use App\Domain\Olt\Parsers\RegexParser;

test('RegexParser extracts named fields with type casting', function () {
    $output = <<<'TXT'
    OLT-CORE-01
    Rx optical power(dBm): -19.45
    Tx optical power(dBm): 2.15
    Temperature(C): 44.5
    Voltage(V): 3.28
    Distance(m): 1250
    TXT;

    $parser = new RegexParser;

    $parsed = $parser->parse($output, [
        'fields' => [
            'hostname' => ['pattern' => '/^(OLT-\S+)/m', 'type' => 'string'],
            'rx_power' => ['pattern' => '/Rx optical power\(dBm\):\s*(?<rx_power>-?\d+(?:\.\d+)?)/', 'type' => 'float'],
            'tx_power' => ['pattern' => '/Tx optical power\(dBm\):\s*(-?\d+(?:\.\d+)?)/', 'type' => 'float'],
            'distance' => ['pattern' => '/Distance\(m\):\s*(\d+)/', 'type' => 'int'],
            'missing_field' => ['pattern' => '/Bias\(mA\):\s*(\d+)/', 'type' => 'float'],
        ],
    ]);

    expect($parsed)->toBe([
        'hostname' => 'OLT-CORE-01',
        'rx_power' => -19.45,
        'tx_power' => 2.15,
        'distance' => 1250,
        'missing_field' => null,
    ]);
});

test('RegexParser extracts single pattern named capture groups and yields null for missing', function () {
    $parser = new RegexParser;

    $parsed = $parser->parse('Rx: -21.5 dBm', [
        'pattern' => '/Rx:\s*(?<rx_power>-?\d+\.\d+)\s*dBm/',
        'casts' => [
            'rx_power' => 'float',
            'tx_power' => 'float',
        ],
    ]);

    expect($parsed)->toBe([
        'rx_power' => -21.5,
        'tx_power' => null,
    ]);
});

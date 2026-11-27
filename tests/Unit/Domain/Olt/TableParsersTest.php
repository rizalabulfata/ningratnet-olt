<?php

use App\Domain\Olt\Parsers\ColumnParser;
use App\Domain\Olt\Parsers\RegexTableParser;

test('RegexTableParser parses multi-row ONU table with blank lines and trailing prompt', function () {
    $output = <<<'TXT'
    OnuIndex   AdminState  OMCCState  PhaseState  Channel
    -----------------------------------------------------
    1/1/1:1    enable      enable     working     1(GPON)

    1/1/1:2    enable      disable    LOS         1(GPON)
    1/1/1:3    enable      enable     DyingGasp   1(GPON)

    OLT-ZTE#
    TXT;

    $parser = new RegexTableParser;

    $rows = $parser->parse($output, [
        'pattern' => '/^(?<id>\d+\/\d+\/\d+:\d+)\s+\S+\s+\S+\s+(?<status>\S+)/m',
        'skip_patterns' => ['/^-+$/', '/^OnuIndex/'],
    ]);

    expect($rows)->toBe([
        ['id' => '1/1/1:1', 'status' => 'working'],
        ['id' => '1/1/1:2', 'status' => 'LOS'],
        ['id' => '1/1/1:3', 'status' => 'DyingGasp'],
    ]);
});

test('ColumnParser parses whitespace-delimited table with header and skip patterns', function () {
    $output = <<<'TXT'
    PON-Port   Status   Online   Total
    ----------------------------------
    1/1/1      up       24       30

    1/1/2      up       18       20
    1/1/3      down     0        5

    Total: 3 ports
    TXT;

    $parser = new ColumnParser;

    $rows = $parser->parse($output, [
        'mode' => 'whitespace',
        'header_pattern' => '/^PON-Port/m',
        'skip_patterns' => ['/^\s*-+/', '/^\s*Total:/'],
        'columns' => ['port', 'status', 'online_onus', 'total_onus'],
        'casts' => [
            'online_onus' => 'int',
            'total_onus' => 'int',
        ],
    ]);

    expect($rows)->toBe([
        ['port' => '1/1/1', 'status' => 'up', 'online_onus' => 24, 'total_onus' => 30],
        ['port' => '1/1/2', 'status' => 'up', 'online_onus' => 18, 'total_onus' => 20],
        ['port' => '1/1/3', 'status' => 'down', 'online_onus' => 0, 'total_onus' => 5],
    ]);
});

test('ColumnParser parses fixed-width columns', function () {
    $output = <<<'TXT'
    Port      Status  Speed   Description
    gei_1/3/1 up      1000M   Uplink Core
    gei_1/3/2 down    1000M   Backup Link
    TXT;

    $parser = new ColumnParser;

    $rows = $parser->parse($output, [
        'mode' => 'fixed',
        'header_pattern' => '/^\s*Port\s+Status/',
        'columns' => [
            'name' => ['start' => 0, 'length' => 10],
            'status' => ['start' => 10, 'length' => 8],
            'speed' => ['start' => 18, 'length' => 8],
            'description' => ['start' => 26],
        ],
    ]);

    expect($rows)->toBe([
        ['name' => 'gei_1/3/1', 'status' => 'up', 'speed' => '1000M', 'description' => 'Uplink Core'],
        ['name' => 'gei_1/3/2', 'status' => 'down', 'speed' => '1000M', 'description' => 'Backup Link'],
    ]);
});

<?php

use App\Domain\Olt\Parsers\ColumnParser;
use App\Domain\Olt\Parsers\LinesParser;
use App\Domain\Olt\Parsers\ParserFactory;
use App\Domain\Olt\Parsers\RegexParser;
use App\Domain\Olt\Parsers\RegexTableParser;

test('LinesParser maps each matching line to named fields', function () {
    $output = <<<'TXT'
    # Alarms
    2026-11-27 08:00:00 [MAJOR] 1/1/1:2 LOSi
    2026-11-27 08:01:00 [CRITICAL] 1/1/2:5 DyingGasp
    TXT;

    $parser = new LinesParser;

    $rows = $parser->parse($output, [
        'skip_patterns' => ['/^#/'],
        'pattern' => '/^(?<occurred_at>\S+\s+\S+)\s+\[(?<severity>\w+)\]\s+(?<source>\S+)\s+(?<message>.+)$/',
    ]);

    expect($rows)->toBe([
        [
            'occurred_at' => '2026-11-27 08:00:00',
            'severity' => 'MAJOR',
            'source' => '1/1/1:2',
            'message' => 'LOSi',
        ],
        [
            'occurred_at' => '2026-11-27 08:01:00',
            'severity' => 'CRITICAL',
            'source' => '1/1/2:5',
            'message' => 'DyingGasp',
        ],
    ]);
});

test('ParserFactory resolves all supported types and throws on unknown type', function () {
    $factory = new ParserFactory;

    expect($factory->make('regex'))->toBeInstanceOf(RegexParser::class)
        ->and($factory->make('regex_table'))->toBeInstanceOf(RegexTableParser::class)
        ->and($factory->make('column'))->toBeInstanceOf(ColumnParser::class)
        ->and($factory->make('lines'))->toBeInstanceOf(LinesParser::class);

    expect(fn () => $factory->make('xml'))
        ->toThrow(InvalidArgumentException::class, 'Unknown parser type: xml');
});

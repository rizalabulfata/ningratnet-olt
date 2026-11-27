<?php

namespace App\Domain\Olt\Parsers;

use InvalidArgumentException;

class ParserFactory
{
    /**
     * @return array<int, string>
     */
    public function supportedTypes(): array
    {
        return ['regex', 'regex_table', 'column', 'lines'];
    }

    public function make(string $type): Parser
    {
        return match ($type) {
            'regex' => new RegexParser,
            'regex_table' => new RegexTableParser,
            'column' => new ColumnParser,
            'lines' => new LinesParser,
            default => throw new InvalidArgumentException("Unknown parser type: {$type}"),
        };
    }

    /**
     * @param  array<string, mixed>  $parserConfig
     * @return array<int|string, mixed>
     */
    public function parse(string $output, array $parserConfig): array
    {
        $type = $parserConfig['type'] ?? null;

        if (! is_string($type) || $type === '') {
            throw new InvalidArgumentException('Parser configuration must specify a non-empty "type".');
        }

        return $this->make($type)->parse($output, $parserConfig);
    }
}

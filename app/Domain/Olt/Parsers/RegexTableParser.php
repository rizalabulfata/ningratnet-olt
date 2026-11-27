<?php

namespace App\Domain\Olt\Parsers;

use InvalidArgumentException;

class RegexTableParser implements Parser
{
    /**
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function parse(string $output, array $config): array
    {
        $pattern = $config['pattern'] ?? null;

        if (! is_string($pattern) || $pattern === '') {
            throw new InvalidArgumentException('RegexTableParser requires a "pattern" in config.');
        }

        if (@preg_match($pattern, '') === false) {
            throw new InvalidArgumentException("Invalid regex pattern: {$pattern}");
        }

        /** @var array<string, string> $casts */
        $casts = is_array($config['casts'] ?? null) ? $config['casts'] : [];

        /** @var array<int, string> $skipPatterns */
        $skipPatterns = is_array($config['skip_patterns'] ?? null) ? $config['skip_patterns'] : [];

        $filtered = $this->filterLines($output, $skipPatterns);

        if (preg_match_all($pattern, $filtered, $matches, PREG_SET_ORDER) === false) {
            return [];
        }

        $rows = [];

        foreach ($matches as $match) {
            $row = [];

            foreach ($match as $key => $value) {
                if (is_string($key)) {
                    $row[$key] = FieldCaster::cast($value, $casts[$key] ?? 'string');
                }
            }

            if ($row !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, string>  $skipPatterns
     */
    private function filterLines(string $output, array $skipPatterns): string
    {
        if ($skipPatterns === []) {
            return $output;
        }

        $lines = preg_split('/\r?\n/', $output) ?: [];
        $kept = [];

        foreach ($lines as $line) {
            $skip = false;

            foreach ($skipPatterns as $skipPattern) {
                if ($skipPattern !== '' && preg_match($skipPattern, $line) === 1) {
                    $skip = true;

                    break;
                }
            }

            if (! $skip) {
                $kept[] = $line;
            }
        }

        return implode("\n", $kept);
    }
}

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
            $row = $this->extractRow($match, $casts);

            if ($row !== []) {
                $rows[] = $row;
            }
        }

        $mergeBy = $config['merge_by'] ?? null;
        $enrichPatterns = $config['enrich_patterns'] ?? null;

        if (is_string($mergeBy) && $mergeBy !== '' && is_array($enrichPatterns) && $enrichPatterns !== []) {
            $rows = $this->enrichRows($rows, $filtered, $mergeBy, $enrichPatterns, $casts);
        }

        return $rows;
    }

    /**
     * @param  array<int|string, string>  $match
     * @param  array<string, string>  $casts
     * @return array<string, mixed>
     */
    private function extractRow(array $match, array $casts): array
    {
        $row = [];

        foreach ($match as $key => $value) {
            if (is_string($key)) {
                $row[$key] = FieldCaster::cast($value, $casts[$key] ?? 'string');
            }
        }

        return $row;
    }

    /**
     * Enrich existing rows with named captures from secondary patterns without adding new rows.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, mixed>  $enrichPatterns
     * @param  array<string, string>  $casts
     * @return array<int, array<string, mixed>>
     */
    private function enrichRows(
        array $rows,
        string $filteredOutput,
        string $mergeBy,
        array $enrichPatterns,
        array $casts,
    ): array {
        $indexed = [];
        $keyOrder = [];

        foreach ($rows as $row) {
            $key = $row[$mergeBy] ?? null;

            if (! is_scalar($key) || (string) $key === '') {
                continue;
            }

            $keyStr = (string) $key;
            $indexed[$keyStr] = $row;
            $keyOrder[] = $keyStr;
        }

        foreach ($enrichPatterns as $enrichPattern) {
            if (! is_string($enrichPattern) || $enrichPattern === '') {
                continue;
            }

            if (@preg_match($enrichPattern, '') === false) {
                throw new InvalidArgumentException("Invalid enrich regex pattern: {$enrichPattern}");
            }

            if (preg_match_all($enrichPattern, $filteredOutput, $matches, PREG_SET_ORDER) === false) {
                continue;
            }

            foreach ($matches as $match) {
                $extra = $this->extractRow($match, $casts);
                $key = $extra[$mergeBy] ?? null;

                if (! is_scalar($key) || ! isset($indexed[(string) $key])) {
                    continue;
                }

                $keyStr = (string) $key;

                foreach ($extra as $field => $val) {
                    if ($field !== $mergeBy && $val !== null && $val !== '') {
                        $indexed[$keyStr][$field] = $val;
                    }
                }
            }
        }

        return array_map(static fn (string $k): array => $indexed[$k], $keyOrder);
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

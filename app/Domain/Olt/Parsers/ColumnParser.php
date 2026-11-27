<?php

namespace App\Domain\Olt\Parsers;

use InvalidArgumentException;

class ColumnParser implements Parser
{
    /**
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function parse(string $output, array $config): array
    {
        $columns = $config['columns'] ?? null;

        if (! is_array($columns) || $columns === []) {
            throw new InvalidArgumentException('ColumnParser requires a non-empty "columns" config.');
        }

        $mode = is_string($config['mode'] ?? null) ? $config['mode'] : 'whitespace';
        $delimiter = is_string($config['delimiter'] ?? null) ? $config['delimiter'] : '/\s+/';
        $headerPattern = is_string($config['header_pattern'] ?? null) ? $config['header_pattern'] : null;

        /** @var array<int, string> $skipPatterns */
        $skipPatterns = is_array($config['skip_patterns'] ?? null) ? $config['skip_patterns'] : [];

        /** @var array<string, string> $casts */
        $casts = is_array($config['casts'] ?? null) ? $config['casts'] : [];

        $lines = preg_split('/\r?\n/', $output) ?: [];
        $headerFound = $headerPattern === null || $headerPattern === '';
        $rows = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '') {
                continue;
            }

            if (! $headerFound) {
                if (preg_match($headerPattern, $line) === 1) {
                    $headerFound = true;
                }

                continue;
            }

            if ($this->shouldSkip($line, $skipPatterns)) {
                continue;
            }

            $row = $mode === 'fixed'
                ? $this->parseFixedLine($line, $columns, $casts)
                : $this->parseWhitespaceLine($trimmed, $delimiter, $columns, $casts);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, string>  $skipPatterns
     */
    private function shouldSkip(string $line, array $skipPatterns): bool
    {
        foreach ($skipPatterns as $pattern) {
            if ($pattern !== '' && preg_match($pattern, $line) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int|string, mixed>  $columns
     * @param  array<string, string>  $casts
     * @return array<string, mixed>|null
     */
    private function parseWhitespaceLine(string $trimmedLine, string $delimiter, array $columns, array $casts): ?array
    {
        $parts = preg_split($delimiter, $trimmedLine);

        if (! is_array($parts) || $parts === []) {
            return null;
        }

        $row = [];
        $position = 0;

        foreach ($columns as $key => $definition) {
            if (is_int($key) && is_string($definition)) {
                $name = $definition;
                $index = $position;
                $type = $casts[$name] ?? 'string';
            } elseif (is_string($key) && is_array($definition)) {
                $name = $key;
                $index = (int) ($definition['index'] ?? $position);
                $type = (string) ($definition['type'] ?? $casts[$name] ?? 'string');
            } else {
                $position++;

                continue;
            }

            $row[$name] = FieldCaster::cast($parts[$index] ?? null, $type);
            $position++;
        }

        return $row === [] ? null : $row;
    }

    /**
     * @param  array<int|string, mixed>  $columns
     * @param  array<string, string>  $casts
     * @return array<string, mixed>|null
     */
    private function parseFixedLine(string $line, array $columns, array $casts): ?array
    {
        $row = [];

        foreach ($columns as $name => $definition) {
            if (! is_string($name) || ! is_array($definition)) {
                continue;
            }

            $start = (int) ($definition['start'] ?? 0);
            $length = isset($definition['length']) ? (int) $definition['length'] : null;
            $type = (string) ($definition['type'] ?? $casts[$name] ?? 'string');

            $slice = $length === null
                ? substr($line, $start)
                : substr($line, $start, $length);

            $row[$name] = FieldCaster::cast($slice, $type);
        }

        return $row === [] ? null : $row;
    }
}

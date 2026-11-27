<?php

namespace App\Domain\Olt\Parsers;

use InvalidArgumentException;

class LinesParser implements Parser
{
    /**
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function parse(string $output, array $config): array
    {
        $pattern = $config['pattern'] ?? null;

        if (! is_string($pattern) || $pattern === '') {
            throw new InvalidArgumentException('LinesParser requires a "pattern" in config.');
        }

        if (@preg_match($pattern, '') === false) {
            throw new InvalidArgumentException("Invalid regex pattern: {$pattern}");
        }

        /** @var array<string, string> $casts */
        $casts = is_array($config['casts'] ?? null) ? $config['casts'] : [];

        /** @var array<int, string> $skipPatterns */
        $skipPatterns = is_array($config['skip_patterns'] ?? null) ? $config['skip_patterns'] : [];

        $lines = preg_split('/\r?\n/', $output) ?: [];
        $rows = [];

        foreach ($lines as $line) {
            if (trim($line) === '' || $this->shouldSkip($line, $skipPatterns)) {
                continue;
            }

            if (preg_match($pattern, $line, $matches) === 1) {
                $row = [];

                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $row[$key] = FieldCaster::cast($value, $casts[$key] ?? 'string');
                    }
                }

                if ($row !== []) {
                    $rows[] = $row;
                }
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
}

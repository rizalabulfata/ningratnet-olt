<?php

namespace App\Domain\Olt\Parsers;

use InvalidArgumentException;

class RegexParser implements Parser
{
    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function parse(string $output, array $config): array
    {
        /** @var array<string, string> $casts */
        $casts = is_array($config['casts'] ?? null) ? $config['casts'] : [];

        if (isset($config['fields']) && is_array($config['fields'])) {
            return $this->parseFields($output, $config['fields'], $casts);
        }

        $pattern = $config['pattern'] ?? null;

        if (! is_string($pattern) || $pattern === '') {
            throw new InvalidArgumentException('RegexParser requires either "fields" or "pattern" in config.');
        }

        $this->assertValidRegex($pattern);

        $result = [];

        if (preg_match($pattern, $output, $matches) === 1) {
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $result[$key] = FieldCaster::cast($value, $casts[$key] ?? 'string');
                }
            }
        }

        foreach ($casts as $field => $type) {
            if (! array_key_exists($field, $result)) {
                $result[$field] = null;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $casts
     * @return array<string, mixed>
     */
    private function parseFields(string $output, array $fields, array $casts): array
    {
        $result = [];

        foreach ($fields as $field => $definition) {
            $pattern = is_array($definition) ? ($definition['pattern'] ?? null) : $definition;
            $type = is_array($definition) ? (string) ($definition['type'] ?? $casts[$field] ?? 'string') : ($casts[$field] ?? 'string');

            if (! is_string($pattern) || $pattern === '') {
                $result[$field] = null;

                continue;
            }

            $this->assertValidRegex($pattern);

            if (preg_match($pattern, $output, $matches) === 1) {
                $raw = $matches[$field] ?? $matches[1] ?? $matches[0];
                $result[$field] = FieldCaster::cast($raw, $type);
            } else {
                $result[$field] = null;
            }
        }

        return $result;
    }

    private function assertValidRegex(string $pattern): void
    {
        if (@preg_match($pattern, '') === false) {
            throw new InvalidArgumentException("Invalid regex pattern: {$pattern}");
        }
    }
}

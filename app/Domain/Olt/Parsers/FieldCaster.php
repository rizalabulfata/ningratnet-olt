<?php

namespace App\Domain\Olt\Parsers;

final class FieldCaster
{
    public static function cast(mixed $value, string $type = 'string'): mixed
    {
        if ($value === null) {
            return null;
        }

        $trimmed = is_string($value) ? trim($value) : $value;

        if ($trimmed === '') {
            return null;
        }

        return match ($type) {
            'int', 'integer' => is_numeric($trimmed) ? (int) $trimmed : null,
            'float', 'double' => is_numeric($trimmed) ? (float) $trimmed : null,
            'bool', 'boolean' => filter_var($trimmed, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            default => (string) $trimmed,
        };
    }
}

<?php

namespace App\Enums;

enum DeviceType: string
{
    case Olt = 'olt';
    case Switch = 'switch';

    public function label(): string
    {
        return match ($this) {
            self::Olt => 'OLT',
            self::Switch => 'Switch',
        };
    }
}

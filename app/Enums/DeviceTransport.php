<?php

namespace App\Enums;

enum DeviceTransport: string
{
    case Telnet = 'telnet';
    case Web = 'web';

    public function label(): string
    {
        return match ($this) {
            self::Telnet => 'Telnet',
            self::Web => 'Web (HTTP)',
        };
    }
}

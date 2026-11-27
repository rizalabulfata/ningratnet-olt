<?php

namespace App\Enums;

enum TelegramUserRole: string
{
    case Admin = 'admin';
    case Technician = 'technician';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Technician => 'Technician',
            self::Viewer => 'Viewer',
        };
    }
}

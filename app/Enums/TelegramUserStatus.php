<?php

namespace App\Enums;

enum TelegramUserStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Active => 'Active',
            self::Blocked => 'Blocked',
        };
    }
}

<?php

namespace App\Academic\Enums;

enum RoomStatus: string
{
    use TemplateWord;

    case Active = 'active';
    case Renovation = 'renovation';
    case Unused = 'unused';

    public function word(): string
    {
        return match ($this) {
            self::Active => 'aktif',
            self::Renovation => 'renovasi',
            self::Unused => 'tidak dipakai',
        };
    }
}

<?php

namespace App\Academic\Enums;

enum RoomType: string
{
    use TemplateWord;

    case Classroom = 'classroom';
    case Auditorium = 'auditorium';
    case ComputerLab = 'computer_lab';
    case Laboratory = 'laboratory';
    case Studio = 'studio';
    case Meeting = 'meeting';
    case Field = 'field';
    case Other = 'other';

    public function word(): string
    {
        return match ($this) {
            self::Classroom => 'kelas',
            self::Auditorium => 'auditorium',
            self::ComputerLab => 'lab komputer',
            self::Laboratory => 'laboratorium',
            self::Studio => 'studio',
            self::Meeting => 'rapat',
            self::Field => 'lapangan',
            self::Other => 'lainnya',
        };
    }
}

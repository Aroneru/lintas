<?php

namespace App\Scheduling\Enums;

use App\Academic\Enums\TemplateWord;

enum ClassKind: string
{
    use TemplateWord;

    case Lecture = 'lecture';
    case Practical = 'practical';
    case Recitation = 'recitation';

    public function word(): string
    {
        return match ($this) {
            self::Lecture => 'kuliah',
            self::Practical => 'praktikum',
            self::Recitation => 'responsi',
        };
    }
}

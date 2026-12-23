<?php

namespace App\Academic\Enums;

/**
 * Whether you can get to a room without stairs. "Unknown" is an answer of its
 * own, so nobody in a wheelchair is sent to a room because of a guess.
 */
enum StepFree: string
{
    use TemplateWord;

    case Yes = 'yes';
    case No = 'no';
    case Unknown = 'unknown';

    public function word(): string
    {
        return match ($this) {
            self::Yes => 'ya',
            self::No => 'tidak',
            self::Unknown => 'tidak tahu',
        };
    }
}

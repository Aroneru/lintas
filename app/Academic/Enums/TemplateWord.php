<?php

namespace App\Academic\Enums;

/**
 * For enums that people fill in as a word in the Excel template.
 */
trait TemplateWord
{
    /** The word in the template, always Indonesian and in lowercase. */
    abstract public function word(): string;

    public static function fromWord(string $word): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->word() === $word) {
                return $case;
            }
        }

        return null;
    }
}

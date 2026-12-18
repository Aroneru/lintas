<?php

namespace App\Academic\Enums;

/**
 * For enums that people fill in as a word in the Excel template.
 */
trait TemplateWord
{
    /** The word in the template, always Indonesian and in lowercase. */
    abstract public function word(): string;

    /** @return list<string> */
    public static function words(): array
    {
        return array_map(fn (self $case): string => $case->word(), self::cases());
    }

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

<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Text that people typed or that comes from a link.
 */
final class Text
{
    /**
     * Without spaces at the ends or double ones. Anything that isn't text
     * counts as empty.
     */
    public static function clean(mixed $value): string
    {
        return is_string($value) ? Str::squish(mb_scrub($value)) : '';
    }

    /**
     * "AC, proyektor" as a list, without empty or repeated parts.
     *
     * @return list<string>
     */
    public static function split(mixed $value): array
    {
        $parts = is_string($value) ? preg_split('/[,;\n]/', $value) : false;

        return array_values(collect($parts ?: [])
            ->map(self::clean(...))
            ->reject('')
            ->unique(Str::lower(...))
            ->all());
    }

    /** For "ilike": finds this text anywhere, with % and _ as normal characters. */
    public static function containing(string $text): string
    {
        return '%'.addcslashes($text, '%_\\').'%';
    }
}

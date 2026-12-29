<?php

namespace App\Scheduling;

use App\Support\Text;
use App\Validation\Weeks;
use Illuminate\Support\Str;

/**
 * Weeks as people write them: "1-7, 9", "ganjil" or "genap".
 */
final class WeekText
{
    /**
     * @return int|null Null if it isn't clear, or if a week has no classes. "1-14" could mean the first 14 weeks
     *                  of the calendar, with UTS, or all 14 weeks with classes
     */
    public static function read(string $text): ?int
    {
        $text = Str::lower(Text::clean($text));

        if ($text === 'ganjil' || $text === 'genap') {
            $rest = $text === 'ganjil' ? 1 : 0;

            return Weeks::of(array_values(array_filter(Weeks::list(Weeks::ALL), fn (int $week): bool => $week % 2 === $rest)));
        }

        $weeks = 0;
        foreach (preg_split('/[,;]/', $text) ?: [] as $part) {
            if (preg_match('/^(\d{1,2})(?: ?[-–] ?(\d{1,2}))?$/u', trim($part), $match) !== 1) {
                return null;
            }

            $first = (int) $match[1];
            $last = (int) ($match[2] ?? $first);
            if ($first > $last) {
                return null;
            }

            $weeks |= Weeks::of(range($first, $last));
        }

        return ($weeks & ~Weeks::ALL) === 0 && $weeks !== 0 ? $weeks : null;
    }

    public static function write(int $weeks): string
    {
        $parts = [];
        $start = $end = null;

        foreach ([...Weeks::list($weeks), null] as $week) {
            if ($end !== null && $week === $end + 1) {
                $end = $week;

                continue;
            }

            if ($start !== null && $end !== null) {
                array_push($parts, ...match (true) {
                    $end - $start > 1 => ["{$start}–{$end}"],
                    $end > $start => [(string) $start, (string) $end],
                    default => [(string) $start],
                });
            }

            $start = $end = $week;
        }

        return implode(', ', $parts);
    }
}

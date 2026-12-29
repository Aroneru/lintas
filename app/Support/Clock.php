<?php

namespace App\Support;

/**
 * Times of a day, such as "08:30", as minutes since midnight and back.
 */
final class Clock
{
    public static function minutes(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }

    public static function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * A time as people write it: "08:30", "08.30" or "8". Null if it isn't
     * clear.
     */
    public static function read(string $text): ?int
    {
        // Excel can take "8.30" for a number, and then it keeps "8.3".
        $text = preg_replace('/^(\d{1,2})\.([0-5])$/', '$1.${2}0', $text);

        if (preg_match('/^(\d{1,2})(?:[.:]([0-5]\d)(?:[.:][0-5]\d)?)?$/', (string) $text, $match) !== 1) {
            return null;
        }

        $minutes = (int) $match[1] * 60 + (int) ($match[2] ?? 0);

        return $minutes <= 1440 ? $minutes : null;
    }
}

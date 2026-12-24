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
}

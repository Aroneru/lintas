<?php

namespace App\Validation;

/**
 * Weeks of a semester as one number, with a bit for each week. Classes meet
 * in the same week if their numbers have a bit in common.
 */
final class Weeks
{
    /** 1 to 7 and 9 to 15, as in IPB's calendar. UTS is in week 8 and UAS in week 16. */
    public const int ALL = 0b1111_1110_1111_1110;

    /**
     * @param  list<int>  $weeks
     */
    public static function of(array $weeks): int
    {
        return array_reduce($weeks, fn (int $all, int $week): int => $all | 1 << $week, 0);
    }

    /** @return list<int> */
    public static function list(int $weeks): array
    {
        $list = [];
        for ($week = 0; $weeks >> $week > 0; $week++) {
            if ($weeks >> $week & 1) {
                $list[] = $week;
            }
        }

        return $list;
    }
}

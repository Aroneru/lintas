<?php

namespace App\Validation;

/**
 * A time of the week when something isn't possible.
 */
final readonly class Block
{
    /**
     * @param  int  $day  From 1 for Monday to 7 for Sunday
     * @param  int  $from  In minutes since midnight
     * @param  int  $weeks  See Weeks
     */
    public function __construct(public int $day, public int $from, public int $until, public int $weeks = Weeks::ALL) {}

    /**
     * The weeks in which a class is planned at this time.
     *
     * @param  int  $weeks  Only look at these
     */
    public function weeksOf(Session $class, int $weeks): int
    {
        return $class->day === $this->day && $class->meets($this->from, $this->until) ? $weeks & $this->weeks : 0;
    }
}

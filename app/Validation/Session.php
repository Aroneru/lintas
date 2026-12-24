<?php

namespace App\Validation;

/**
 * A class that meets every week, as the validator sees it: only numbers.
 */
final readonly class Session
{
    /**
     * @param  int|null  $day  From 1 for Monday to 7 for Sunday. Null if the class has no time yet
     * @param  int  $start  In minutes since midnight
     * @param  int  $weeks  See Weeks
     * @param  int|null  $room  Null for online classes, classes in the field, and classes without a room yet
     * @param  int|null  $zone  Where a class in the field is
     * @param  int|null  $size  How many students. Null if nobody knows
     * @param  list<string>  $types  The types of room that fit. Empty for every type
     * @param  list<int>  $facilities  What the room must have
     * @param  list<int>  $groups
     * @param  array<int, int>  $lecturers  The weeks in which each lecturer comes
     */
    public function __construct(
        public int $id,
        public ?int $day,
        public int $start,
        public int $minutes,
        public int $weeks = Weeks::ALL,
        public ?int $room = null,
        public ?int $zone = null,
        public bool $online = false,
        public ?int $size = null,
        public array $types = [],
        public array $facilities = [],
        public array $groups = [],
        public array $lecturers = [],
    ) {}

    public function end(): int
    {
        return $this->start + $this->minutes;
    }

    /** Whether a time of the same day is in the way. One minute is enough. */
    public function meets(int $from, int $until): bool
    {
        return $this->start < $until && $this->end() > $from;
    }
}

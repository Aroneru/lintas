<?php

namespace App\Validation;

/**
 * What is wrong with a class, or with two classes together, and for whom.
 */
final readonly class Violation
{
    /**
     * @param  Session|null  $second  The later class
     * @param  int  $weeks  See Weeks
     * @param  array{int, int}|null  $period  What is in the way: the break, the closed time or the time that two classes share.
     *                                        For people on their way, the free time that they have
     * @param  int|null  $trip  In minutes, without the buffer
     * @param  bool  $peak  Whether the trip starts in peak hours
     * @param  list<int>  $groups
     * @param  list<int>  $lecturers
     */
    public function __construct(
        public Rule $rule,
        public Session $first,
        public ?Session $second,
        public int $weeks,
        public ?array $period = null,
        public ?int $trip = null,
        public ?int $buffer = null,
        public bool $peak = false,
        public array $groups = [],
        public array $lecturers = [],
    ) {}

    public function level(): Level
    {
        return match (true) {
            $this->rule === Rule::TravelUnknown => Level::Unknown,
            $this->rule === Rule::TravelTooShort && $this->trip <= $this->gap() => Level::Tight,
            default => Level::Broken,
        };
    }

    /** The free minutes between two classes. */
    public function gap(): ?int
    {
        return $this->rule->isMove() && $this->period !== null ? $this->period[1] - $this->period[0] : null;
    }

    /** The minutes that are missing for the trip and the buffer. */
    public function shortfall(): ?int
    {
        return $this->trip === null || $this->buffer === null ? null : max(0, $this->trip + $this->buffer - (int) $this->gap());
    }
}

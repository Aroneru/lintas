<?php

namespace App\Travel;

/**
 * The time that people need between two classes: the trip, and some minutes
 * extra because a class ends late or a driver doesn't come at once.
 */
final readonly class RequiredGap
{
    public function __construct(public Trip $trip, public int $buffer) {}

    public function minutes(): int
    {
        return $this->trip->minutes() + $this->buffer;
    }
}

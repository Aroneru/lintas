<?php

namespace App\Travel;

use App\Travel\Enums\Mode;
use App\Travel\Enums\Origin;

/**
 * How long it takes from door to door, and how we know.
 */
final readonly class Trip
{
    /**
     * @param  non-empty-list<Part>  $parts
     * @param  bool  $otherWay  Whether someone entered this walk for the other direction
     */
    public function __construct(
        public Mode $mode,
        public Origin $origin,
        public array $parts,
        public bool $otherWay = false,
    ) {}

    /**
     * Always the sum of the parts, so they can't disagree.
     */
    public function minutes(): int
    {
        return array_sum(array_column($this->parts, 'minutes'));
    }
}

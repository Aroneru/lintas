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

    /**
     * In the form that pages need.
     *
     * @return array{mode: Mode, origin: Origin, minutes: int, other_way: bool, parts: non-empty-list<Part>}
     */
    public function describe(): array
    {
        return [
            'mode' => $this->mode,
            'origin' => $this->origin,
            'minutes' => $this->minutes(),
            'other_way' => $this->otherWay,
            'parts' => $this->parts,
        ];
    }
}

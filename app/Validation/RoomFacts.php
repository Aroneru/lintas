<?php

namespace App\Validation;

final readonly class RoomFacts
{
    /**
     * @param  int|null  $zone  Null if nobody knows in which zone the building is
     * @param  list<int>  $facilities
     * @param  bool  $closed  Whether the room can't be used at all
     * @param  list<Block>  $blocked
     */
    public function __construct(
        public int $campus,
        public ?int $zone,
        public int $seats,
        public string $type,
        public array $facilities = [],
        public bool $closed = false,
        public array $blocked = [],
    ) {}
}

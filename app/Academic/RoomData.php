<?php

namespace App\Academic;

use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;

/**
 * Everything someone can fill in about a room, whether it comes from the
 * form, an Excel file or the seed data.
 */
final readonly class RoomData
{
    /**
     * @param  list<string>  $facilities
     * @param  list<string>  $aliases  Other codes for the same room
     */
    public function __construct(
        public string $code,
        public int $buildingId,
        public int $floor,
        public int $capacity,
        public RoomType $type,
        public StepFree $stepFree = StepFree::Unknown,
        public RoomStatus $status = RoomStatus::Active,
        public array $facilities = [],
        public array $aliases = [],
        public ?string $managedBy = null,
        public ?string $note = null,
    ) {}
}

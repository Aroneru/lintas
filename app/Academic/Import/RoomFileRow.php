<?php

namespace App\Academic\Import;

use App\Academic\Models\Room;
use App\Academic\RoomData;
use App\Gis\Models\Building;

/**
 * What one row of a file means.
 */
final readonly class RoomFileRow
{
    /**
     * @param  array<string, string>  $errors  By column. With errors there is no data
     * @param  Room|null  $room  The room that has this code now
     * @param  list<array{field: string, old: mixed, new: mixed}>  $changes  For a room that exists
     */
    public function __construct(
        public int $number,
        public string $code,
        public array $errors = [],
        public ?RoomData $data = null,
        public ?Building $building = null,
        public ?Room $room = null,
        public array $changes = [],
    ) {}

    public function action(): RoomFileAction
    {
        return match (true) {
            $this->data === null => RoomFileAction::Refuse,
            $this->room === null => RoomFileAction::Create,
            $this->changes !== [] => RoomFileAction::Update,
            default => RoomFileAction::Nothing,
        };
    }
}

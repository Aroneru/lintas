<?php

namespace App\Academic\Import;

/**
 * What would happen if a file was saved now.
 */
final readonly class RoomFileReport
{
    /**
     * @param  list<RoomFileRow>  $rows
     * @param  list<string>  $newFacilities  Nobody used these before, so they may be spelling mistakes
     */
    public function __construct(
        public array $rows,
        public array $newFacilities = [],
    ) {}

    /** @return list<RoomFileRow> */
    public function rows(RoomFileAction $action): array
    {
        return array_values(array_filter($this->rows, fn (RoomFileRow $row): bool => $row->action() === $action));
    }

    /**
     * Two reports with the same fingerprint do exactly the same. Someone who
     * agreed to one of them has also agreed to the other.
     */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode(array_map(
            fn (RoomFileRow $row): array => [$row->number, $row->errors, $row->data?->values(), $row->room?->id, $row->changes],
            $this->rows,
        ), JSON_THROW_ON_ERROR));
    }
}

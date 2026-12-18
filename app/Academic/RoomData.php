<?php

namespace App\Academic;

use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use Illuminate\Validation\Rule;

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

    /**
     * Whether the values can be right. Whether a code is free is up to SaveRoom.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:40'],
            'building_id' => ['required', 'integer', Rule::exists('buildings', 'id')],
            'floor' => ['required', 'integer', 'between:-5,60'],
            'capacity' => ['required', 'integer', 'between:1,5000'],
            'type' => ['required', Rule::enum(RoomType::class)],
            'step_free' => ['required', Rule::enum(StepFree::class)],
            'status' => ['required', Rule::enum(RoomStatus::class)],
            'facilities' => ['array', 'max:40'],
            'facilities.*' => ['string', 'max:60'],
            'aliases' => ['array', 'max:20'],
            'aliases.*' => ['string', 'max:40'],
            'managed_by' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values  Checked with rules()
     */
    public static function from(array $values): self
    {
        return new self(
            code: $values['code'],
            buildingId: (int) $values['building_id'],
            floor: (int) $values['floor'],
            capacity: (int) $values['capacity'],
            type: RoomType::from($values['type']),
            stepFree: StepFree::from($values['step_free']),
            status: RoomStatus::from($values['status']),
            facilities: $values['facilities'] ?? [],
            aliases: $values['aliases'] ?? [],
            managedBy: $values['managed_by'] ?? null,
            note: $values['note'] ?? null,
        );
    }
}

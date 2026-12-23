<?php

namespace App\Academic;

use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use App\Academic\Models\Facility;
use App\Academic\Models\Room;
use App\Academic\Models\RoomAlias;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Everything someone can fill in about a room, whether it comes from the
 * form, an Excel file or the seed data.
 */
final readonly class RoomData
{
    /** @var list<string> */
    public array $facilities;

    /** @var list<string> Other codes for the same room */
    public array $aliases;

    /**
     * @param  list<string>  $facilities
     * @param  list<string>  $aliases
     */
    public function __construct(
        public string $code,
        public int $buildingId,
        public int $floor,
        public int $capacity,
        public RoomType $type,
        public StepFree $stepFree = StepFree::Unknown,
        public RoomStatus $status = RoomStatus::Active,
        array $facilities = [],
        array $aliases = [],
        public ?string $managedBy = null,
        public ?string $note = null,
    ) {
        // Always in the same order and without repeats, so they can be compared.
        $this->facilities = self::sorted($facilities);
        $this->aliases = self::sorted(array_filter(
            $aliases,
            fn (string $alias): bool => Str::lower($alias) !== Str::lower($code),
        ));
    }

    /** What a room has now. */
    public static function of(Room $room): self
    {
        return new self(
            code: $room->code,
            buildingId: $room->building_id,
            floor: $room->floor,
            capacity: $room->capacity,
            type: $room->type,
            stepFree: $room->step_free,
            status: $room->status,
            facilities: array_values($room->facilities->map(fn (Facility $facility): string => $facility->name)->all()),
            aliases: array_values($room->aliases->map(fn (RoomAlias $alias): string => $alias->code)->all()),
            managedBy: $room->managed_by,
            note: $room->note,
        );
    }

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

    /**
     * @return array<string, int|string|list<string>|null> With the names in rules()
     */
    public function values(): array
    {
        return [
            'code' => $this->code,
            'building_id' => $this->buildingId,
            'floor' => $this->floor,
            'capacity' => $this->capacity,
            'type' => $this->type->value,
            'step_free' => $this->stepFree->value,
            'status' => $this->status->value,
            'facilities' => $this->facilities,
            'aliases' => $this->aliases,
            'managed_by' => $this->managedBy,
            'note' => $this->note,
        ];
    }

    /**
     * @param  array<int, string>  $names
     * @return list<string>
     */
    private static function sorted(array $names): array
    {
        $names = collect($names)->unique(fn (string $name): string => Str::lower($name))->all();
        natcasesort($names);

        return array_values($names);
    }
}

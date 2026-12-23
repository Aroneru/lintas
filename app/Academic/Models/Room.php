<?php

namespace App\Academic\Models;

use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use App\ChangeLog\Recorded;
use App\Gis\Models\Building;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $building_id
 * @property string $code
 * @property int $floor
 * @property int $capacity
 * @property RoomType $type
 * @property StepFree $step_free
 * @property RoomStatus $status
 * @property string|null $managed_by
 * @property string|null $note Only for room managers
 * @property bool $synthetic Invented for development, not a real IPB room
 * @property Carbon $updated_at
 * @property-read Building $building
 * @property-read Collection<int, Facility> $facilities
 * @property-read Collection<int, RoomAlias> $aliases
 * @property-read Collection<int, RoomBlock> $blocks
 */
#[UseFactory(RoomFactory::class)]
class Room extends Model implements Recorded
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    /** Codes of invented rooms start with this, and real ones never do. */
    public const SYNTHETIC_PREFIX = 'SIN-';

    protected $guarded = [];

    protected $attributes = ['synthetic' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => RoomType::class,
            'step_free' => StepFree::class,
            'status' => RoomStatus::class,
            'synthetic' => 'boolean',
        ];
    }

    /** @return BelongsTo<Building, $this> */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /** @return HasMany<RoomAlias, $this> */
    public function aliases(): HasMany
    {
        return $this->hasMany(RoomAlias::class)->orderBy('code');
    }

    /** @return BelongsToMany<Facility, $this> */
    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(Facility::class)->orderBy('name');
    }

    /** @return HasMany<RoomBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(RoomBlock::class)->orderBy('starts_at');
    }

    public function recordedRelations(): array
    {
        return ['building:id,zone_id,name,code', 'building.zone:id,code', 'facilities', 'aliases', 'blocks'];
    }

    /**
     * Without the note and the reasons of blocks: people may have written a
     * name there, and the log keeps everything for two years.
     */
    public function recordedValues(): array
    {
        return [
            'code' => $this->code,
            // Buildings can share a name, and then only the number tells them apart.
            'building' => $this->building->label(),
            'building_id' => $this->building_id,
            'floor' => $this->floor,
            'capacity' => $this->capacity,
            'type' => $this->type->value,
            'step_free' => $this->step_free->value,
            'status' => $this->status->value,
            'managed_by' => $this->managed_by,
            'facilities' => $this->facilities->pluck('name')->all(),
            'aliases' => $this->aliases->pluck('code')->all(),
            'blocks' => $this->blocks
                ->map(fn (RoomBlock $block): string => $block->starts_at->toIso8601String().'/'.$block->ends_at->toIso8601String())
                ->all(),
        ];
    }

    public function recordedName(): string
    {
        return $this->code;
    }
}

<?php

namespace App\Gis\Models;

use App\ChangeLog\Recorded;
use App\Gis\Enums\ShapeSource;
use Clickbar\Magellan\Data\Geometries\MultiPolygon;
use Database\Factories\BuildingFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $campus_id
 * @property int|null $zone_id Always calculated from the shapes, see AssignZones
 * @property string|null $osm_id
 * @property string|null $name
 * @property bool $name_invented Such as "Gedung Fiktif A", see LoadPlaces
 * @property string|null $code
 * @property string|null $other_names
 * @property string|null $kind The value of the tag "building" in OpenStreetMap
 * @property int|null $levels
 * @property MultiPolygon $shape
 * @property ShapeSource $shape_source
 * @property bool $details_edited
 * @property Carbon $updated_at
 * @property-read Campus $campus
 * @property-read Zone|null $zone
 */
#[UseFactory(BuildingFactory::class)]
class Building extends Model implements Recorded
{
    /** @use HasFactory<BuildingFactory> */
    use HasFactory, HasShape;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shape' => MultiPolygon::class,
            'shape_source' => ShapeSource::class,
            'details_edited' => 'boolean',
            'name_invented' => 'boolean',
        ];
    }

    /** @return BelongsTo<Campus, $this> */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /** @return BelongsTo<Zone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /**
     * For people. There is a "Wing 7" in four zones, so the zone belongs to it.
     */
    public function label(?string $locale = null): string
    {
        $name = $this->name ?? $this->code ?? __('map.unnamed', locale: $locale);
        $zone = $this->zone->code ?? Zone::WHOLE_CAMPUS;

        return $zone === Zone::WHOLE_CAMPUS
            ? $name
            : __('buildings.in_zone', ['building' => $name, 'zone' => $zone], $locale);
    }

    /**
     * Where it is for travel times: "Dramaga FEM", or only "Dramaga" while
     * nobody knows its zone.
     */
    public function place(): string
    {
        return $this->zone === null
            ? $this->campus->shortName()
            : $this->zone->setRelation('campus', $this->campus)->label();
    }

    public function recordedRelations(): array
    {
        return [];
    }

    public function recordedValues(): array
    {
        return [
            ...$this->only(['name', 'code', 'other_names', 'levels']),
            ...$this->recordedShape(),
        ];
    }

    public function recordedName(): ?string
    {
        return $this->name ?? $this->code;
    }
}

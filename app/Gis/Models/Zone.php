<?php

namespace App\Gis\Models;

use App\ChangeLog\Recorded;
use App\Gis\Enums\ShapeSource;
use Clickbar\Magellan\Data\Geometries\MultiPolygon;
use Database\Factories\ZoneFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A part of a campus that counts as one place for travel times.
 *
 * @property int $id
 * @property int $campus_id
 * @property string $code
 * @property string $name
 * @property string|null $osm_id
 * @property MultiPolygon $shape
 * @property ShapeSource $shape_source
 * @property bool $details_edited
 * @property Carbon $updated_at
 * @property-read Campus $campus
 */
#[UseFactory(ZoneFactory::class)]
class Zone extends Model implements Recorded
{
    /** @use HasFactory<ZoneFactory> */
    use HasFactory, HasShape;

    /** The zone of a campus that isn't divided. */
    public const WHOLE_CAMPUS = 'KAMPUS';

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
        ];
    }

    /** @return BelongsTo<Campus, $this> */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /** @return HasMany<Building, $this> */
    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }

    /**
     * For people who look at zones of several campuses: "Dramaga FEM", or only
     * "Cilibende" where the campus isn't divided.
     */
    public function label(): string
    {
        $campus = $this->campus->shortName();

        return $this->code === self::WHOLE_CAMPUS ? $campus : "{$campus} {$this->code}";
    }

    /**
     * Whether people travel to the other zone between two classes. Another
     * region is too far away, and nobody travels inside a zone.
     */
    public function reaches(self $other): bool
    {
        return $this->isNot($other) && $this->campus->region === $other->campus->region;
    }

    public function recordedRelations(): array
    {
        return [];
    }

    public function recordedValues(): array
    {
        return ['code' => $this->code, 'name' => $this->name, ...$this->recordedShape()];
    }

    public function recordedName(): string
    {
        return "{$this->code} {$this->name}";
    }
}

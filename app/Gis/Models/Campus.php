<?php

namespace App\Gis\Models;

use App\ChangeLog\Recorded;
use App\Gis\Enums\Region;
use App\Gis\Enums\ShapeSource;
use Clickbar\Magellan\Data\Geometries\MultiPolygon;
use Database\Factories\CampusFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property int $sort_order
 * @property string $name
 * @property Region $region
 * @property string $city
 * @property string $address
 * @property string|null $postal_code
 * @property float|null $official_area_ha
 * @property array{id: string, en: string} $main_units
 * @property array{id: string, en: string} $current_use
 * @property string $boundary_confidence
 * @property string $source_url
 * @property Carbon $sourced_on
 * @property MultiPolygon $shape
 * @property ShapeSource $shape_source
 * @property Carbon $updated_at
 */
#[UseFactory(CampusFactory::class)]
class Campus extends Model implements Recorded
{
    /** @use HasFactory<CampusFactory> */
    use HasFactory, HasShape;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'region' => Region::class,
            'official_area_ha' => 'float',
            'main_units' => 'array',
            'current_use' => 'array',
            'sourced_on' => 'date',
            'shape' => MultiPolygon::class,
            'shape_source' => ShapeSource::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** @return HasMany<Zone, $this> */
    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class);
    }

    /** @return HasMany<Building, $this> */
    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }

    /** @return HasMany<Gate, $this> */
    public function gates(): HasMany
    {
        return $this->hasMany(Gate::class);
    }

    /** "Kampus IPB Dramaga" is Dramaga to everyone who studies there. */
    public function shortName(): string
    {
        return (string) preg_replace(['/^Kampus IPB\s+/', '/\s*\(.*\)$/'], '', $this->name);
    }

    public function recordedRelations(): array
    {
        return [];
    }

    public function recordedValues(): array
    {
        return $this->recordedShape();
    }

    public function recordedName(): string
    {
        return $this->name;
    }
}

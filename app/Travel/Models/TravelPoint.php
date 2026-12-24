<?php

namespace App\Travel\Models;

use App\Gis\Models\Building;
use App\Gis\Models\Zone;
use App\Travel\ReferencePoints;
use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where the ways from and to a zone start and end.
 *
 * @see ReferencePoints
 *
 * @property int $id
 * @property int $zone_id
 * @property int|null $building_id Null for a zone without buildings
 * @property Point $location
 * @property Carbon|null $map_date How old the streets and paths were
 * @property Carbon $calculated_at
 * @property-read Zone $zone
 * @property-read Building|null $building
 */
class TravelPoint extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location' => Point::class,
            'map_date' => 'datetime',
            'calculated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Zone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** @return BelongsTo<Building, $this> */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }
}

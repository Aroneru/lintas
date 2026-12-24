<?php

namespace App\Travel\Models;

use App\Gis\Models\Zone;
use App\Travel\Routing\Network;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The way from one zone to another. On foot that is one step. By vehicle there
 * are three: a walk to a pick-up point, the ride, and a walk to the building.
 *
 * @phpstan-type Step array{by: 'walk'|'ride', to: string|null, metres: int, seconds: int|null}
 *
 * @property int $id
 * @property int $from_zone_id
 * @property int $to_zone_id
 * @property Network $network
 * @property list<Step> $steps "to" is a pick-up point, or null for the building. Only rides have seconds
 * @property list<string> $lines One per step, as encoded polylines
 * @property-read Zone $from
 * @property-read Zone $to
 */
class TravelRoute extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'network' => Network::class,
            'steps' => 'array',
            'lines' => 'array',
        ];
    }

    /** @return BelongsTo<Zone, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'from_zone_id');
    }

    /** @return BelongsTo<Zone, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'to_zone_id');
    }
}

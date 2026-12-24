<?php

namespace App\Travel\Models;

use App\Gis\Models\Zone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For everything that belongs to the way from one zone to another.
 *
 * @mixin Model
 */
trait BetweenZones
{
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

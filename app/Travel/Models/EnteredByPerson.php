<?php

namespace App\Travel\Models;

use App\Gis\Models\Zone;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For travel times that someone entered. Only people with the right to change
 * them see who that was.
 *
 * @mixin Model
 */
trait EnteredByPerson
{
    use BetweenZones;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * From or to this zone.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function touching(Builder $query, Zone $zone): void
    {
        $query->where('from_zone_id', $zone->id)->orWhere('to_zone_id', $zone->id);
    }

    public function recordedRelations(): array
    {
        return ['from:id,campus_id,code', 'from.campus:id,name', 'to:id,campus_id,code', 'to.campus:id,name'];
    }

    public function recordedName(): string
    {
        return "{$this->from->label()} → {$this->to->label()}";
    }
}

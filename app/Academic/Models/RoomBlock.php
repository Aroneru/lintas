<?php

namespace App\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A time when a room can't be used, for example during repairs.
 *
 * @property int $id
 * @property int $room_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $reason
 * @property-read Room $room
 */
class RoomBlock extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}

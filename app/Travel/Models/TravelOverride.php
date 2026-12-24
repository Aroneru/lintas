<?php

namespace App\Travel\Models;

use App\ChangeLog\Recorded;
use App\Gis\Models\Zone;
use App\Models\User;
use App\Travel\Enums\Mode;
use Database\Factories\TravelOverrideFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A time that someone set by hand. It counts before every other value, so it
 * always has a reason.
 *
 * @property int $id
 * @property int $from_zone_id
 * @property int $to_zone_id
 * @property Mode $mode
 * @property int $minutes From door to door, outside peak hours
 * @property int|null $peak_minutes Null to add the calculated extra time
 * @property string $reason
 * @property int|null $user_id Who changed it last
 * @property Carbon $updated_at
 * @property-read Zone $from
 * @property-read Zone $to
 * @property-read User|null $user
 */
#[UseFactory(TravelOverrideFactory::class)]
class TravelOverride extends Model implements Recorded
{
    /** @use HasFactory<TravelOverrideFactory> */
    use EnteredByPerson, HasFactory;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['mode' => Mode::class, 'minutes' => 'integer', 'peak_minutes' => 'integer'];
    }

    /**
     * Without the reason: people may have written a name there, and the log
     * keeps everything for two years.
     */
    public function recordedValues(): array
    {
        return $this->only(['minutes', 'peak_minutes']);
    }
}

<?php

namespace App\Travel\Models;

use App\ChangeLog\Recorded;
use App\Gis\Models\Zone;
use App\Models\User;
use App\Travel\Enums\Mode;
use Database\Factories\TravelRunFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One trip that someone made with a watch in their hand.
 *
 * @property int $id
 * @property int $from_zone_id
 * @property int $to_zone_id
 * @property Mode $mode
 * @property Carbon $started_at Decides whether it was in peak hours
 * @property int $minutes From door to door
 * @property string|null $note
 * @property int|null $user_id
 * @property-read Zone $from
 * @property-read Zone $to
 * @property-read User|null $user
 */
#[UseFactory(TravelRunFactory::class)]
class TravelRun extends Model implements Recorded
{
    /** @use HasFactory<TravelRunFactory> */
    use EnteredByPerson, HasFactory;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['mode' => Mode::class, 'started_at' => 'datetime', 'minutes' => 'integer'];
    }

    /**
     * Without the note: people may have written a name there, and the log
     * keeps everything for two years.
     */
    public function recordedValues(): array
    {
        return ['minutes' => $this->minutes, 'started_at' => $this->started_at->toIso8601String()];
    }
}

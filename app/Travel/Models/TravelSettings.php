<?php

namespace App\Travel\Models;

use App\ChangeLog\Recorded;
use App\Travel\PeakHours;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How routes become minutes. The migration adds the only row.
 *
 * @property int $id
 * @property float $walk_kmh
 * @property int $pickup_minutes To wait for a driver, or to park
 * @property float $peak_minutes_per_km Extra time for a ride in peak hours
 * @property int $buffer_between Extra time between two campuses
 * @property int $buffer_within Extra time inside a campus
 * @property int $same_zone_minutes From one room to another in the same zone
 * @property list<int> $peak_days From 1 for Monday to 7 for Sunday
 * @property list<array{from: string, until: string}> $peak_periods
 * @property Carbon $updated_at
 */
class TravelSettings extends Model implements Recorded
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'walk_kmh' => 'float',
            'pickup_minutes' => 'integer',
            'peak_minutes_per_km' => 'float',
            'buffer_between' => 'integer',
            'buffer_within' => 'integer',
            'same_zone_minutes' => 'integer',
            'peak_days' => 'array',
            'peak_periods' => 'array',
        ];
    }

    public static function current(): self
    {
        return self::query()->sole();
    }

    public function peakHours(): PeakHours
    {
        return new PeakHours($this->peak_days, $this->peak_periods);
    }

    /**
     * Everything that people can change.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return $this->except(['id', 'created_at', 'updated_at']);
    }

    public function recordedRelations(): array
    {
        return [];
    }

    public function recordedValues(): array
    {
        return $this->values();
    }

    /**
     * There is only one.
     */
    public function recordedName(): null
    {
        return null;
    }
}

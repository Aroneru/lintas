<?php

namespace App\Scheduling\Models;

use App\ChangeLog\Recorded;
use App\Scheduling\Enums\ClassKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What every schedule has to follow. The migration adds the only row.
 *
 * @property int $id
 * @property list<int> $days With classes, from 1 for Monday to 7 for Sunday
 * @property string $opens When the first class can start, such as "07:00"
 * @property string $closes When the last class has to end
 * @property int $lecture_minutes For each SKS
 * @property int $practical_minutes For each SKS
 * @property int $recitation_minutes For each SKS
 * @property list<array{name: string, days: list<int>, from: string, until: string, active: bool}> $breaks
 * @property int $longest_walk In minutes, between two classes on one campus
 * @property Carbon $updated_at
 */
class ScheduleRules extends Model implements Recorded
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['days' => 'array', 'breaks' => 'array'];
    }

    public static function current(): self
    {
        return self::query()->sole();
    }

    /** How long a class of this many SKS takes. */
    public function minutes(ClassKind $kind, int $units): int
    {
        return $units * match ($kind) {
            ClassKind::Lecture => $this->lecture_minutes,
            ClassKind::Practical => $this->practical_minutes,
            ClassKind::Recitation => $this->recitation_minutes,
        };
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

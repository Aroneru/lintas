<?php

namespace App\Academic\Models;

use App\ChangeLog\Recorded;
use Carbon\CarbonImmutable;
use Database\Factories\TermFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A semester, with the dates of IPB's academic calendar.
 *
 * @property int $id
 * @property string $name Such as "Gasal 2026/2027"
 * @property CarbonImmutable $starts_on The first day with classes
 * @property CarbonImmutable $midterm_from UTS
 * @property CarbonImmutable $midterm_until
 * @property CarbonImmutable $finals_from UAS
 * @property CarbonImmutable $finals_until
 * @property Carbon $updated_at
 * @property-read Collection<int, Holiday> $holidays
 */
#[UseFactory(TermFactory::class)]
class Term extends Model implements Recorded
{
    /** @use HasFactory<TermFactory> */
    use HasFactory;

    /** The dates, in the order that they have to be in. */
    public const DATES = ['starts_on', 'midterm_from', 'midterm_until', 'finals_from', 'finals_until'];

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return array_fill_keys(self::DATES, 'immutable_date:Y-m-d');
    }

    /** @return HasMany<Holiday, $this> */
    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class)->orderBy('date');
    }

    public function recordedRelations(): array
    {
        return ['holidays'];
    }

    public function recordedValues(): array
    {
        return [
            'name' => $this->name,
            ...array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $this->only(self::DATES)),
            'holidays' => $this->holidays->map(fn (Holiday $holiday): string => $holiday->label())->all(),
        ];
    }

    public function recordedName(): string
    {
        return $this->name;
    }
}

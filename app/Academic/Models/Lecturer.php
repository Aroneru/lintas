<?php

namespace App\Academic\Models;

use App\ChangeLog\Recorded;
use Database\Factories\LecturerFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $code
 * @property string $name
 * @property Carbon $updated_at
 * @property-read Collection<int, LecturerTime> $times When this lecturer can't teach
 */
#[UseFactory(LecturerFactory::class)]
class Lecturer extends Model implements Recorded
{
    /** @use HasFactory<LecturerFactory> */
    use HasFactory;

    protected $guarded = [];

    /** @return HasMany<LecturerTime, $this> */
    public function times(): HasMany
    {
        return $this->hasMany(LecturerTime::class)->orderBy('day')->orderBy('from');
    }

    public function recordedRelations(): array
    {
        return ['times.term:id,name'];
    }

    /**
     * Nothing that says who it is: the log is kept for two years, also after
     * a lecturer was deleted. The change log page looks up the name.
     */
    public function recordedValues(): array
    {
        return ['times' => $this->times->map(fn (LecturerTime $time): array => [
            ...$time->only(['day', 'from', 'until']), 'term' => $time->term->name,
        ])->all()];
    }

    public function recordedName(): null
    {
        return null;
    }
}

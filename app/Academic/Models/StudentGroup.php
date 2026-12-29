<?php

namespace App\Academic\Models;

use App\ChangeLog\Recorded;
use Database\Factories\StudentGroupFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Students who go to the same classes. A class such as "TPL A" can have the
 * practical groups "TPL A P1" and "TPL A P2", which belong to it.
 *
 * @property int $id
 * @property int $term_id
 * @property int|null $semester How far these students are, such as 3
 * @property string $name
 * @property int|null $parent_id
 * @property Carbon $updated_at
 * @property-read Term $term
 * @property-read StudentGroup|null $parent
 * @property-read Collection<int, StudentGroup> $children
 */
#[UseFactory(StudentGroupFactory::class)]
class StudentGroup extends Model implements Recorded
{
    /** @use HasFactory<StudentGroupFactory> */
    use HasFactory;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['semester' => 'integer'];
    }

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    /** Groups of different years can have the same name. */
    public function label(): string
    {
        return $this->semester === null
            ? $this->name
            : __('groups.with_semester', ['name' => $this->name, 'semester' => $this->semester]);
    }

    public function recordedRelations(): array
    {
        return ['parent:id,name'];
    }

    public function recordedValues(): array
    {
        return [...$this->only(['name', 'semester']), 'parent' => $this->parent?->name];
    }

    public function recordedName(): string
    {
        return $this->name;
    }
}

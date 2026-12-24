<?php

namespace App\Scheduling\Models;

use App\Academic\Models\Term;
use App\ChangeLog\Recorded;
use App\Models\User;
use App\Scheduling\Enums\AuditStatus;
use Database\Factories\ScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One version of a semester's schedule, with classes of its own.
 *
 * @property int $id
 * @property int $term_id
 * @property string $name
 * @property bool $synthetic Invented for development, not a schedule of IPB
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Term $term
 * @property-read User|null $creator
 * @property-read Collection<int, ClassSession> $classes
 * @property-read Audit|null $latestAudit
 * @property-read Audit|null $result The latest audit that finished
 */
#[UseFactory(ScheduleFactory::class)]
class Schedule extends Model implements Recorded
{
    /** @use HasFactory<ScheduleFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $attributes = ['synthetic' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['synthetic' => 'boolean'];
    }

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ClassSession, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    /** @return HasMany<Audit, $this> */
    public function audits(): HasMany
    {
        return $this->hasMany(Audit::class);
    }

    /** @return HasOne<Audit, $this> */
    public function latestAudit(): HasOne
    {
        return $this->hasOne(Audit::class)->latestOfMany();
    }

    /** @return HasOne<Audit, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(Audit::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('status', AuditStatus::Done));
    }

    public function recordedRelations(): array
    {
        return ['term:id,name'];
    }

    public function recordedValues(): array
    {
        return ['name' => $this->name, 'term' => $this->term->name, 'classes' => $this->classes()->count()];
    }

    public function recordedName(): string
    {
        return $this->name;
    }
}

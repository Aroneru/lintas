<?php

namespace App\Scheduling\Models;

use App\Models\User;
use App\Scheduling\Enums\AuditStatus;
use App\Scheduling\LoadFacts;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One check of a whole schedule.
 *
 * @phpstan-type Summary array{
 *     classes: int,
 *     problems: int,
 *     levels: array{broken: int, tight: int, unknown: int},
 *     rules: array<string, int>,
 *     unchecked: array{time: int, room: int, size: int, groups: int, lecturers: int},
 * }
 *
 * @property int $id
 * @property int $schedule_id
 * @property AuditStatus $status
 * @property int $progress In percent
 * @property int|null $started_by
 * @property string|null $facts_version
 * @property array<string, mixed>|null $rules As they were at that moment
 * @property Summary|null $summary
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property-read Schedule $schedule
 * @property-read User|null $starter
 * @property-read Collection<int, AuditViolation> $violations
 */
class Audit extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => AuditStatus::Waiting->value, 'progress' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AuditStatus::class,
            'rules' => 'array',
            'summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Schedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** @return HasMany<AuditViolation, $this> */
    public function violations(): HasMany
    {
        return $this->hasMany(AuditViolation::class)->orderBy('id');
    }

    /**
     * Whether a class, a room, a travel time or anything else that this audit
     * looked at has changed.
     */
    public function isOutdated(): bool
    {
        return app(LoadFacts::class)->handle($this->schedule)->version() !== $this->facts_version;
    }
}

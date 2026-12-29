<?php

namespace App\Scheduling\Models;

use App\Validation\Level;
use App\Validation\Rule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One problem that an audit found.
 *
 * @property int $id
 * @property int $audit_id
 * @property Rule $rule
 * @property Level $level
 * @property int|null $first_class_id Null after that class was deleted
 * @property int|null $second_class_id
 * @property int|null $from_zone_id
 * @property int|null $to_zone_id
 * @property int $weeks See App\Validation\Weeks
 * @property int|null $gap In minutes, as the next three
 * @property int|null $trip
 * @property int|null $buffer
 * @property int|null $shortfall
 * @property array<string, mixed> $details See App\Scheduling\DescribeViolation
 * @property string $search
 * @property-read Audit $audit
 */
class AuditViolation extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['rule' => Rule::class, 'level' => Level::class, 'details' => 'array'];
    }

    /** @return BelongsTo<Audit, $this> */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }
}

<?php

namespace App\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A time of the week when a lecturer can't teach.
 *
 * @property int $id
 * @property int $lecturer_id
 * @property int $term_id
 * @property int $day From 1 for Monday to 7 for Sunday
 * @property string $from Such as "08:00"
 * @property string $until
 * @property-read Term $term
 */
class LecturerTime extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }
}

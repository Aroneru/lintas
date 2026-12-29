<?php

namespace App\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A day without classes. IPB often makes up for it on another day.
 *
 * @property int $id
 * @property int $term_id
 * @property CarbonImmutable $date
 * @property string $name
 * @property CarbonImmutable|null $replaced_on The day on which its classes meet instead
 */
class Holiday extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date' => 'immutable_date:Y-m-d', 'replaced_on' => 'immutable_date:Y-m-d'];
    }

    /** For the change log. */
    public function label(): string
    {
        return "{$this->date->toDateString()} {$this->name}".($this->replaced_on === null ? '' : " → {$this->replaced_on->toDateString()}");
    }
}

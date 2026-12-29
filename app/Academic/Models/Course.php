<?php

namespace App\Academic\Models;

use App\ChangeLog\Recorded;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A course, for all semesters and schedules together.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property Carbon $updated_at
 */
#[UseFactory(CourseFactory::class)]
class Course extends Model implements Recorded
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected $guarded = [];

    public function recordedRelations(): array
    {
        return [];
    }

    public function recordedValues(): array
    {
        return $this->only(['code', 'name']);
    }

    public function recordedName(): string
    {
        return "{$this->code} {$this->name}";
    }
}

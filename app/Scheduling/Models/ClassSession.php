<?php

namespace App\Scheduling\Models;

use App\Academic\Models\Course;
use App\Academic\Models\Facility;
use App\Academic\Models\Lecturer;
use App\Academic\Models\Room;
use App\Academic\Models\StudentGroup;
use App\Gis\Models\Zone;
use App\Scheduling\Enums\ClassKind;
use App\Scheduling\Enums\Delivery;
use Database\Factories\ClassSessionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A class that meets every week, such as the lecture of a course for "TPL A".
 *
 * @property int $id
 * @property int $schedule_id
 * @property int $course_id
 * @property ClassKind $kind
 * @property int|null $units SKS of this kind of class
 * @property int $minutes
 * @property int|null $size How many students
 * @property list<string> $room_types The types of rooms that fit. Empty for every type
 * @property Delivery $delivery
 * @property int $weeks See App\Validation\Weeks
 * @property int|null $day From 1 for Monday to 7 for Sunday. Null while it has no time yet
 * @property int|null $start_minute Since midnight
 * @property int|null $room_id
 * @property int|null $zone_id For classes in the field
 * @property Carbon $updated_at
 * @property-read Schedule $schedule
 * @property-read Course $course
 * @property-read Room|null $room
 * @property-read Zone|null $zone
 * @property-read Collection<int, StudentGroup> $groups
 * @property-read Collection<int, Lecturer> $lecturers
 * @property-read Collection<int, Facility> $facilities
 */
#[UseFactory(ClassSessionFactory::class)]
class ClassSession extends Model
{
    /** @use HasFactory<ClassSessionFactory> */
    use HasFactory;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => ClassKind::class, 'delivery' => Delivery::class, 'room_types' => 'array'];
    }

    /** @return BelongsTo<Schedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return BelongsTo<Zone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** @return BelongsToMany<StudentGroup, $this> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(StudentGroup::class, 'class_session_group')->orderBy('semester')->orderBy('name');
    }

    /** @return BelongsToMany<Lecturer, $this> */
    public function lecturers(): BelongsToMany
    {
        return $this->belongsToMany(Lecturer::class, 'class_session_lecturer')->withPivot('weeks')->orderBy('name');
    }

    /** @return BelongsToMany<Facility, $this> */
    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(Facility::class, 'class_session_facility')->orderBy('name');
    }
}

<?php

namespace Database\Factories;

use App\Academic\Models\Course;
use App\Scheduling\Enums\ClassKind;
use App\Scheduling\Enums\Delivery;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Validation\Weeks;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A lecture of two SKS on Monday from 08:00, without a room.
 *
 * @extends Factory<ClassSession>
 */
class ClassSessionFactory extends Factory
{
    protected $model = ClassSession::class;

    public function definition(): array
    {
        return [
            'schedule_id' => Schedule::factory(),
            'course_id' => Course::factory(),
            'kind' => ClassKind::Lecture,
            'units' => 2,
            'minutes' => 100,
            'room_types' => [],
            'delivery' => Delivery::OnSite,
            'weeks' => Weeks::ALL,
            'day' => 1,
            'start_minute' => 480,
        ];
    }
}

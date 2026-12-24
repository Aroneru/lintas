<?php

namespace Database\Factories;

use App\Academic\Models\Term;
use App\Scheduling\Models\Schedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Schedule>
 */
class ScheduleFactory extends Factory
{
    protected $model = Schedule::class;

    public function definition(): array
    {
        return ['term_id' => Term::factory(), 'name' => 'Jadwal Contoh '.fake()->unique()->numberBetween(1, 9999)];
    }
}

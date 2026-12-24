<?php

namespace Database\Factories;

use App\Academic\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 9999);

        return ['code' => "MK{$number}", 'name' => "Mata Kuliah {$number}"];
    }
}

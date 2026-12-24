<?php

namespace Database\Factories;

use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentGroup>
 */
class StudentGroupFactory extends Factory
{
    protected $model = StudentGroup::class;

    public function definition(): array
    {
        return [
            'term_id' => Term::factory(),
            'semester' => 1,
            'name' => 'Kelompok '.fake()->unique()->numberBetween(1, 9999),
        ];
    }
}

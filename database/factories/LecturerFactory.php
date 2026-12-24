<?php

namespace Database\Factories;

use App\Academic\Models\Lecturer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lecturer>
 */
class LecturerFactory extends Factory
{
    protected $model = Lecturer::class;

    public function definition(): array
    {
        return ['name' => 'Dosen Contoh '.fake()->unique()->numberBetween(1, 9999)];
    }
}

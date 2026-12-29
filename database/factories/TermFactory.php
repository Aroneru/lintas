<?php

namespace Database\Factories;

use App\Academic\Models\Term;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A semester with the dates of the odd one of 2026/2027, but without holidays.
 *
 * @extends Factory<Term>
 */
class TermFactory extends Factory
{
    protected $model = Term::class;

    public function definition(): array
    {
        return [
            'name' => 'Semester Contoh '.fake()->unique()->numberBetween(1, 9999),
            'starts_on' => '2026-08-18',
            'midterm_from' => '2026-10-07',
            'midterm_until' => '2026-10-20',
            'finals_from' => '2026-12-09',
            'finals_until' => '2026-12-22',
        ];
    }
}

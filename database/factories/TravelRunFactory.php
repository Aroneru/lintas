<?php

namespace Database\Factories;

use App\Gis\Models\Zone;
use App\Travel\Enums\Mode;
use App\Travel\Models\TravelRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TravelRun>
 */
class TravelRunFactory extends Factory
{
    protected $model = TravelRun::class;

    public function definition(): array
    {
        return [
            'from_zone_id' => Zone::factory(),
            'to_zone_id' => Zone::factory(),
            'mode' => Mode::Ojol,
            'started_at' => '2026-12-17 10:00',
            'minutes' => 20,
        ];
    }
}

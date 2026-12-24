<?php

namespace Database\Factories;

use App\Gis\Models\Zone;
use App\Travel\Enums\Mode;
use App\Travel\Models\TravelOverride;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TravelOverride>
 */
class TravelOverrideFactory extends Factory
{
    protected $model = TravelOverride::class;

    public function definition(): array
    {
        return [
            'from_zone_id' => Zone::factory(),
            'to_zone_id' => Zone::factory(),
            'mode' => Mode::Ojol,
            'minutes' => 20,
            'reason' => 'Contoh alasan',
        ];
    }
}

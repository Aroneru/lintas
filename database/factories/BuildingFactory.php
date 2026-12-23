<?php

namespace Database\Factories;

use App\Gis\Enums\ShapeSource;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An invented building of 20 by 20 metres in the middle of its campus.
 *
 * @extends Factory<Building>
 */
class BuildingFactory extends Factory
{
    protected $model = Building::class;

    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 9999);

        return [
            'campus_id' => Campus::factory(),
            'name' => "Gedung Contoh {$number}",
            'kind' => 'university',
            'shape' => Square::shape(20),
            'shape_source' => ShapeSource::Osm,
        ];
    }
}

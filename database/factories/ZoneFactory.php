<?php

namespace Database\Factories;

use App\Gis\Enums\ShapeSource;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An invented zone of 200 by 200 metres in the middle of its campus.
 *
 * @extends Factory<Zone>
 */
class ZoneFactory extends Factory
{
    protected $model = Zone::class;

    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 9999);

        return [
            'campus_id' => Campus::factory(),
            'code' => "Z{$number}",
            'name' => "Zona Contoh {$number}",
            'shape' => Square::shape(200),
            'shape_source' => ShapeSource::Osm,
        ];
    }
}

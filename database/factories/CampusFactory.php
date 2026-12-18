<?php

namespace Database\Factories;

use App\Gis\Enums\Region;
use App\Gis\Enums\ShapeSource;
use App\Gis\Models\Campus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An invented campus of 1 by 1 kilometre.
 *
 * @extends Factory<Campus>
 */
class CampusFactory extends Factory
{
    protected $model = Campus::class;

    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 9999);

        return [
            'code' => "contoh-{$number}",
            'sort_order' => $number,
            'name' => "Kampus Contoh {$number}",
            'region' => Region::Bogor,
            'city' => 'Kota Bogor',
            'address' => 'Jl. Contoh No. 1',
            'main_units' => ['id' => 'Fakultas Contoh', 'en' => 'Example Faculty'],
            'current_use' => ['id' => 'Kuliah', 'en' => 'Teaching'],
            'boundary_confidence' => 'high',
            'source_url' => 'https://example.test',
            'sourced_on' => '2026-12-18',
            'shape' => Square::shape(1000),
            'shape_source' => ShapeSource::Osm,
        ];
    }
}

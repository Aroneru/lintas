<?php

namespace Database\Factories;

use App\Gis\Models\Zone;
use App\Travel\Models\TravelRoute;
use App\Travel\Routing\Network;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An invented way of 600 metres on foot, which takes 9 minutes.
 *
 * @extends Factory<TravelRoute>
 */
class TravelRouteFactory extends Factory
{
    protected $model = TravelRoute::class;

    public function definition(): array
    {
        return [
            'from_zone_id' => Zone::factory(),
            'to_zone_id' => Zone::factory(),
            'network' => Network::Walk,
            'steps' => [['by' => 'walk', 'to' => null, 'metres' => 600, 'seconds' => null]],
            'lines' => ['walk'],
        ];
    }

    /**
     * By vehicle, with 200 metres on foot at both ends: 3 + 5 + ride + 3 minutes.
     */
    public function ride(int $minutes, int $kilometres): static
    {
        return $this->state([
            'network' => Network::Ride,
            'steps' => [
                ['by' => 'walk', 'to' => 'Gerbang Contoh', 'metres' => 200, 'seconds' => null],
                ['by' => 'ride', 'to' => 'Pintu Contoh', 'metres' => $kilometres * 1000, 'seconds' => $minutes * 60],
                ['by' => 'walk', 'to' => null, 'metres' => 200, 'seconds' => null],
            ],
            'lines' => ['walk', 'ride', 'walk'],
        ]);
    }
}

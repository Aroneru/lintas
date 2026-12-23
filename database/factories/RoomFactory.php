<?php

namespace Database\Factories;

use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use App\Academic\Models\Room;
use App\Gis\Models\Building;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    protected $model = Room::class;

    public function definition(): array
    {
        return [
            'building_id' => Building::factory(),
            'code' => 'R-'.fake()->unique()->numberBetween(1, 9999),
            'floor' => 1,
            'capacity' => 40,
            'type' => RoomType::Classroom,
            'step_free' => StepFree::Unknown,
            'status' => RoomStatus::Active,
        ];
    }
}

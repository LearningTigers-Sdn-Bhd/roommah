<?php

declare(strict_types=1);

namespace Database\Factories\Housekeeping;

use App\Models\Housekeeping\RoomCleaning;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomCleaning>
 */
final class RoomCleaningFactory extends Factory
{
    protected $model = RoomCleaning::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'room_id' => Room::factory(),
            'date' => now()->toDateString(),
            'housekeeper_id' => User::factory(),
            'started_at' => now()->subMinutes(20),
            'finished_at' => null,
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }
}

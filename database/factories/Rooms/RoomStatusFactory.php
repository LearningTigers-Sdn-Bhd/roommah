<?php

declare(strict_types=1);

namespace Database\Factories\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomStatus>
 */
final class RoomStatusFactory extends Factory
{
    protected $model = RoomStatus::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'status' => HousekeepingStatus::Clean,
            'last_changed_by' => null,
            'last_changed_at' => null,
        ];
    }
}

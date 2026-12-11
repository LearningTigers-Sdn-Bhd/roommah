<?php

declare(strict_types=1);

namespace Database\Factories\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
final class RoomFactory extends Factory
{
    protected $model = Room::class;

    /**
     * The number has five digits, so it never matches the short numbers tests set by hand.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'room_type_id' => fn (array $attributes): int => RoomType::factory()->create(['property_id' => $attributes['property_id']])->id,
            'room_group_id' => null,
            'number' => (string) fake()->unique()->numberBetween(10000, 99999),
            'print_label' => null,
            'position' => 0,
        ];
    }

    /**
     * Give every room its housekeeping status row, as CreateRoom and GenerateRooms do.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Room $room): void {
            if (! RoomStatus::query()->where('room_id', $room->id)->exists()) {
                RoomStatus::factory()->for($room)->create();
            }
        });
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => ['archived_at' => now()]);
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories\Rooms;

use App\Enums\Rooms\RoomBlockReason;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomBlock>
 */
final class RoomBlockFactory extends Factory
{
    protected $model = RoomBlock::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDay()->startOfDay();

        return [
            'property_id' => Property::factory(),
            'room_id' => fn (array $attributes): int => Room::factory()->create(['property_id' => $attributes['property_id']])->id,
            'bed_id' => null,
            'reason' => RoomBlockReason::Maintenance,
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->addDay()->toDateString(),
            'notes' => null,
            'created_by' => User::factory(),
            'completed_at' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['completed_at' => now()]);
    }
}

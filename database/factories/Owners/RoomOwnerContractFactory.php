<?php

declare(strict_types=1);

namespace Database\Factories\Owners;

use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomOwnerContract>
 */
final class RoomOwnerContractFactory extends Factory
{
    protected $model = RoomOwnerContract::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'room_id' => fn (array $attributes): int => Room::factory()->create(['property_id' => $attributes['property_id']])->id,
            'unit_owner_id' => fn (array $attributes): int => UnitOwner::factory()->create(['property_id' => $attributes['property_id']])->id,
            'starts_on' => '2026-01-01',
            'ends_on' => null,
            'owner_share_percent' => '70.00',
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\RoomGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomGroup>
 */
final class RoomGroupFactory extends Factory
{
    protected $model = RoomGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->words(2, true),
            'position' => 0,
        ];
    }
}

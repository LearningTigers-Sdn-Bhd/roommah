<?php

declare(strict_types=1);

namespace Database\Factories\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomType>
 */
final class RoomTypeFactory extends Factory
{
    protected $model = RoomType::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->words(2, true),
            'print_label' => null,
            'description' => null,
            'sell_unit' => SellUnit::Room,
            'max_adults' => 2,
            'max_children' => 1,
            'base_occupancy' => 2,
            'smoking_allowed' => false,
            'pets_allowed' => false,
            'position' => 0,
        ];
    }

    public function bed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'sell_unit' => SellUnit::Bed,
            'max_adults' => 1,
            'max_children' => 0,
            'base_occupancy' => 1,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => ['archived_at' => now()]);
    }
}

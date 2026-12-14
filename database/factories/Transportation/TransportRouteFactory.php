<?php

declare(strict_types=1);

namespace Database\Factories\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportRoute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransportRoute>
 */
final class TransportRouteFactory extends Factory
{
    protected $model = TransportRoute::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'mode' => TransportMode::Road,
            'name' => fake()->unique()->words(3, true),
            'place' => fake()->city(),
            'minutes' => 40,
            'seats' => null,
            'per_person_charge_item_id' => null,
            'private_charge_item_id' => null,
            'default_vehicle_id' => null,
            'active' => true,
        ];
    }

    public function boat(): static
    {
        return $this->state(['mode' => TransportMode::Boat, 'seats' => 8]);
    }
}

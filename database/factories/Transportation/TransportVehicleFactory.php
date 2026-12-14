<?php

declare(strict_types=1);

namespace Database\Factories\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportVehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransportVehicle>
 */
final class TransportVehicleFactory extends Factory
{
    protected $model = TransportVehicle::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'mode' => TransportMode::Road,
            'name' => fake()->unique()->words(2, true),
            'registration' => null,
            'seats' => 10,
            'active' => true,
        ];
    }

    public function boat(): static
    {
        return $this->state(['mode' => TransportMode::Boat, 'seats' => 20]);
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories\Facilities;

use App\Models\Facilities\FacilityBoat;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityBoat>
 */
final class FacilityBoatFactory extends Factory
{
    protected $model = FacilityBoat::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => 'Boat '.fake()->unique()->numberBetween(1, 9999),
            'seats' => 12,
            'active' => true,
        ];
    }
}

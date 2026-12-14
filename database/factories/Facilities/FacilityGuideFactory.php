<?php

declare(strict_types=1);

namespace Database\Factories\Facilities;

use App\Models\Facilities\FacilityGuide;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityGuide>
 */
final class FacilityGuideFactory extends Factory
{
    protected $model = FacilityGuide::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->name(),
            'phone' => null,
            'active' => true,
        ];
    }
}

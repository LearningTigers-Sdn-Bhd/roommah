<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Models\BookingEngine\NearbyPlace;
use App\Models\BookingEngine\PropertyNearbyPlace;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyNearbyPlace>
 */
final class PropertyNearbyPlaceFactory extends Factory
{
    protected $model = PropertyNearbyPlace::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'nearby_place_id' => NearbyPlace::factory(),
            'display_name' => null,
            'description' => null,
            'position' => 0,
            'active' => true,
        ];
    }
}

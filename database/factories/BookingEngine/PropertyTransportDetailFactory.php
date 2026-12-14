<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Models\BookingEngine\PropertyTransportDetail;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyTransportDetail>
 */
final class PropertyTransportDetailFactory extends Factory
{
    protected $model = PropertyTransportDetail::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'directions' => 'Take the coastal road north.',
            'airport_distance_km' => 30,
            'airport_travel_minutes' => 45,
            'airport_transfer_offered' => false,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Models\BookingEngine\PropertyInfoTopic;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyInfoTopic>
 */
final class PropertyInfoTopicFactory extends Factory
{
    protected $model = PropertyInfoTopic::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'title' => 'House rules',
            'body' => 'Quiet hours are from 10 pm.',
            'position' => 0,
            'active' => true,
        ];
    }
}

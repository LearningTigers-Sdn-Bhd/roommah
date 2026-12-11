<?php

declare(strict_types=1);

namespace Database\Factories\Property;

use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyAgeGroup>
 */
final class PropertyAgeGroupFactory extends Factory
{
    protected $model = PropertyAgeGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'label' => 'Child',
            'min_age' => 0,
            'max_age' => 11,
        ];
    }
}

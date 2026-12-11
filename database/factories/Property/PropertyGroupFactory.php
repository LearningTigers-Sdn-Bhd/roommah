<?php

declare(strict_types=1);

namespace Database\Factories\Property;

use App\Models\Property\PropertyGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyGroup>
 */
final class PropertyGroupFactory extends Factory
{
    protected $model = PropertyGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Group',
        ];
    }
}

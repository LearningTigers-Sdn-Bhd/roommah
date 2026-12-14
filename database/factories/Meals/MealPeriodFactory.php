<?php

declare(strict_types=1);

namespace Database\Factories\Meals;

use App\Enums\Meals\MealType;
use App\Models\Meals\MealPeriod;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MealPeriod>
 */
final class MealPeriodFactory extends Factory
{
    protected $model = MealPeriod::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->words(2, true),
            'meal_type' => MealType::Other,
            'starts_at' => '15:30',
            'ends_at' => '17:00',
            'active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}

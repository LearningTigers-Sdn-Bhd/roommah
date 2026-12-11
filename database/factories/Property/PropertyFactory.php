<?php

declare(strict_types=1);

namespace Database\Factories\Property;

use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Property>
 */
final class PropertyFactory extends Factory
{
    protected $model = Property::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Property::CODE_PREFIX.fake()->unique()->numberBetween(5000, 999999),
            'name' => fake()->company().' Hotel',
            'type' => PropertyType::Hotel,
            'status' => PropertyStatus::Onboarding,
            'country_code' => 'MY',
            'city' => 'Kota Kinabalu',
            'onboarding_started_at' => now(),
        ];
    }

    public function live(): static
    {
        return $this->state(fn (): array => [
            'status' => PropertyStatus::Live,
            'went_live_at' => now(),
        ]);
    }

    public function suspended(PropertyStatus $from = PropertyStatus::Onboarding): static
    {
        return $this->state(fn (): array => [
            'status' => PropertyStatus::Suspended,
            'suspended_from_status' => $from,
            'suspended_at' => now(),
            'went_live_at' => $from === PropertyStatus::Live ? now()->subDay() : null,
        ]);
    }
}

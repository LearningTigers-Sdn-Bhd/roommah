<?php

declare(strict_types=1);

namespace Database\Factories\Owners;

use App\Enums\Owners\UnitOwnerKind;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitOwner>
 */
final class UnitOwnerFactory extends Factory
{
    protected $model = UnitOwner::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'kind' => UnitOwnerKind::Individual,
            'name' => fake()->unique()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+60123456789',
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}

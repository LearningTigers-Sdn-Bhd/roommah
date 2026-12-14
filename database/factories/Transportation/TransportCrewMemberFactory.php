<?php

declare(strict_types=1);

namespace Database\Factories\Transportation;

use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransportCrewMember>
 */
final class TransportCrewMemberFactory extends Factory
{
    protected $model = TransportCrewMember::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->firstName(),
            'phone' => null,
            'works_for' => null,
            'active' => true,
        ];
    }
}

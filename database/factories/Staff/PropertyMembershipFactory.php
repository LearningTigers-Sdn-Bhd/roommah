<?php

declare(strict_types=1);

namespace Database\Factories\Staff;

use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyMembership>
 */
final class PropertyMembershipFactory extends Factory
{
    protected $model = PropertyMembership::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'user_id' => User::factory(),
            'deactivated_at' => null,
        ];
    }

    public function deactivated(): static
    {
        return $this->state(fn (): array => [
            'deactivated_at' => now(),
        ]);
    }
}

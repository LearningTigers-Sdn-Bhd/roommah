<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyBankAccount>
 */
final class PropertyBankAccountFactory extends Factory
{
    protected $model = PropertyBankAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'bank_name' => fake()->company(),
            'account_name' => fake()->company(),
            'account_number' => (string) fake()->unique()->numberBetween(1000000000, 9999999999),
            'swift_code' => null,
            'position' => 0,
            'active' => true,
        ];
    }
}

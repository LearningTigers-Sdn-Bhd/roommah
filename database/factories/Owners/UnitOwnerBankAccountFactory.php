<?php

declare(strict_types=1);

namespace Database\Factories\Owners;

use App\Models\Owners\UnitOwner;
use App\Models\Owners\UnitOwnerBankAccount;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitOwnerBankAccount>
 */
final class UnitOwnerBankAccountFactory extends Factory
{
    protected $model = UnitOwnerBankAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'unit_owner_id' => fn (array $attributes): int => UnitOwner::factory()->create(['property_id' => $attributes['property_id']])->id,
            'bank_name' => 'Maybank',
            'account_name' => fake()->name(),
            'account_number' => '5123456789012',
            'swift_code' => null,
        ];
    }
}

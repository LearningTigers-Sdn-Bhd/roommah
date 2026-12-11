<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Enums\Catalogues\TaxRateType;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tax>
 */
final class TaxFactory extends Factory
{
    protected $model = Tax::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'transaction_code_id' => fn (array $attributes): int => TransactionCode::factory()
                ->create([
                    'property_id' => $attributes['property_id'],
                    'code' => 'TAX_'.$attributes['code'],
                    'name' => $attributes['name'],
                    'kind' => 'tax',
                    'category' => 'tax',
                    'is_system' => true,
                    'system_key' => 'tax_'.mb_strtolower((string) $attributes['code']),
                ])
                ->id,
            'name' => 'Tax '.fake()->unique()->numberBetween(1000, 999999),
            'code' => 'T'.fake()->unique()->numberBetween(1000, 999999),
            'rate_type' => TaxRateType::Percent,
            'rate' => '8.00',
            'bed_rate' => null,
            'is_inclusive' => false,
            'foreign_guests_only' => false,
            'collect_at_check_in' => false,
            'can_be_waived' => false,
            'registration_number' => null,
            'enabled' => true,
        ];
    }
}

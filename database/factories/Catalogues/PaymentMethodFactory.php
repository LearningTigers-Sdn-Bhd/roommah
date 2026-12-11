<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SurchargeType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentMethod>
 */
final class PaymentMethodFactory extends Factory
{
    protected $model = PaymentMethod::class;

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
                    'code' => 'PAY_'.fake()->unique()->numberBetween(1000, 999999),
                    'name' => $attributes['name'] ?? 'Payment',
                    'kind' => TransactionKind::Payment,
                    'category' => TransactionCategory::Cash,
                    'is_system' => false,
                ])
                ->id,
            'name' => 'Method '.fake()->unique()->numberBetween(1000, 999999),
            'type' => PaymentMethodType::Cash,
            'surcharge_type' => SurchargeType::None,
            'surcharge_value' => null,
            'surcharge_charge_item_id' => null,
            'requires_reference' => false,
            'position' => 0,
            'active' => true,
        ];
    }
}

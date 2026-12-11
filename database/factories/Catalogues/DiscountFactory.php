<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Discount>
 */
final class DiscountFactory extends Factory
{
    protected $model = Discount::class;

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
                    'code' => 'DISC_'.fake()->unique()->numberBetween(1000, 999999),
                    'name' => $attributes['name'] ?? 'Discount',
                    'kind' => TransactionKind::Adjustment,
                    'category' => TransactionCategory::Discount,
                    'is_system' => false,
                ])
                ->id,
            'name' => 'Discount '.fake()->unique()->numberBetween(1000, 999999),
            'type' => DiscountType::Percent,
            'value' => '10.00',
            'allow_override' => false,
            'scope' => DiscountScope::RoomOnly,
            'position' => 0,
            'active' => true,
        ];
    }
}

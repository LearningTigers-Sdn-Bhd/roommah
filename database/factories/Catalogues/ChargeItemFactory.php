<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Enums\Catalogues\ChargingUnit;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChargeItem>
 */
final class ChargeItemFactory extends Factory
{
    protected $model = ChargeItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $property = Property::factory();

        return [
            'property_id' => $property,
            'transaction_code_id' => fn (array $attributes): int => TransactionCode::factory()
                ->create([
                    'property_id' => $attributes['property_id'],
                    'name' => $attributes['name'] ?? 'Item',
                ])
                ->id,
            'name' => fake()->unique()->words(2, true),
            'description' => null,
            'default_amount' => null,
            'charging_unit' => ChargingUnit::PerItem,
            'allow_override' => true,
            'auto_add' => false,
            'auto_add_channels' => false,
            'housekeeping_item' => false,
            'needs_child_price_review' => false,
            'position' => 0,
            'active' => true,
        ];
    }
}

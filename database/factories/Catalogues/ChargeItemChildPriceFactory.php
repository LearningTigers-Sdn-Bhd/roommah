<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Enums\Catalogues\AgeBandPricing;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\ChargeItemChildPrice;
use App\Models\Property\PropertyAgeGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChargeItemChildPrice>
 */
final class ChargeItemChildPriceFactory extends Factory
{
    protected $model = ChargeItemChildPrice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'charge_item_id' => ChargeItem::factory(),
            'property_age_group_id' => function (array $attributes): int {
                $propertyId = (int) ChargeItem::query()
                    ->whereKey($attributes['charge_item_id'])
                    ->value('property_id');

                return PropertyAgeGroup::factory()->create(['property_id' => $propertyId])->id;
            },
            'pricing' => AgeBandPricing::Free,
            'value' => null,
        ];
    }
}

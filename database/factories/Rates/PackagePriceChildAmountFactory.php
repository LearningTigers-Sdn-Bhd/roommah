<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Models\Property\PropertyAgeGroup;
use App\Models\Rates\PackagePrice;
use App\Models\Rates\PackagePriceChildAmount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PackagePriceChildAmount>
 */
final class PackagePriceChildAmountFactory extends Factory
{
    protected $model = PackagePriceChildAmount::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'package_price_id' => PackagePrice::factory(),
            'property_age_group_id' => fn (array $attributes): int => PropertyAgeGroup::factory()->create([
                'property_id' => PackagePrice::query()->whereKey($attributes['package_price_id'])->value('property_id'),
            ])->id,
            'amount' => '300.00',
        ];
    }
}

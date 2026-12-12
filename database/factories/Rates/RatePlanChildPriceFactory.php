<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Enums\Catalogues\AgeBandPricing;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanChildPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatePlanChildPrice>
 */
final class RatePlanChildPriceFactory extends Factory
{
    protected $model = RatePlanChildPrice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rate_plan_id' => RatePlan::factory()->perGuest(),
            'property_age_group_id' => PropertyAgeGroup::factory(),
            'pricing' => AgeBandPricing::Percent,
            'value' => '50.00',
        ];
    }
}

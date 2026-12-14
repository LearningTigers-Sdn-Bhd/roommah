<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Rates\InclusionEnd;
use App\Enums\Rates\InclusionStart;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanInclusion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatePlanInclusion>
 */
final class RatePlanInclusionFactory extends Factory
{
    protected $model = RatePlanInclusion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'rate_plan_id' => fn (array $attributes): int => RatePlan::factory()->create(['property_id' => $attributes['property_id']])->id,
            'charge_item_id' => fn (array $attributes): int => ChargeItem::factory()->create(['property_id' => $attributes['property_id']])->id,
            'meal_period_id' => null,
            'charging_unit' => ChargingUnit::PerGuestNight,
            'quantity' => 1,
            'allocated_amount' => '10.00',
            'starts_on' => InclusionStart::ArrivalDay,
            'ends_on' => InclusionEnd::DepartureDay,
            'position' => 0,
        ];
    }
}

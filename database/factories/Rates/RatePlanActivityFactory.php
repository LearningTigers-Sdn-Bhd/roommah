<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Models\Facilities\Facility;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatePlanActivity>
 */
final class RatePlanActivityFactory extends Factory
{
    protected $model = RatePlanActivity::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'rate_plan_id' => fn (array $attributes): int => RatePlan::factory()->package()->create(['property_id' => $attributes['property_id']])->id,
            'facility_id' => fn (array $attributes): int => Facility::factory()->byPerson()->activity()->create(['property_id' => $attributes['property_id']])->id,
            'facility_session_id' => null,
            'day_offset' => 1,
            'is_default_selected' => true,
            'position' => 0,
        ];
    }
}

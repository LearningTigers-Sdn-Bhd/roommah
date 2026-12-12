<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Enums\Rates\StayDiscountType;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanStayDiscount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatePlanStayDiscount>
 */
final class RatePlanStayDiscountFactory extends Factory
{
    protected $model = RatePlanStayDiscount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rate_plan_id' => RatePlan::factory(),
            'min_nights' => 3,
            'discount_type' => StayDiscountType::Percent,
            'value' => '10.00',
            'per_room' => false,
            'from_night' => 1,
        ];
    }
}
